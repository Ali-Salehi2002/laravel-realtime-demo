<script setup>
import {
  computed,
  nextTick,
  onMounted,
  onUnmounted,
  ref,
  watch,
} from 'vue';
import { normalizeSdp, shouldInitiatePeer } from '../webrtcSession';

const props = defineProps({
  roomCode: { type: String, required: true },
  mySeat: { type: Object, default: null },
  seatNames: { type: Object, default: () => ({}) },
  echoClient: { type: Object, default: null },
  closable: { type: Boolean, default: false },
});

const emit = defineEmits(['error', 'close', 'message-received']);

const MAX_MESSAGES = 500;
const MAX_MESSAGE_LENGTH = 500;
const DEFAULT_ICE_SERVERS = [{
  urls: [
    'stun:stun.l.google.com:19302',
    'stun:stun.cloudflare.com:3478',
  ],
}];
const MAX_PEER_RETRIES = 2;

const messages = ref([]);
const draft = ref('');
const chatLoading = ref(false);
const chatSending = ref(false);
const chatError = ref('');
const messageList = ref(null);

const voiceStatus = ref('idle');
const voiceError = ref('');
const muted = ref(false);
const voiceSeats = ref([]);
const playbackBlockedSeats = ref([]);

let mounted = false;
let messageSequence = 0;
let historySequence = 0;
let historyController = null;

let boundEcho = null;
let chatChannel = null;
let signalChannel = null;

const voiceWanted = ref(false);
let voiceActionSequence = 0;
let presenceSequence = 0;
let presenceEcho = null;
let presenceChannelName = '';
let presenceChannel = null;
let localStream = null;
let runtimeIceServers = null;
let iceConfigIdentity = '';
let relayAvailable = false;

const peerConnections = new Map();
const remoteAudios = new Map();
const remoteStreams = new Map();
const pendingIce = new Map();
const remoteDescriptionSeats = new Set();
const makingOffers = new Set();
const signalQueues = new Map();
const disconnectTimers = new Map();
const peerRetryTimers = new Map();
const peerRetryCounts = new Map();
const signalControllers = new Set();
const ignoredOfferSeats = new Set();

const trimmedDraft = computed(() => draft.value.trim());
const canSend = computed(() => Boolean(
  mySeatIndex() !== null
  && trimmedDraft.value
  && !chatSending.value,
));
const voiceSupported = computed(() => Boolean(
  typeof navigator !== 'undefined'
  && navigator.mediaDevices?.getUserMedia
  && typeof globalThis.RTCPeerConnection === 'function',
));
const voiceActive = computed(() => voiceWanted.value && voiceStatus.value === 'joined');
const voiceCount = computed(() => (voiceWanted.value ? voiceSeats.value.length + 1 : 0));
const voiceStatusLabel = computed(() => {
  if (voiceStatus.value === 'joining') return 'در حال پیوستن به گفت‌وگوی صوتی';
  if (voiceStatus.value === 'joined') return muted.value ? 'میکروفن شما بی‌صداست' : 'گفت‌وگوی صوتی فعال است';
  if (voiceStatus.value === 'error') return 'اتصال صوتی برقرار نشد';
  return 'گفت‌وگوی صوتی خاموش است';
});

function normalizedRoomCode() {
  return String(props.roomCode ?? '').trim();
}

function roomPath() {
  return encodeURIComponent(normalizedRoomCode());
}

function integerOrNull(value) {
  if (value === null || value === undefined || value === '') return null;
  const parsed = Number(value);
  return Number.isInteger(parsed) && parsed >= 0 ? parsed : null;
}

function mySeatIndex() {
  return integerOrNull(props.mySeat?.seatIndex ?? props.mySeat?.seat_index);
}

function myRejoinToken() {
  return props.mySeat?.token ?? props.mySeat?.rejoin_token ?? null;
}

function seatLabel(seatIndex) {
  const index = integerOrNull(seatIndex);
  if (index === null) return 'بازیکن';
  return props.seatNames?.[index] || props.seatNames?.[String(index)] || `بازیکن ${index + 1}`;
}

function csrfToken() {
  if (typeof document === 'undefined') return '';
  return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function requestHeaders() {
  const csrf = csrfToken();
  return {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
  };
}

function errorText(error, fallback) {
  if (typeof error === 'string' && error.trim()) return error.trim();
  if (error instanceof Error && error.message) return error.message;
  return fallback;
}

function firstValidationError(errors) {
  if (!errors || typeof errors !== 'object') return '';
  for (const value of Object.values(errors)) {
    if (Array.isArray(value) && value[0]) return String(value[0]);
    if (typeof value === 'string' && value) return value;
  }
  return '';
}

async function responseJson(response, fallback) {
  const data = await response.json().catch(() => null);
  if (!response.ok) {
    const message = data?.message || firstValidationError(data?.errors) || `${fallback} (${response.status})`;
    throw new Error(message);
  }
  return data ?? {};
}

function reportError(source, error, fallback) {
  const message = errorText(error, fallback);
  // Keep the first emitted argument directly usable by toast/message handlers.
  emit('error', message, { source, error });
  return message;
}

function messagePayload(payload) {
  if (payload?.message && typeof payload.message === 'object') return payload.message;
  return payload;
}

function normalizeMessage(payload) {
  const raw = messagePayload(payload);
  if (!raw || typeof raw !== 'object') return null;

  const bodyValue = raw.message ?? raw.body ?? raw.text;
  if (typeof bodyValue !== 'string' || !bodyValue.trim()) return null;

  const seatIndex = integerOrNull(raw.seat_index ?? raw.seatIndex ?? raw.sender_seat_index);
  const createdAt = raw.created_at ?? raw.createdAt ?? raw.sent_at ?? null;
  const rawId = raw.id ?? raw.message_id ?? null;
  const body = bodyValue.slice(0, MAX_MESSAGE_LENGTH);
  const identity = rawId !== null && rawId !== undefined
    ? `id:${String(rawId)}`
    : `legacy:${seatIndex ?? 'unknown'}:${createdAt ?? ''}:${body}`;

  messageSequence += 1;
  return {
    id: rawId,
    identity,
    seatIndex,
    body,
    createdAt,
    receivedOrder: messageSequence,
  };
}

function messageTimestamp(message) {
  const value = Date.parse(message.createdAt ?? '');
  return Number.isFinite(value) ? value : null;
}

function compareMessages(left, right) {
  const leftTime = messageTimestamp(left);
  const rightTime = messageTimestamp(right);
  if (leftTime !== null && rightTime !== null && leftTime !== rightTime) return leftTime - rightTime;

  const leftId = Number(left.id);
  const rightId = Number(right.id);
  if (Number.isFinite(leftId) && Number.isFinite(rightId) && leftId !== rightId) return leftId - rightId;
  return left.receivedOrder - right.receivedOrder;
}

function isNearMessageEnd() {
  const element = messageList.value;
  if (!element) return true;
  return element.scrollHeight - element.scrollTop - element.clientHeight < 56;
}

function scrollMessagesToEnd() {
  nextTick(() => {
    const element = messageList.value;
    if (element) element.scrollTop = element.scrollHeight;
  });
}

function mergeMessages(incoming, { forceScroll = false } = {}) {
  const shouldScroll = forceScroll || isNearMessageEnd() || messages.value.length === 0;
  const byIdentity = new Map(messages.value.map((message) => [message.identity, message]));

  for (const item of Array.isArray(incoming) ? incoming : []) {
    const normalized = normalizeMessage(item);
    if (!normalized) continue;
    const existing = byIdentity.get(normalized.identity);
    byIdentity.set(normalized.identity, existing
      ? { ...existing, ...normalized, receivedOrder: existing.receivedOrder }
      : normalized);
  }

  messages.value = [...byIdentity.values()]
    .sort(compareMessages)
    .slice(-MAX_MESSAGES);

  if (shouldScroll) scrollMessagesToEnd();
}

function formatMessageTime(value) {
  if (!value) return '';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  try {
    return new Intl.DateTimeFormat('fa-IR-u-nu-latn', { hour: '2-digit', minute: '2-digit' }).format(date);
  } catch {
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }
}

async function loadHistory() {
  const room = normalizedRoomCode();
  if (!room) return;

  historySequence += 1;
  const requestSequence = historySequence;
  historyController?.abort();
  historyController = typeof AbortController === 'function' ? new AbortController() : null;
  chatLoading.value = true;
  chatError.value = '';

  try {
    const response = await fetch(`/rooms/${roomPath()}/chat`, {
      headers: { Accept: 'application/json' },
      ...(historyController ? { signal: historyController.signal } : {}),
    });
    const data = await responseJson(response, 'دریافت پیام‌ها ناموفق بود');
    if (requestSequence !== historySequence || room !== normalizedRoomCode()) return;
    mergeMessages(Array.isArray(data.messages) ? data.messages : [], { forceScroll: true });
  } catch (error) {
    if (error?.name === 'AbortError' || requestSequence !== historySequence) return;
    chatError.value = reportError('chat.history', error, 'دریافت پیام‌ها ناموفق بود.');
  } finally {
    if (requestSequence === historySequence) chatLoading.value = false;
  }
}

async function sendChatMessage() {
  if (!canSend.value) return;
  const seatIndex = mySeatIndex();
  const room = normalizedRoomCode();
  const body = trimmedDraft.value.slice(0, MAX_MESSAGE_LENGTH);
  if (seatIndex === null || !room || !body) return;

  chatSending.value = true;
  chatError.value = '';
  try {
    const response = await fetch(`/rooms/${roomPath()}/chat`, {
      method: 'POST',
      headers: requestHeaders(),
      body: JSON.stringify({
        seat_index: seatIndex,
        rejoin_token: myRejoinToken(),
        message: body,
      }),
    });
    const data = await responseJson(response, 'ارسال پیام ناموفق بود');
    if (room !== normalizedRoomCode()) return;
    draft.value = '';
    if (data.message) mergeMessages([data.message], { forceScroll: true });
  } catch (error) {
    chatError.value = reportError('chat.send', error, 'ارسال پیام ناموفق بود.');
  } finally {
    chatSending.value = false;
  }
}

function handleComposerKeydown(event) {
  if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
  event.preventDefault();
  void sendChatMessage();
}

function onChatMessage(event) {
  const payload = messagePayload(event);
  if (!payload) return;

  mergeMessages([payload]);
  emit('message-received', {
    seatIndex: integerOrNull(payload.seat_index ?? payload.seatIndex ?? payload.sender_seat_index),
  });
}

function normalizeIceServers(value) {
  let parsed = value;
  try {
    if (typeof parsed === 'string') parsed = JSON.parse(parsed);
    const servers = Array.isArray(parsed) ? parsed : parsed?.iceServers;
    if (!Array.isArray(servers)) return [];
    return servers.filter((server) => (
      server
      && typeof server === 'object'
      && (typeof server.urls === 'string' || Array.isArray(server.urls))
    ));
  } catch {
    return [];
  }
}

function configuredIceServers() {
  if (runtimeIceServers?.length) return runtimeIceServers;
  const bundled = normalizeIceServers(import.meta.env.VITE_WEBRTC_ICE_SERVERS);
  return bundled.length ? bundled : DEFAULT_ICE_SERVERS;
}

function includesTurnServer(servers) {
  return servers.some((server) => {
    const urls = Array.isArray(server.urls) ? server.urls : [server.urls];
    return urls.some((url) => typeof url === 'string' && /^turns?:/i.test(url));
  });
}

async function loadRuntimeIceServers() {
  const room = normalizedRoomCode();
  const seatIndex = mySeatIndex();
  const identity = `${room}:${seatIndex ?? ''}`;
  if (!room || seatIndex === null || iceConfigIdentity === identity) return;

  const controller = typeof AbortController === 'function' ? new AbortController() : null;
  const timeout = controller ? setTimeout(() => controller.abort(), 5000) : null;
  if (controller) signalControllers.add(controller);

  try {
    const response = await fetch(`/rooms/${roomPath()}/voice/config`, {
      method: 'POST',
      headers: requestHeaders(),
      body: JSON.stringify({
        seat_index: seatIndex,
        rejoin_token: myRejoinToken(),
      }),
      ...(controller ? { signal: controller.signal } : {}),
    });
    const data = await responseJson(response, 'دریافت تنظیمات اتصال صوتی ناموفق بود');
    const servers = normalizeIceServers(data);
    if (servers.length) runtimeIceServers = servers;
    iceConfigIdentity = identity;
  } catch {
    // The bundled STUN configuration remains usable when the runtime endpoint
    // is unavailable during a rolling deployment.
  } finally {
    if (timeout) clearTimeout(timeout);
    if (controller) signalControllers.delete(controller);
    relayAvailable = includesTurnServer(configuredIceServers());
  }
}

function shouldCreateOfferFor(seatIndex) {
  return shouldInitiatePeer(mySeatIndex(), integerOrNull(seatIndex));
}

function presenceSeatIndex(user) {
  const direct = integerOrNull(
    user?.seat_index
    ?? user?.seatIndex
    ?? user?.seat
    ?? user?.user?.seat_index,
  );
  if (direct !== null) return direct;

  const id = user?.id;
  const numericId = integerOrNull(id);
  if (numericId !== null) return numericId;
  if (typeof id === 'string') {
    const match = id.match(/(?:seat[^0-9]*)?(\d+)$/i);
    return match ? integerOrNull(match[1]) : null;
  }
  return null;
}

function addVoiceSeat(seatIndex) {
  const seat = integerOrNull(seatIndex);
  if (seat === null || seat === mySeatIndex() || voiceSeats.value.includes(seat)) return;
  voiceSeats.value = [...voiceSeats.value, seat].sort((left, right) => left - right);
}

function removeVoiceSeat(seatIndex) {
  const seat = integerOrNull(seatIndex);
  if (seat === null) return;
  voiceSeats.value = voiceSeats.value.filter((entry) => entry !== seat);
  closePeer(seat);
  peerRetryCounts.delete(seat);
}

function setVoiceSeats(users) {
  const mine = mySeatIndex();
  voiceSeats.value = [...new Set(
    (Array.isArray(users) ? users : [])
      .map(presenceSeatIndex)
      .filter((seat) => seat !== null && seat !== mine),
  )].sort((left, right) => left - right);
}

function serializeDescription(description) {
  if (!description) return null;
  const value = typeof description.toJSON === 'function'
    ? description.toJSON()
    : description;
  return { type: value.type, sdp: normalizeSdp(value.sdp) };
}

function serializeCandidate(candidate) {
  if (!candidate) return null;
  if (typeof candidate.toJSON === 'function') return candidate.toJSON();
  return {
    candidate: candidate.candidate,
    sdpMid: candidate.sdpMid,
    sdpMLineIndex: candidate.sdpMLineIndex,
    usernameFragment: candidate.usernameFragment,
  };
}

function parseMaybeJson(value) {
  if (typeof value !== 'string') return value;
  try {
    return JSON.parse(value);
  } catch {
    return value;
  }
}

function normalizeDescription(payload, expectedType) {
  let value = parseMaybeJson(payload);
  if (value?.description) value = parseMaybeJson(value.description);
  if (value?.offer && expectedType === 'offer') value = parseMaybeJson(value.offer);
  if (value?.answer && expectedType === 'answer') value = parseMaybeJson(value.answer);
  if (!value || typeof value !== 'object' || typeof value.sdp !== 'string') {
    throw new Error('اطلاعات اتصال صوتی نامعتبر است.');
  }
  return { type: value.type || expectedType, sdp: normalizeSdp(value.sdp) };
}

function normalizeCandidate(payload) {
  let value = parseMaybeJson(payload);
  if (value?.ice) value = parseMaybeJson(value.ice);
  if (value?.candidate && typeof value.candidate === 'object') value = value.candidate;
  if (!value || typeof value !== 'object') throw new Error('اطلاعات ICE نامعتبر است.');
  return value;
}

function signalDetails(event) {
  const raw = event?.signal && typeof event.signal === 'object' ? event.signal : event;
  if (!raw || typeof raw !== 'object') return null;
  const sender = integerOrNull(
    raw.source_seat_index
    ?? raw.sender_seat_index
    ?? raw.from_seat_index
    ?? raw.seat_index
    ?? raw.sender?.seat_index,
  );
  const target = integerOrNull(raw.target_seat_index ?? raw.targetSeatIndex);
  const type = String(raw.type ?? raw.signal_type ?? '').toLowerCase();
  if (sender === null || !['offer', 'answer', 'ice'].includes(type)) return null;
  return { sender, target, type, payload: raw.payload ?? raw.data ?? null };
}

function markPlaybackBlocked(seatIndex, blocked) {
  if (blocked && !playbackBlockedSeats.value.includes(seatIndex)) {
    playbackBlockedSeats.value = [...playbackBlockedSeats.value, seatIndex];
  } else if (!blocked) {
    playbackBlockedSeats.value = playbackBlockedSeats.value.filter((seat) => seat !== seatIndex);
  }
}

function playRemoteAudio(seatIndex, audio) {
  const result = audio?.play?.();
  if (result?.then) {
    result.then(() => markPlaybackBlocked(seatIndex, false)).catch(() => markPlaybackBlocked(seatIndex, true));
  }
}

function attachRemoteTrack(seatIndex, event) {
  let stream = event.streams?.[0] ?? remoteStreams.get(seatIndex) ?? null;
  if (!stream && typeof globalThis.MediaStream === 'function') {
    stream = new globalThis.MediaStream();
    remoteStreams.set(seatIndex, stream);
  }
  if (stream && !event.streams?.[0] && event.track && !stream.getTracks().includes(event.track)) {
    stream.addTrack(event.track);
  }
  if (!stream || typeof globalThis.Audio !== 'function') return;

  let audio = remoteAudios.get(seatIndex);
  if (!audio) {
    audio = new globalThis.Audio();
    audio.autoplay = true;
    audio.playsInline = true;
    audio.setAttribute?.('aria-hidden', 'true');
    remoteAudios.set(seatIndex, audio);
  }
  if (audio.srcObject !== stream) audio.srcObject = stream;
  playRemoteAudio(seatIndex, audio);
}

function resumeRemoteAudio() {
  for (const [seatIndex, audio] of remoteAudios) playRemoteAudio(seatIndex, audio);
}

function failedConnectionMessage() {
  return relayAvailable
    ? 'اتصال صوتی پس از چند تلاش برقرار نشد. دسترسی شبکه به سرور TURN را بررسی کنید.'
    : 'اتصال مستقیم صوتی برقرار نشد. برای production باید یک سرور TURN تنظیم شود.';
}

function schedulePeerRetry(seatIndex, peer) {
  const seat = integerOrNull(seatIndex);
  if (seat === null || peerConnections.get(seat) !== peer) return;

  closePeer(seat);
  if (!voiceWanted.value || !voiceSeats.value.includes(seat) || !shouldCreateOfferFor(seat)) return;

  const attempt = (peerRetryCounts.get(seat) ?? 0) + 1;
  peerRetryCounts.set(seat, attempt);
  if (attempt > MAX_PEER_RETRIES) {
    const message = failedConnectionMessage();
    if (voiceError.value !== message) voiceError.value = reportError('voice.connection', message, message);
    return;
  }

  const timer = setTimeout(() => {
    peerRetryTimers.delete(seat);
    if (voiceWanted.value && voiceSeats.value.includes(seat)) void createOfferFor(seat);
  }, 900 * attempt);
  peerRetryTimers.set(seat, timer);
}

function connectionStateChanged(seatIndex, peer) {
  const connectionState = peer.connectionState;
  const iceState = peer.iceConnectionState;
  const oldTimer = disconnectTimers.get(seatIndex);
  if (oldTimer) {
    clearTimeout(oldTimer);
    disconnectTimers.delete(seatIndex);
  }

  if (connectionState === 'failed' || iceState === 'failed') {
    schedulePeerRetry(seatIndex, peer);
  } else if (connectionState === 'closed' || iceState === 'closed') {
    closePeer(seatIndex);
  } else if (connectionState === 'disconnected' || iceState === 'disconnected') {
    const timer = setTimeout(() => {
      if (
        peerConnections.get(seatIndex) === peer
        && (peer.connectionState === 'disconnected' || peer.iceConnectionState === 'disconnected')
      ) {
        schedulePeerRetry(seatIndex, peer);
      }
    }, 8000);
    disconnectTimers.set(seatIndex, timer);
  } else if (
    connectionState === 'connected'
    || iceState === 'connected'
    || iceState === 'completed'
  ) {
    peerRetryCounts.delete(seatIndex);
  }
}

function ensurePeer(seatIndex) {
  const seat = integerOrNull(seatIndex);
  if (seat === null || seat === mySeatIndex()) throw new Error('بازیکن مقصد نامعتبر است.');
  const existing = peerConnections.get(seat);
  if (existing && existing.connectionState !== 'closed') return existing;

  const peer = new globalThis.RTCPeerConnection({
    iceServers: configuredIceServers(),
    iceCandidatePoolSize: 4,
  });
  peerConnections.set(seat, peer);
  pendingIce.set(seat, pendingIce.get(seat) ?? []);

  for (const track of localStream?.getAudioTracks?.() ?? []) {
    peer.addTrack(track, localStream);
  }

  peer.onicecandidate = (event) => {
    if (!event.candidate || !voiceWanted.value || peerConnections.get(seat) !== peer) return;
    void sendVoiceSignal(seat, 'ice', serializeCandidate(event.candidate)).catch((error) => {
      if (error?.name !== 'AbortError' && voiceWanted.value) {
        voiceError.value = reportError('voice.signal', error, 'ارسال اطلاعات اتصال صوتی ناموفق بود.');
      }
    });
  };
  peer.ontrack = (event) => attachRemoteTrack(seat, event);
  peer.onconnectionstatechange = () => connectionStateChanged(seat, peer);
  peer.oniceconnectionstatechange = () => connectionStateChanged(seat, peer);
  return peer;
}

function closePeer(seatIndex) {
  const seat = integerOrNull(seatIndex);
  if (seat === null) return;

  const timer = disconnectTimers.get(seat);
  if (timer) clearTimeout(timer);
  disconnectTimers.delete(seat);

  const retryTimer = peerRetryTimers.get(seat);
  if (retryTimer) clearTimeout(retryTimer);
  peerRetryTimers.delete(seat);

  const peer = peerConnections.get(seat);
  if (peer) {
    peer.onicecandidate = null;
    peer.ontrack = null;
    peer.onconnectionstatechange = null;
    peer.oniceconnectionstatechange = null;
    try { peer.close(); } catch { /* already closed */ }
  }
  peerConnections.delete(seat);
  pendingIce.delete(seat);
  remoteDescriptionSeats.delete(seat);
  ignoredOfferSeats.delete(seat);
  makingOffers.delete(seat);
  signalQueues.delete(seat);

  const audio = remoteAudios.get(seat);
  if (audio) {
    try { audio.pause(); } catch { /* no-op */ }
    audio.srcObject = null;
  }
  remoteAudios.delete(seat);
  remoteStreams.delete(seat);
  markPlaybackBlocked(seat, false);
}

function closeAllPeers() {
  for (const seat of [...peerConnections.keys()]) closePeer(seat);
  for (const timer of peerRetryTimers.values()) clearTimeout(timer);
  peerRetryTimers.clear();
  peerRetryCounts.clear();
  pendingIce.clear();
  remoteDescriptionSeats.clear();
  ignoredOfferSeats.clear();
  makingOffers.clear();
  signalQueues.clear();
}

async function flushIce(seatIndex, peer) {
  const candidates = pendingIce.get(seatIndex) ?? [];
  pendingIce.set(seatIndex, []);
  for (const candidate of candidates) {
    await peer.addIceCandidate(candidate);
  }
}

async function processVoiceSignal(details) {
  if (!voiceWanted.value || !localStream) return;
  const { sender, type, payload } = details;
  addVoiceSeat(sender);

  if (type === 'offer') {
    const peer = ensurePeer(sender);
    const collision = makingOffers.has(sender)
      || (peer.signalingState && peer.signalingState !== 'stable');
    const polite = !shouldCreateOfferFor(sender);
    if (collision && !polite) {
      ignoredOfferSeats.add(sender);
      return;
    }
    ignoredOfferSeats.delete(sender);
    if (collision) {
      try { await peer.setLocalDescription({ type: 'rollback' }); } catch { /* collision recovery is best effort */ }
    }
    await peer.setRemoteDescription(normalizeDescription(payload, 'offer'));
    remoteDescriptionSeats.add(sender);
    await flushIce(sender, peer);
    const answer = await peer.createAnswer();
    await peer.setLocalDescription(answer);
    await sendVoiceSignal(sender, 'answer', serializeDescription(peer.localDescription ?? answer));
    return;
  }

  if (type === 'answer') {
    const peer = peerConnections.get(sender);
    if (!peer || peer.signalingState !== 'have-local-offer') return;
    ignoredOfferSeats.delete(sender);
    await peer.setRemoteDescription(normalizeDescription(payload, 'answer'));
    remoteDescriptionSeats.add(sender);
    await flushIce(sender, peer);
    return;
  }

  const peer = ensurePeer(sender);
  if (ignoredOfferSeats.has(sender)) return;
  const candidate = normalizeCandidate(payload);
  if (remoteDescriptionSeats.has(sender) || peer.remoteDescription) {
    await peer.addIceCandidate(candidate);
  } else {
    pendingIce.set(sender, [...(pendingIce.get(sender) ?? []), candidate]);
  }
}

function onVoiceSignal(event) {
  const details = signalDetails(event);
  const mine = mySeatIndex();
  if (!details || details.sender === mine || (details.target !== null && details.target !== mine)) return;
  if (!voiceWanted.value || !localStream) return;

  const previous = signalQueues.get(details.sender) ?? Promise.resolve();
  const queued = previous
    .catch(() => {})
    .then(() => processVoiceSignal(details));
  signalQueues.set(details.sender, queued);
  queued
    .catch((error) => {
      if (voiceWanted.value && error?.name !== 'AbortError') {
        voiceError.value = reportError('voice.signal', error, 'برقراری ارتباط صوتی ناموفق بود.');
      }
    })
    .finally(() => {
      if (signalQueues.get(details.sender) === queued) signalQueues.delete(details.sender);
    });
}

async function sendVoiceSignal(targetSeatIndex, type, payload) {
  const room = normalizedRoomCode();
  const seatIndex = mySeatIndex();
  if (!voiceWanted.value || !room || seatIndex === null) return;

  const controller = typeof AbortController === 'function' ? new AbortController() : null;
  if (controller) signalControllers.add(controller);
  try {
    const response = await fetch(`/rooms/${roomPath()}/voice/signal`, {
      method: 'POST',
      headers: requestHeaders(),
      body: JSON.stringify({
        seat_index: seatIndex,
        rejoin_token: myRejoinToken(),
        target_seat_index: targetSeatIndex,
        type,
        payload,
      }),
      ...(controller ? { signal: controller.signal } : {}),
    });
    await responseJson(response, 'ارسال سیگنال صوتی ناموفق بود');
  } finally {
    if (controller) signalControllers.delete(controller);
  }
}

async function createOfferFor(seatIndex) {
  const seat = integerOrNull(seatIndex);
  if (
    seat === null
    || seat === mySeatIndex()
    || !shouldCreateOfferFor(seat)
    || makingOffers.has(seat)
    || !voiceWanted.value
  ) return;
  const peer = ensurePeer(seat);
  if (peer.signalingState && peer.signalingState !== 'stable') return;

  makingOffers.add(seat);
  try {
    const offer = await peer.createOffer();
    if (!voiceWanted.value || peerConnections.get(seat) !== peer) return;
    await peer.setLocalDescription(offer);
    await sendVoiceSignal(seat, 'offer', serializeDescription(peer.localDescription ?? offer));
  } catch (error) {
    if (voiceWanted.value && error?.name !== 'AbortError') {
      voiceError.value = reportError('voice.offer', error, 'شروع ارتباط صوتی ناموفق بود.');
    }
  } finally {
    makingOffers.delete(seat);
  }
}

function disconnectPresence() {
  presenceSequence += 1;
  const echo = presenceEcho;
  const name = presenceChannelName;
  presenceEcho = null;
  presenceChannelName = '';
  presenceChannel = null;
  if (echo && name) {
    try { echo.leave(name); } catch { /* connection may already be gone */ }
  }
}

function connectPresence(echo = props.echoClient) {
  const room = normalizedRoomCode();
  if (!voiceWanted.value || !localStream || !echo || !room || mySeatIndex() === null) return;

  disconnectPresence();
  const sequence = presenceSequence;
  const channelName = `games.${room}.voice`;
  presenceEcho = echo;
  presenceChannelName = channelName;
  voiceStatus.value = 'joining';

  try {
    const channel = echo.join(channelName);
    presenceChannel = channel;
    channel.here((users) => {
      if (sequence !== presenceSequence || !voiceWanted.value || presenceChannel !== channel) return;
      setVoiceSeats(users);
      voiceStatus.value = 'joined';
      voiceError.value = '';
      for (const seat of voiceSeats.value) {
        if (shouldCreateOfferFor(seat)) void createOfferFor(seat);
      }
    });
    channel.joining((user) => {
      if (sequence !== presenceSequence || !voiceWanted.value || presenceChannel !== channel) return;
      const seat = presenceSeatIndex(user);
      if (seat !== null) {
        addVoiceSeat(seat);
        if (shouldCreateOfferFor(seat)) void createOfferFor(seat);
      }
    });
    channel.leaving((user) => {
      if (sequence !== presenceSequence || presenceChannel !== channel) return;
      const seat = presenceSeatIndex(user);
      if (seat !== null) removeVoiceSeat(seat);
    });
    channel.error?.((error) => {
      if (sequence !== presenceSequence || presenceChannel !== channel) return;
      stopVoice({ status: 'error', preserveError: true });
      voiceError.value = reportError('voice.presence', error, 'ورود به گفت‌وگوی صوتی ناموفق بود.');
    });
  } catch (error) {
    stopVoice({ status: 'error', preserveError: true });
    voiceError.value = reportError('voice.presence', error, 'ورود به گفت‌وگوی صوتی ناموفق بود.');
  }
}

async function joinVoice() {
  if (voiceWanted.value || voiceStatus.value === 'joining') return;
  if (!voiceSupported.value) {
    voiceStatus.value = 'error';
    voiceError.value = 'مرورگر شما از گفت‌وگوی صوتی پشتیبانی نمی‌کند.';
    emit('error', voiceError.value, { source: 'voice.unsupported' });
    return;
  }
  if (!props.echoClient || mySeatIndex() === null) {
    voiceStatus.value = 'error';
    voiceError.value = 'برای گفت‌وگوی صوتی باید به صندلی خود و اتصال زنده دسترسی داشته باشید.';
    return;
  }

  voiceWanted.value = true;
  voiceStatus.value = 'joining';
  voiceError.value = '';
  muted.value = false;
  voiceActionSequence += 1;
  const sequence = voiceActionSequence;

  try {
    await loadRuntimeIceServers();
    if (!voiceWanted.value || sequence !== voiceActionSequence) return;

    const stream = await navigator.mediaDevices.getUserMedia({
      audio: {
        echoCancellation: true,
        noiseSuppression: true,
        autoGainControl: true,
      },
      video: false,
    });
    if (!voiceWanted.value || sequence !== voiceActionSequence) {
      for (const track of stream.getTracks()) track.stop();
      return;
    }
    localStream = stream;
    connectPresence(props.echoClient);
  } catch (error) {
    voiceWanted.value = false;
    voiceStatus.value = 'error';
    const fallback = error?.name === 'NotAllowedError'
      ? 'اجازهٔ دسترسی به میکروفن داده نشد.'
      : 'دسترسی به میکروفن ممکن نیست.';
    voiceError.value = reportError('voice.microphone', error, fallback);
  }
}

function toggleMute() {
  if (!localStream) return;
  muted.value = !muted.value;
  for (const track of localStream.getAudioTracks()) track.enabled = !muted.value;
}

function stopVoice({ status = 'idle', preserveError = false } = {}) {
  voiceWanted.value = false;
  voiceActionSequence += 1;
  disconnectPresence();
  for (const controller of signalControllers) controller.abort();
  signalControllers.clear();
  closeAllPeers();
  for (const track of localStream?.getTracks?.() ?? []) track.stop();
  localStream = null;
  voiceSeats.value = [];
  playbackBlockedSeats.value = [];
  muted.value = false;
  voiceStatus.value = status;
  if (!preserveError) voiceError.value = '';
}

function leaveVoice() {
  stopVoice();
}

function unbindRealtime() {
  try { chatChannel?.stopListening?.('.chat.message', onChatMessage); } catch { /* shared channel cleanup is best effort */ }
  try { signalChannel?.stopListening?.('.voice.signal', onVoiceSignal); } catch { /* shared channel cleanup is best effort */ }
  boundEcho = null;
  chatChannel = null;
  signalChannel = null;
}

function bindRealtime() {
  const echo = props.echoClient;
  const room = normalizedRoomCode();
  if (!echo || !room) return;
  boundEcho = echo;

  try {
    chatChannel = echo.channel(`games.${room}`);
    chatChannel.listen('.chat.message', onChatMessage);
  } catch (error) {
    chatError.value = reportError('chat.realtime', error, 'اتصال زندهٔ گفت‌وگو برقرار نشد.');
  }

  const seatIndex = mySeatIndex();
  if (seatIndex === null) return;
  try {
    signalChannel = echo.private(`games.${room}.seat.${seatIndex}`);
    signalChannel.listen('.voice.signal', onVoiceSignal);
  } catch (error) {
    voiceError.value = reportError('voice.realtime', error, 'اتصال زندهٔ صوتی برقرار نشد.');
  }
}

watch(
  () => [props.echoClient, normalizedRoomCode(), mySeatIndex()],
  ([newEcho, newRoom, newSeat], previous = []) => {
    const [oldEcho, oldRoom, oldSeat] = previous;
    const echoChanged = oldRoom !== undefined && oldEcho !== newEcho;
    const identityChanged = oldRoom !== undefined && (oldRoom !== newRoom || oldSeat !== newSeat);

    unbindRealtime();
    bindRealtime();

    if (!voiceWanted.value) return;
    if (identityChanged) {
      stopVoice();
      return;
    }
    if (echoChanged) {
      disconnectPresence();
      closeAllPeers();
      voiceSeats.value = [];
      if (newEcho && localStream) connectPresence(newEcho);
      else voiceStatus.value = 'joining';
    }
  },
  { immediate: true },
);

watch(
  () => normalizedRoomCode(),
  (room, oldRoom) => {
    if (!mounted || room === oldRoom) return;
    historySequence += 1;
    historyController?.abort();
    messages.value = [];
    draft.value = '';
    chatError.value = '';
    void loadHistory();
  },
);

onMounted(() => {
  mounted = true;
  void loadHistory();
});

onUnmounted(() => {
  mounted = false;
  historySequence += 1;
  historyController?.abort();
  unbindRealtime();
  stopVoice();
});
</script>

<template>
  <section
    class="room-chat-panel play-panel"
    dir="rtl"
    :aria-busy="chatLoading || chatSending"
    aria-label="گفت‌وگوی بازیکنان"
  >
    <header class="chat-heading">
      <span class="heading-title">
        <span class="heading-icon" aria-hidden="true">◌</span>
        <span>
          <b>گفت‌وگوی اتاق</b>
        </span>
      </span>
      <span class="chat-heading-actions">
        <i class="live-dot" :class="{ online: echoClient }" aria-hidden="true" />
        <button v-if="closable" type="button" class="chat-close" aria-label="بستن گفت‌وگو" @click="emit('close')">×</button>
      </span>
    </header>

    <div class="voice-bar" :class="{ active: voiceActive, muted }">
      <div class="voice-summary">
        <span class="microphone" aria-hidden="true">🎙</span>
        <span>
          <b>صدای زنده</b>
          <small>{{ voiceStatusLabel }}</small>
        </span>
        <em v-if="voiceWanted">{{ voiceCount }} نفر</em>
      </div>

      <div class="voice-actions">
        <button
          v-if="!voiceWanted"
          type="button"
          class="voice-join"
          :disabled="voiceStatus === 'joining' || !voiceSupported || !echoClient || !mySeat"
          aria-label="پیوستن به گفت‌وگوی صوتی"
          @click="joinVoice"
        >
          {{ voiceStatus === 'joining' ? 'در حال اتصال…' : 'پیوستن' }}
        </button>
        <template v-else>
          <button
            type="button"
            class="voice-icon-button"
            :class="{ selected: muted }"
            :aria-pressed="muted"
            :aria-label="muted ? 'روشن کردن میکروفن' : 'بی‌صدا کردن میکروفن'"
            @click="toggleMute"
          >
            {{ muted ? '🔇' : '🎤' }}
          </button>
          <button
            type="button"
            class="voice-leave"
            aria-label="ترک گفت‌وگوی صوتی"
            @click="leaveVoice"
          >
            خروج
          </button>
        </template>
      </div>

      <ul v-if="voiceWanted && voiceSeats.length" class="voice-members" aria-label="بازیکنان حاضر در گفت‌وگوی صوتی">
        <li v-for="seat in voiceSeats" :key="seat">
          <i aria-hidden="true" />{{ seatLabel(seat) }}
        </li>
      </ul>

      <button
        v-if="playbackBlockedSeats.length"
        type="button"
        class="resume-audio"
        @click="resumeRemoteAudio"
      >
        فعال‌کردن پخش صدا
      </button>
    </div>

    <p v-if="voiceError" class="panel-error voice-error" role="alert">
      {{ voiceError }}
    </p>

    <div
      ref="messageList"
      class="message-list"
      role="log"
      aria-label="پیام‌های اتاق"
      aria-live="polite"
      aria-relevant="additions"
      tabindex="0"
    >
      <p v-if="chatLoading && !messages.length" class="chat-state">در حال دریافت پیام‌ها…</p>
      <p v-else-if="!messages.length" class="chat-state">هنوز پیامی فرستاده نشده است.</p>

      <article
        v-for="message in messages"
        :key="message.identity"
        class="chat-message"
        :class="{ mine: message.seatIndex === mySeatIndex() }"
      >
        <header>
          <b>{{ seatLabel(message.seatIndex) }}</b>
        </header>
        <p dir="auto">{{ message.body }}</p>
      </article>
    </div>

    <div v-if="chatError" class="panel-error chat-error" role="alert">
      <span>{{ chatError }}</span>
      <button v-if="!chatLoading" type="button" @click="loadHistory">تلاش دوباره</button>
    </div>

    <form v-if="mySeat" class="message-composer" @submit.prevent="sendChatMessage">
      <label class="sr-only" for="room-chat-message">پیام شما</label>
      <textarea
        id="room-chat-message"
        v-model="draft"
        rows="1"
        :maxlength="MAX_MESSAGE_LENGTH"
        placeholder="پیامی بنویسید…"
        aria-label="پیام شما"
        @keydown="handleComposerKeydown"
      />
      <button type="submit" :disabled="!canSend" aria-label="ارسال پیام">
        <span aria-hidden="true">←</span>
      </button>
    </form>
    <p v-else class="spectator-note">تماشاگران می‌توانند پیام‌ها را بخوانند.</p>
  </section>
</template>

<style scoped>
.room-chat-panel.play-panel {
  grid-area: chat;
  display: flex;
  flex-direction: column;
  min-height: 0;
  height: 100%;
  overflow: hidden;
  padding: 0;
  direction: rtl;
  font-family: var(--font-fa, Tahoma, sans-serif);
}

.chat-heading {
  flex: 0 0 auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  min-height: 48px;
  margin: 0;
  padding: 9px 11px;
  border-bottom: 1px solid rgba(77, 229, 208, .14);
  background: rgba(1, 10, 14, .24);
}

.heading-title,
.voice-summary {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.chat-heading-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.chat-close {
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 1px solid rgba(95, 134, 137, .32);
  border-radius: 7px;
  background: rgba(255, 255, 255, .02);
  color: #789398;
  font: 18px/1 Arial, sans-serif;
  cursor: pointer;
}

.chat-close:hover {
  border-color: var(--color-teal, #4de5d0);
  color: var(--color-teal, #4de5d0);
  background: rgba(77, 229, 208, .05);
}

.heading-title > span:last-child,
.voice-summary > span:nth-child(2) {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.heading-title b,
.voice-summary b {
  color: var(--color-pearl, #eef7f5);
  font-size: 12px;
  font-weight: 700;
  line-height: 1.35;
}

.heading-title small,
.voice-summary small {
  overflow: hidden;
  color: #6f8b8f;
  font-size: 9px;
  line-height: 1.35;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.heading-icon {
  width: 25px;
  height: 25px;
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  border: 1px solid rgba(77, 229, 208, .28);
  border-radius: 50%;
  color: var(--color-teal, #4de5d0);
  box-shadow: inset 0 0 10px rgba(77, 229, 208, .07);
}

.live-dot {
  width: 7px;
  height: 7px;
  flex: 0 0 auto;
  border-radius: 50%;
  background: #526a6e;
  box-shadow: 0 0 0 3px rgba(82, 106, 110, .1);
}

.live-dot.online {
  background: var(--color-teal, #4de5d0);
  box-shadow: 0 0 8px rgba(77, 229, 208, .72);
}

.voice-bar {
  flex: 0 0 auto;
  margin: 8px 8px 0;
  padding: 7px;
  border: 1px solid rgba(73, 126, 132, .25);
  border-radius: 8px;
  background: rgba(2, 12, 17, .56);
}

.voice-bar.active {
  border-color: rgba(77, 229, 208, .32);
  background: rgba(77, 229, 208, .035);
}

.voice-bar.muted {
  border-color: rgba(217, 168, 78, .34);
}

.voice-summary {
  padding-left: 64px;
  position: relative;
}

.microphone {
  width: 25px;
  height: 25px;
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 7px;
  background: rgba(77, 229, 208, .08);
  font-size: 12px;
  filter: grayscale(.25);
}

.voice-summary em {
  margin-right: auto;
  color: var(--color-teal, #4de5d0);
  font-size: 9px;
  font-style: normal;
  white-space: nowrap;
}

.voice-actions {
  position: absolute;
  top: 7px;
  left: 7px;
  display: flex;
  align-items: center;
  gap: 4px;
}

.voice-bar {
  position: relative;
}

.voice-actions button,
.resume-audio {
  min-height: 25px;
  border-radius: 6px;
  font-family: inherit;
  font-size: 9px;
  cursor: pointer;
}

.voice-join {
  padding: 4px 8px;
  border: 1px solid rgba(77, 229, 208, .45);
  background: rgba(77, 229, 208, .07);
  color: var(--color-teal, #4de5d0);
}

.voice-icon-button {
  width: 27px;
  padding: 2px;
  border: 1px solid rgba(77, 229, 208, .35);
  background: rgba(77, 229, 208, .05);
  color: var(--color-pearl, #eef7f5);
  font-size: 11px !important;
}

.voice-icon-button.selected {
  border-color: rgba(217, 168, 78, .55);
  background: rgba(217, 168, 78, .1);
}

.voice-leave {
  padding: 3px 6px;
  border: 1px solid rgba(205, 103, 99, .4);
  background: rgba(205, 103, 99, .06);
  color: #d7837c;
}

.voice-actions button:disabled {
  opacity: .35;
  cursor: not-allowed;
}

.voice-members {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 6px 0 0;
  padding: 5px 0 0;
  border-top: 1px solid rgba(72, 120, 126, .16);
  list-style: none;
}

.voice-members li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  max-width: 100%;
  padding: 2px 5px;
  border-radius: 999px;
  background: rgba(77, 229, 208, .055);
  color: #8ca7aa;
  font-size: 9px;
}

.voice-members i {
  width: 4px;
  height: 4px;
  flex: 0 0 auto;
  border-radius: 50%;
  background: var(--color-teal, #4de5d0);
  box-shadow: 0 0 4px rgba(77, 229, 208, .8);
}

.resume-audio {
  width: 100%;
  margin-top: 5px;
  border: 1px solid rgba(217, 168, 78, .4);
  background: rgba(217, 168, 78, .07);
  color: var(--color-amber-bright, #f3cf77);
}

.message-list {
  flex: 1 1 auto;
  min-height: 70px;
  overflow-x: hidden;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 9px 8px;
  scrollbar-color: rgba(77, 229, 208, .25) transparent;
  scrollbar-width: thin;
}

.message-list:focus-visible,
.message-composer textarea:focus-visible,
.room-chat-panel button:focus-visible {
  outline: 1px solid var(--color-teal, #4de5d0);
  outline-offset: 2px;
}

.chat-state,
.spectator-note {
  margin: auto;
  padding: 10px;
  color: #617c80;
  font-size: 11px;
  line-height: 1.7;
  text-align: center;
}

.chat-message {
  width: fit-content;
  max-width: 91%;
  align-self: flex-end;
  padding: 6px 7px;
  border: 1px solid rgba(80, 126, 132, .2);
  border-radius: 8px 8px 8px 3px;
  background: rgba(8, 29, 37, .76);
}

.chat-message.mine {
  align-self: flex-start;
  border-color: rgba(77, 229, 208, .26);
  border-radius: 8px 8px 3px 8px;
  background: rgba(27, 79, 83, .34);
}

.chat-message > header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 0 0 3px;
}

.chat-message > header b {
  overflow: hidden;
  color: var(--color-teal, #4de5d0);
  font-size: 10px;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chat-message.mine > header b {
  color: var(--color-amber-bright, #f3cf77);
}

.chat-message time {
  color: #537075;
  direction: ltr;
  font: 9px var(--font-mono, monospace);
}

.chat-message p {
  margin: 0;
  overflow-wrap: anywhere;
  color: #c2d2d0;
  font-size: 12px;
  line-height: 1.65;
  white-space: pre-wrap;
}

.panel-error {
  flex: 0 0 auto;
  margin: 5px 8px 0;
  padding: 5px 7px;
  border: 1px solid rgba(205, 103, 99, .3);
  border-radius: 6px;
  background: rgba(205, 103, 99, .055);
  color: #d58a82;
  font-size: 9px;
  line-height: 1.55;
}

.chat-error {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.chat-error span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.chat-error button {
  flex: 0 0 auto;
  min-height: 24px;
  padding: 2px 5px;
  border: 1px solid currentColor;
  border-radius: 4px;
  background: transparent;
  color: inherit;
  font-family: inherit;
  font-size: 9px;
  cursor: pointer;
}

.message-composer {
  flex: 0 0 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 31px;
  gap: 5px;
  padding: 7px 8px 8px;
  border-top: 1px solid rgba(77, 229, 208, .12);
  background: rgba(1, 9, 13, .32);
}

.message-composer textarea {
  width: 100%;
  min-height: 31px;
  max-height: 70px;
  resize: vertical;
  padding: 7px 8px;
  border: 1px solid rgba(80, 133, 138, .3);
  border-radius: 7px;
  background: rgba(1, 10, 14, .72);
  color: var(--color-pearl, #eef7f5);
  font-family: inherit;
  font-size: 12px;
  line-height: 1.55;
}

.message-composer textarea::placeholder {
  color: #526c71;
}

.message-composer button {
  display: grid;
  place-items: center;
  border: 1px solid rgba(77, 229, 208, .48);
  border-radius: 7px;
  background: rgba(77, 229, 208, .09);
  color: var(--color-teal, #4de5d0);
  cursor: pointer;
}

.message-composer button:not(:disabled):hover {
  background: rgba(77, 229, 208, .16);
}

.message-composer button:disabled {
  opacity: .28;
  cursor: not-allowed;
}

.message-composer button span {
  font-size: 14px;
  line-height: 1;
}

.spectator-note {
  flex: 0 0 auto;
  width: 100%;
  margin: 0;
  border-top: 1px solid rgba(77, 229, 208, .1);
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  margin: -1px;
  padding: 0;
  border: 0;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
}

@media (max-width: 700px) {
  .room-chat-panel.play-panel {
    min-height: 320px;
  }

  .chat-message p,
  .message-composer textarea {
    font-size: 13px;
  }

  .heading-title b,
  .voice-summary b {
    font-size: 13px;
  }
}

@media (max-height: 520px) {
  .room-chat-panel.play-panel { min-height:0; }
  .chat-heading { min-height:40px; padding:5px 8px; }
  .voice-bar { margin:4px 6px 0; padding:4px 5px; }
  .voice-members { max-height:34px; overflow-y:auto; margin-top:3px; padding-top:3px; }
  .message-list { min-height:42px; gap:4px; padding:5px 6px; }
  .message-composer { padding:4px 6px 5px; }
  .message-composer textarea { max-height:52px; resize:none; }
}

@media (prefers-reduced-motion: no-preference) {
  .live-dot.online {
    animation: chat-live-pulse 2.2s ease-in-out infinite;
  }
}

@keyframes chat-live-pulse {
  50% { opacity: .55; }
}
</style>
