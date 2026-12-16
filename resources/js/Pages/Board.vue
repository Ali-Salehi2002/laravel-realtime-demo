<!-- Drop-in replacement for resources/js/Pages/Play.vue -->
<script setup>
import { ref, shallowRef, onMounted, onUnmounted, computed } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from '../Components/GameCard.vue';
import LordCard from '../Components/LordCard.vue';
import ThreatGauge from '../Components/ThreatGauge.vue';
import ExplorePanel from '../Components/ExplorePanel.vue';
import PendingInteractionOverlay from '../Components/PendingInteractionOverlay.vue';
import RecruitLordPanel from '../Components/RecruitLordPanel.vue';
import ControlLocationPanel from '../Components/ControlLocationPanel.vue';
import ScoreboardOverlay from '../Components/ScoreboardOverlay.vue';
import ActivatedPowersPanel from '../Components/ActivatedPowersPanel.vue';
import PlayerTableau from '../Components/PlayerTableau.vue';
import LordZoomOverlay from '../Components/LordZoomOverlay.vue';
import SeatAlliesOverlay from '../Components/SeatAlliesOverlay.vue';
import LocationZoomOverlay from '../Components/LocationZoomOverlay.vue';
import UndoVoteOverlay from '../Components/UndoVoteOverlay.vue';
import RoomChatPanel from '../Components/RoomChatPanel.vue';
import GameHistoryPanel from '../Components/GameHistoryPanel.vue';
import BoardThemePicker from '../Components/BoardThemePicker.vue';
import { loadBoardTheme, saveBoardTheme } from '../boardTheme';
import { makeEcho } from '../echo';
import { joinRoomPresence } from '../roomPresence';
import { findMySeat } from '../seatIdentity';
import { sendAction, registerHandUpdater, registerStateUpdater } from '../gameActions';
import { sortHand, isGroupStart } from '../cardSort';
import { playerLogo } from '../playerLogos';
import { loadAudioPreferences, saveAudioPreference } from '../audioPreferences';
import {
  createGameSoundPlayer,
  keyChangesBetween,
  locationChangesBetween,
  lordChangesBetween,
  monsterTokenChangesBetween,
  pearlChangesBetween,
  totalAvailableKeys,
} from '../pearlFeedback';

const props = defineProps({ roomCode: String, seatNames: Object, seatIdentity: Object });
const state = ref(null);
const boardTheme = ref(loadBoardTheme());
const loadError = ref('');
const gameStatus = ref('active');
const hand = ref([]);
const lordDefs = ref({});
const mySeat = ref(findMySeat(props.roomCode, props.seatIdentity));
const actionError = ref('');
const recruitTarget = ref(null);
const buyBusy = ref(false);
const zoomLordSlug = ref(null);
const expandedSeat = ref(null);
const locationDefs = ref({});
const zoomLocationSlug = ref(null);
const selectedSupportRaces = ref([]);
const toastMessage = ref(null);
const realtime = shallowRef(null);
const historyEvents = ref([]);
const historyLoading = ref(false);
const historyError = ref('');
const historyOpen = ref(false);
const chatOpen = ref(false);
const unreadChatCount = ref(0);
const pearlFeedback = ref({});
const keyFeedback = ref({});
const monsterTokenFeedback = ref({});
const lordFeedback = ref({});
const locationFeedback = ref({});
const monsterEvent = ref(null);
const cardRevealEvent = ref(null);
const effectsSoundEnabled = ref(true);
const backgroundMusicEnabled = ref(true);
const onlineSeatIndexes = ref([]);
const reconnectedSeatIndexes = ref([]);
const presenceReady = ref(false);
const sortedHand = computed(() => sortHand(hand.value));
const gameSound = createGameSoundPlayer();
const pearlFeedbackTimers = new Map();
const keyFeedbackTimers = new Map();
const monsterTokenFeedbackTimers = new Map();
const lordFeedbackTimers = new Map();
const locationFeedbackTimers = new Map();
const reconnectTimers = new Map();
const disconnectedPresenceSeats = new Set();
let echo;
let presence;
let toastTimer = null;
let monsterEventTimer = null;
let cardRevealEventTimer = null;
let pearlFeedbackId = 0;
let seatFeedbackId = 0;
let monsterFeedbackId = 0;
let latestStateEventSeq = null;
let latestStateEventType = null;
let statePoll = null;
let statePollInFlight = false;

const STATE_POLL_INTERVAL_MS = 2500;

const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];
const RACE_ICONS = {
  octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
  jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
};

function selectBoardTheme(theme) {
  boardTheme.value = theme;
  saveBoardTheme(theme);
}

function showToast(message) {
  toastMessage.value = message;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toastMessage.value = null; }, 3500);
}

function isSeatOnline(seatIndex) {
  return onlineSeatIndexes.value.includes(Number(seatIndex));
}

function addOnlineSeat(seatIndex) {
  onlineSeatIndexes.value = [...new Set([...onlineSeatIndexes.value, Number(seatIndex)])]
    .sort((left, right) => left - right);
}

function removeOnlineSeat(seatIndex) {
  onlineSeatIndexes.value = onlineSeatIndexes.value.filter((item) => item !== Number(seatIndex));
}

function markSeatReconnected(seatIndex) {
  const normalized = Number(seatIndex);
  reconnectedSeatIndexes.value = [...new Set([...reconnectedSeatIndexes.value, normalized])];
  window.clearTimeout(reconnectTimers.get(normalized));
  reconnectTimers.set(normalized, window.setTimeout(() => {
    reconnectedSeatIndexes.value = reconnectedSeatIndexes.value.filter((item) => item !== normalized);
    reconnectTimers.delete(normalized);
  }, 3200));
}

function presenceLabel(seatIndex) {
  if (!presenceReady.value) return 'در حال بررسی اتصال';
  if (reconnectedSeatIndexes.value.includes(Number(seatIndex))) return 'دوباره متصل شد';
  return isSeatOnline(seatIndex) ? 'متصل' : 'ارتباط قطع است';
}

function bindRoomPresence() {
  if (!mySeat.value || !echo) return;

  presence = joinRoomPresence(echo, props.roomCode, {
    onHere: (seatIndexes) => {
      onlineSeatIndexes.value = seatIndexes;
      presenceReady.value = true;
    },
    onJoin: (seatIndex) => {
      const reconnected = disconnectedPresenceSeats.delete(seatIndex);
      addOnlineSeat(seatIndex);
      presenceReady.value = true;
      if (reconnected) {
        markSeatReconnected(seatIndex);
        showToast(`${seatLabel(seatIndex)} دوباره متصل شد.`);
      }
    },
    onLeave: (seatIndex) => {
      removeOnlineSeat(seatIndex);
      disconnectedPresenceSeats.add(seatIndex);
      presenceReady.value = true;
    },
    onError: () => {
      presenceReady.value = false;
      onlineSeatIndexes.value = [];
    },
  });
}

function padSlots(items, size) {
  const output = [...(items || [])];
  while (output.length < size) output.push(null);
  return output;
}

function totalKeys(seatPublic) {
  return totalAvailableKeys(seatPublic, lordDefs.value);
}

registerHandUpdater((newHand) => { hand.value = newHand; });
registerStateUpdater((event) => { applyStateDelivery(event); });

async function proposeUndo() {
  try { await sendAction(props.roomCode, mySeat.value, 'propose_undo'); }
  catch (error) { showToast(error.message); }
}

async function fetchJson(url, options) {
  const response = await fetch(url, options);
  if (!response.ok) throw new Error(`Request failed (${response.status})`);
  return response.json();
}

async function loadLocationDefs() { locationDefs.value = await fetchJson('/locations'); }
async function loadLordDefs() { lordDefs.value = await fetchJson('/lord-definitions'); }
async function loadState() {
  const data = await fetchJson(`/rooms/${props.roomCode}/state`);
  state.value = data.state;
  gameStatus.value = data.status;
  gameSound.setMusicPaused(document.visibilityState === 'hidden' || data.status === 'finished');
  const eventSeq = Number(data.event_seq);
  latestStateEventSeq = Number.isFinite(eventSeq) ? eventSeq : null;
  latestStateEventType = data.last_event?.type ?? null;
}

async function syncLatestState() {
  if (statePollInFlight) return;
  statePollInFlight = true;
  try {
    const data = await fetchJson(`/rooms/${props.roomCode}/state`);
    applyStateDelivery(data);
  } catch {
    // Realtime remains active; the next poll or tab focus retries automatically.
  } finally {
    statePollInFlight = false;
  }
}

function handleBoardVisibilityChange() {
  gameSound.setMusicPaused(
    document.visibilityState === 'hidden' || gameStatus.value === 'finished',
  );
  if (document.visibilityState === 'visible') syncLatestState();
}
async function loadHand() {
  if (!mySeat.value) return;
  const data = await fetchJson(`/rooms/${props.roomCode}/hand`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    body: JSON.stringify({ seat_index: mySeat.value.seatIndex, rejoin_token: mySeat.value.token }),
  });
  hand.value = data.hand;
}

async function loadHistory() {
  historyLoading.value = true;
  historyError.value = '';

  try {
    const data = await fetchJson(`/rooms/${props.roomCode}/events`);
    historyEvents.value = Array.isArray(data.events) ? data.events : [];
  } catch (error) {
    historyError.value = 'دریافت تاریخچه اقدامات ناموفق بود.';
  } finally {
    historyLoading.value = false;
  }
}

function appendHistoryEvent(event) {
  if (!event?.type) return;

  const seq = Number.isInteger(event.seq) ? event.seq : Number(event.seq);
  const normalized = { ...event, seq: Number.isFinite(seq) ? seq : null };
  let current = [...historyEvents.value];

  if (normalized.type === 'undo_performed' && normalized.seq !== null) {
    current = current.filter((item) => Number(item.seq) < normalized.seq);
  } else if (normalized.seq !== null) {
    current = current.filter((item) => Number(item.seq) !== normalized.seq);
  }

  current.push(normalized);
  current.sort((a, b) => Number(a.seq ?? 0) - Number(b.seq ?? 0));
  historyEvents.value = current.slice(-50);
}

function closeChat() {
  chatOpen.value = false;
}

function toggleChat() {
  chatOpen.value = !chatOpen.value;
  if (chatOpen.value) unreadChatCount.value = 0;
}

function handleChatMessage({ seatIndex } = {}) {
  if (!chatOpen.value && seatIndex !== mySeat.value?.seatIndex) {
    unreadChatCount.value += 1;
  }
}

function handleBoardKeydown(event) {
  if (event.key === 'Escape' && chatOpen.value) closeChat();
}

function pearlFeedbackFor(seatIndex) {
  return pearlFeedback.value[String(seatIndex)] ?? null;
}

function monsterTokenFeedbackFor(seatIndex) {
  return monsterTokenFeedback.value[String(seatIndex)] ?? null;
}

function keyFeedbackFor(seatIndex) {
  return keyFeedback.value[String(seatIndex)] ?? null;
}

function lordFeedbackFor(seatIndex) {
  return lordFeedback.value[String(seatIndex)] ?? null;
}

function locationFeedbackFor(seatIndex) {
  return locationFeedback.value[String(seatIndex)] ?? null;
}

function signedResourceDelta(change) {
  return change.delta > 0 ? `+${change.delta}` : `${change.delta}`;
}

function pearlChangeLabel(change) {
  const action = change.delta > 0 ? 'گرفت' : 'از دست داد';
  return `${seatLabel(change.seatIndex)} ${Math.abs(change.delta)} مروارید ${action}`;
}

function monsterTokenChangeLabel(change) {
  const action = change.delta > 0 ? 'گرفت' : 'از دست داد';
  return `${seatLabel(change.seatIndex)} ${Math.abs(change.delta)} نشان هیولا ${action}`;
}

function keyChangeLabel(change) {
  const action = change.delta > 0 ? 'گرفت' : 'از دست داد';
  return `${seatLabel(change.seatIndex)} ${Math.abs(change.delta)} کلید ${action}`;
}

function collectionChangeKind(change) {
  if (change.gained?.length && change.lost?.length) return 'swap';
  return change.gained?.length ? 'gain' : 'loss';
}

function collectionChangeSymbol(change) {
  if (change.gained?.length && change.lost?.length) return '↔';
  if (change.gained?.length) return `+${change.gained.length}`;
  return `-${change.lost?.length ?? 0}`;
}

function collectionChangeLabel(change, itemName) {
  const gained = change.gained?.length ?? 0;
  const lost = change.lost?.length ?? 0;
  if (gained && lost) return `${seatLabel(change.seatIndex)} ${itemName} را جایگزین کرد`;
  return `${seatLabel(change.seatIndex)} ${gained || lost} ${itemName} ${gained ? 'گرفت' : 'از دست داد'}`;
}

function clearPearlFeedback(seatKey, id) {
  if (pearlFeedback.value[seatKey]?.id !== id) return;

  const nextFeedback = { ...pearlFeedback.value };
  delete nextFeedback[seatKey];
  pearlFeedback.value = nextFeedback;
  pearlFeedbackTimers.delete(seatKey);
}

function showPearlFeedback(changes) {
  if (!changes.length) return;

  const nextFeedback = { ...pearlFeedback.value };
  for (const change of changes) {
    const seatKey = String(change.seatIndex);
    const id = ++pearlFeedbackId;
    nextFeedback[seatKey] = { ...change, id };

    clearTimeout(pearlFeedbackTimers.get(seatKey));
    pearlFeedbackTimers.set(
      seatKey,
      setTimeout(() => clearPearlFeedback(seatKey, id), 1500),
    );
  }
  pearlFeedback.value = nextFeedback;

  if (effectsSoundEnabled.value && document.visibilityState !== 'hidden') {
    gameSound.playPearls(changes);
  }
}

function clearMonsterTokenFeedback(seatKey, id) {
  if (monsterTokenFeedback.value[seatKey]?.id !== id) return;

  const nextFeedback = { ...monsterTokenFeedback.value };
  delete nextFeedback[seatKey];
  monsterTokenFeedback.value = nextFeedback;
  monsterTokenFeedbackTimers.delete(seatKey);
}

function showMonsterTokenFeedback(changes) {
  if (!changes.length) return;

  const nextFeedback = { ...monsterTokenFeedback.value };
  for (const change of changes) {
    const seatKey = String(change.seatIndex);
    const id = ++monsterFeedbackId;
    nextFeedback[seatKey] = { ...change, id };

    clearTimeout(monsterTokenFeedbackTimers.get(seatKey));
    monsterTokenFeedbackTimers.set(
      seatKey,
      setTimeout(() => clearMonsterTokenFeedback(seatKey, id), 1500),
    );
  }
  monsterTokenFeedback.value = nextFeedback;

  if (effectsSoundEnabled.value && document.visibilityState !== 'hidden') {
    gameSound.playMonsterTokens(changes);
  }
}

function clearSeatFeedback(feedbackRef, timers, seatKey, id) {
  if (feedbackRef.value[seatKey]?.id !== id) return;

  const nextFeedback = { ...feedbackRef.value };
  delete nextFeedback[seatKey];
  feedbackRef.value = nextFeedback;
  timers.delete(seatKey);
}

function showSeatFeedback(feedbackRef, timers, changes, playSound) {
  if (!changes.length) return;

  const nextFeedback = { ...feedbackRef.value };
  for (const change of changes) {
    const seatKey = String(change.seatIndex);
    const id = ++seatFeedbackId;
    nextFeedback[seatKey] = { ...change, id };

    clearTimeout(timers.get(seatKey));
    timers.set(
      seatKey,
      setTimeout(() => clearSeatFeedback(feedbackRef, timers, seatKey, id), 1550),
    );
  }
  feedbackRef.value = nextFeedback;

  if (effectsSoundEnabled.value && document.visibilityState !== 'hidden') playSound(changes);
}

function showKeyFeedback(changes) {
  showSeatFeedback(keyFeedback, keyFeedbackTimers, changes, (items) => gameSound.playKeys(items));
}

function showLordFeedback(changes) {
  showSeatFeedback(lordFeedback, lordFeedbackTimers, changes, (items) => gameSound.playLords(items));
}

function showLocationFeedback(changes) {
  showSeatFeedback(locationFeedback, locationFeedbackTimers, changes, (items) => gameSound.playLocations(items));
}

function showMonsterEvent(kind, trackIndex = null) {
  const id = ++monsterFeedbackId;
  monsterEvent.value = { id, kind, trackIndex };
  clearTimeout(monsterEventTimer);
  monsterEventTimer = setTimeout(() => {
    if (monsterEvent.value?.id === id) monsterEvent.value = null;
  }, kind === 'encounter' ? 900 : 820);

  if (!effectsSoundEnabled.value || document.visibilityState === 'hidden') return;
  if (kind === 'encounter') gameSound.playMonsterEncounter();
  else gameSound.playMonsterDefeat();
}

function handleMonsterEvent(nextState, lastEvent) {
  if (lastEvent?.type === 'monster_fought') {
    showMonsterEvent('defeated');
    return;
  }

  if (!['explore_started', 'explore_continued'].includes(lastEvent?.type)) return;
  const track = nextState?.board?.exploration_track;
  const newestCard = Array.isArray(track) ? track[track.length - 1]?.card : null;
  if (newestCard?.type === 'monster') showMonsterEvent('encounter', track.length - 1);
}

function showCardRevealEvent(kind, details = {}) {
  const id = ++seatFeedbackId;
  cardRevealEvent.value = { id, kind, ...details };
  clearTimeout(cardRevealEventTimer);
  cardRevealEventTimer = setTimeout(() => {
    if (cardRevealEvent.value?.id === id) cardRevealEvent.value = null;
  }, 720);

  if (effectsSoundEnabled.value && document.visibilityState !== 'hidden') {
    gameSound.playCardReveal(kind);
  }
}

function handleCardRevealEvent(nextState, lastEvent) {
  if (lastEvent?.type === 'plot_at_court' && lastEvent.details?.lord_revealed) {
    showCardRevealEvent('lord', { slug: lastEvent.details.lord_revealed });
    return;
  }

  if (!['explore_started', 'explore_continued'].includes(lastEvent?.type)) return;
  const track = nextState?.board?.exploration_track;
  const newestCard = Array.isArray(track) ? track[track.length - 1]?.card : null;
  if (newestCard?.type === 'ally') {
    showCardRevealEvent('ally', { trackIndex: track.length - 1 });
  }
}

function applyRealtimeState(nextState, lastEvent) {
  const previousState = state.value;
  const previousSeats = previousState?.seats_public;
  const nextSeats = nextState?.seats_public;
  const pearlChanges = pearlChangesBetween(previousSeats, nextSeats);
  const keyChanges = keyChangesBetween(previousSeats, nextSeats, lordDefs.value);
  const monsterChanges = monsterTokenChangesBetween(previousSeats, nextSeats);
  const lordChanges = lordChangesBetween(previousSeats, nextSeats);
  const locationChanges = locationChangesBetween(previousSeats, nextSeats);
  const previousActiveSeat = previousState?.turn?.active_seat;
  const nextActiveSeat = nextState?.turn?.active_seat;
  const turnChanged = Number.isInteger(previousActiveSeat)
    && Number.isInteger(nextActiveSeat)
    && previousActiveSeat !== nextActiveSeat;
  state.value = nextState;
  showPearlFeedback(pearlChanges);
  showKeyFeedback(keyChanges);
  showMonsterTokenFeedback(monsterChanges);
  showLordFeedback(lordChanges);
  showLocationFeedback(locationChanges);
  handleMonsterEvent(nextState, lastEvent);
  handleCardRevealEvent(nextState, lastEvent);
  if (
    turnChanged
    && gameStatus.value !== 'finished'
    && effectsSoundEnabled.value
    && document.visibilityState !== 'hidden'
  ) {
    gameSound.playTurnChange();
  }
}

function applyStateDelivery({ state: nextState, last_event: lastEvent, event_seq: eventSeq, status } = {}) {
  if (!nextState) return false;

  const normalizedSeq = Number(eventSeq);
  if (Number.isFinite(normalizedSeq)) {
    if (normalizedSeq === latestStateEventSeq) {
      const isNewUndoAtReusedSequence = lastEvent?.type === 'undo_performed'
        && latestStateEventType !== 'undo_performed';
      if (!isNewUndoAtReusedSequence) return false;
    }
    if (
      latestStateEventSeq !== null
      && normalizedSeq < latestStateEventSeq
      && lastEvent?.type !== 'undo_performed'
    ) return false;
    latestStateEventSeq = normalizedSeq;
    latestStateEventType = lastEvent?.type ?? null;
  }

  if (status) gameStatus.value = status;
  applyRealtimeState(nextState, lastEvent);
  gameSound.setMusicPaused(
    document.visibilityState === 'hidden' || gameStatus.value === 'finished',
  );
  if (lastEvent?.type === 'game_restarted') historyEvents.value = [];
  else appendHistoryEvent(lastEvent);
  if (lastEvent?.type === 'lord_recruited' && lastEvent.details?.ability_skipped && mySeat.value?.seatIndex === lastEvent.actor_seat) {
    showToast('قدرت این لرد در حال حاضر هدفی برای اعمال نداشت.');
  }
  return true;
}

async function unlockGameAudio() {
  if (await gameSound.unlock()) {
    window.removeEventListener('pointerdown', unlockGameAudio);
    window.removeEventListener('keydown', unlockGameAudio);
  }
}

function toggleEffectsSound() {
  effectsSoundEnabled.value = !effectsSoundEnabled.value;
  gameSound.setEffectsEnabled(effectsSoundEnabled.value);
  saveAudioPreference('effects', effectsSoundEnabled.value);
  if (effectsSoundEnabled.value) unlockGameAudio();
}

function toggleBackgroundMusic() {
  backgroundMusicEnabled.value = !backgroundMusicEnabled.value;
  gameSound.setMusicEnabled(backgroundMusicEnabled.value);
  saveAudioPreference('music', backgroundMusicEnabled.value);
  if (backgroundMusicEnabled.value) unlockGameAudio();
}

onMounted(async () => {
  const audioPreferences = loadAudioPreferences();
  effectsSoundEnabled.value = audioPreferences.effects;
  backgroundMusicEnabled.value = audioPreferences.music;
  gameSound.setEffectsEnabled(effectsSoundEnabled.value);
  gameSound.setMusicEnabled(backgroundMusicEnabled.value);
  gameSound.setMusicPaused(document.visibilityState === 'hidden');
  window.addEventListener('keydown', handleBoardKeydown);
  window.addEventListener('pointerdown', unlockGameAudio);
  window.addEventListener('keydown', unlockGameAudio);
  try {
    await Promise.all([loadState(), loadHand(), loadLordDefs(), loadLocationDefs()]);
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : 'Unable to load the game.';
    return;
  }
  statePoll = window.setInterval(syncLatestState, STATE_POLL_INTERVAL_MS);
  document.addEventListener('visibilitychange', handleBoardVisibilityChange);
  window.addEventListener('focus', syncLatestState);
  await loadHistory();
  echo = makeEcho(
    mySeat.value?.token ?? null,
    props.roomCode,
    mySeat.value?.seatIndex ?? null,
  );
  realtime.value = echo;
  bindRoomPresence();
  echo.channel(`games.${props.roomCode}`).listen('.state.updated', (event) => {
    applyStateDelivery(event);
  });
  if (mySeat.value) {
    echo.private(`games.${props.roomCode}.seat.${mySeat.value.seatIndex}`)
      .listen('.hand.updated', (event) => { hand.value = event.hand; });
  }
});
onUnmounted(() => {
  window.removeEventListener('keydown', handleBoardKeydown);
  window.removeEventListener('pointerdown', unlockGameAudio);
  window.removeEventListener('keydown', unlockGameAudio);
  window.removeEventListener('focus', syncLatestState);
  document.removeEventListener('visibilitychange', handleBoardVisibilityChange);
  if (statePoll) window.clearInterval(statePoll);
  presence?.leave();
  for (const timer of reconnectTimers.values()) window.clearTimeout(timer);
  reconnectTimers.clear();
  for (const timer of pearlFeedbackTimers.values()) clearTimeout(timer);
  pearlFeedbackTimers.clear();
  for (const timer of keyFeedbackTimers.values()) clearTimeout(timer);
  keyFeedbackTimers.clear();
  for (const timer of monsterTokenFeedbackTimers.values()) clearTimeout(timer);
  monsterTokenFeedbackTimers.clear();
  for (const timer of lordFeedbackTimers.values()) clearTimeout(timer);
  lordFeedbackTimers.clear();
  for (const timer of locationFeedbackTimers.values()) clearTimeout(timer);
  locationFeedbackTimers.clear();
  clearTimeout(monsterEventTimer);
  clearTimeout(cardRevealEventTimer);
  gameSound.dispose();
  realtime.value = null;
  echo?.disconnect();
});

const playersInTurnOrder = computed(() => {
  const seats = state.value?.seats_public ?? [];
  const order = state.value?.turn_order;
  if (!Array.isArray(order) || order.length !== seats.length) return seats;

  const seatsByIndex = new Map(seats.map((seat) => [Number(seat.seat_index), seat]));
  const orderedSeats = order.map((seatIndex) => seatsByIndex.get(Number(seatIndex)));
  return orderedSeats.every(Boolean) && new Set(orderedSeats).size === seats.length
    ? orderedSeats
    : seats;
});
const activeSeatIndex = computed(() => state.value?.turn?.active_seat);
const isMyTurn = computed(() => mySeat.value && activeSeatIndex.value === mySeat.value.seatIndex);
const isLastTurn = computed(() => state.value?.end_game?.remaining_final_turns?.includes(activeSeatIndex.value) ?? false);
const canRecruitNow = computed(() => isMyTurn.value && state.value?.turn?.phase === 'plot_at_court');
const showControlLocation = computed(() => isMyTurn.value && state.value?.turn?.phase === 'must_control_location');
const myPublicSeat = computed(() => state.value && mySeat.value
  ? state.value.seats_public.find((seat) => seat.seat_index === mySeat.value.seatIndex)
  : null);
const myPearls = computed(() => myPublicSeat.value?.pearls ?? 0);
const myTotalKeys = computed(() => myPublicSeat.value ? totalKeys(myPublicSeat.value) : 0);
const armedSelfDiscount = computed(() => {
  if (!state.value || !mySeat.value) return 0;
  const armed = state.value.armed_abilities.find((ability) => ability.fires_on === 'self_recruit_lord' && ability.owner_seat === mySeat.value.seatIndex);
  return armed ? armed.params.amount : 0;
});
const hasAlchemist = computed(() => myPublicSeat.value?.recruited_lords
  .some((lord) => lord.lord_slug === 'alchemist' && lord.status === 'free') ?? false);
const canPlot = computed(() => state.value && state.value.board.court.length < 6 && state.value.board.lord_deck_count > 0 && myPearls.value >= 1);
const availableCouncilRaces = computed(() => state.value
  ? Object.entries(state.value.board.council).filter(([, count]) => count > 0).map(([race]) => race)
  : []);
const courtSlots = computed(() => padSlots(state.value?.board?.court, 6));
const trackSlots = computed(() => padSlots(state.value?.board?.exploration_track, 7));
const zoomCanRecruit = computed(() => canRecruitNow.value && zoomLordSlug.value && state.value?.board?.court?.includes(zoomLordSlug.value));
const expandedSeatPublic = computed(() => expandedSeat.value !== null
  ? state.value.seats_public.find((seat) => seat.seat_index === expandedSeat.value)
  : null);
const isMyBuyDecision = computed(() => state.value.pending?.type === 'ally_buy_offer' && mySeat.value && state.value.pending.payload.current_seat === mySeat.value.seatIndex);
const allyOfferPrice = computed(() => state.value?.pending?.type === 'ally_buy_offer'
  ? state.value.pending.payload.price
  : null);
const undoStepsAvailable = computed(() => state.value?.undo_steps_available ?? null);
const canUndo = computed(() => undoStepsAvailable.value === null || undoStepsAvailable.value > 0);

function seatLabel(seatIndex) { return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`; }
function reloadPage() { window.location.reload(); }
function raceIcon(race) { return RACE_ICONS[race]; }
function isOfferedSlot(index) { return state.value.pending?.type === 'ally_buy_offer' && state.value.pending.payload.card_index === index; }
function openLordZoom(slug) { if (slug) zoomLordSlug.value = slug; }
function confirmRecruitFromZoom() { recruitTarget.value = zoomLordSlug.value; zoomLordSlug.value = null; }
function toggleSupportRace(race) {
  if (!hasAlchemist.value) { doRequestSupport(race); return; }
  const index = selectedSupportRaces.value.indexOf(race);
  if (index === -1 && selectedSupportRaces.value.length < 2) selectedSupportRaces.value.push(race);
  else if (index !== -1) selectedSupportRaces.value.splice(index, 1);
}

async function confirmSupport() {
  actionError.value = '';
  try {
    await sendAction(props.roomCode, mySeat.value, 'request_support', {
      race: selectedSupportRaces.value[0], second_race: selectedSupportRaces.value[1] ?? null,
    });
    selectedSupportRaces.value = [];
  } catch (error) { actionError.value = error.message; }
}
async function buyCard() {
  buyBusy.value = true; actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'explore_buy'); }
  catch (error) { actionError.value = error.message; }
  finally { buyBusy.value = false; }
}
async function passCard() {
  buyBusy.value = true; actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'explore_pass'); }
  catch (error) { actionError.value = error.message; }
  finally { buyBusy.value = false; }
}
async function doPlot() {
  actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'plot_at_court'); }
  catch (error) { actionError.value = error.message; }
}
async function doRequestSupport(race) {
  actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'request_support', { race }); }
  catch (error) { actionError.value = error.message; }
}
</script>

<template>
  <div v-if="toastMessage" class="game-toast show">{{ toastMessage }}</div>

  <main v-if="state" class="play-shell" :class="{ spectator: !mySeat }" :data-board-theme="boardTheme" dir="rtl">
    <header class="play-topbar">
      <div class="room-tools">
        <div class="room-id"><span>اتاق</span><b>#{{ roomCode }}</b></div>
        <BoardThemePicker :theme="boardTheme" @select="selectBoardTheme" />
      </div>
      <div class="turn-status">
        <div class="turn-pill" :class="{ mine: isMyTurn }"><i /><small>نوبت</small><strong>{{ seatLabel(activeSeatIndex) }}</strong></div>
        <div v-if="isLastTurn" class="last-turn-badge">
          <Icon icon="mdi:timer-alert-outline" aria-hidden="true" />
          <span>{{ isMyTurn ? 'آخرین نوبت شما' : 'آخرین نوبت' }}</span>
        </div>
      </div>
      <div class="topbar-actions">
        <button
          class="sound-action music-action"
          type="button"
          :aria-pressed="!backgroundMusicEnabled"
          :aria-label="backgroundMusicEnabled ? 'قطع موسیقی پس‌زمینه' : 'روشن کردن موسیقی پس‌زمینه'"
          :title="backgroundMusicEnabled ? 'قطع موسیقی پس‌زمینه' : 'روشن کردن موسیقی پس‌زمینه'"
          @click="toggleBackgroundMusic"
        >
          <Icon :icon="backgroundMusicEnabled ? 'mdi:music-note' : 'mdi:music-note-off'" aria-hidden="true" />
          <span>موسیقی</span>
        </button>
        <button
          class="sound-action"
          type="button"
          :aria-pressed="!effectsSoundEnabled"
          :aria-label="effectsSoundEnabled ? 'قطع صدای جلوه‌های بازی' : 'روشن کردن صدای جلوه‌های بازی'"
          :title="effectsSoundEnabled ? 'قطع صدای جلوه‌ها' : 'روشن کردن صدای جلوه‌ها'"
          @click="toggleEffectsSound"
        >
          <Icon :icon="effectsSoundEnabled ? 'mdi:volume-high' : 'mdi:volume-off'" aria-hidden="true" />
          <span>جلوه‌ها</span>
        </button>
        <button
          v-if="mySeat"
          class="chat-action"
          type="button"
          aria-controls="room-chat-sidebar"
          :aria-expanded="chatOpen"
          :aria-label="unreadChatCount ? `گفت‌وگو، ${unreadChatCount} پیام خوانده‌نشده` : 'گفت‌وگوی اتاق'"
          :class="{ 'has-unread': unreadChatCount > 0 }"
          @click="toggleChat"
        >
          <Icon icon="mdi:message-text-outline" aria-hidden="true" />
          <span>گفت‌وگو</span>
          <b v-if="unreadChatCount" class="chat-unread-count" aria-hidden="true">{{ unreadChatCount > 99 ? '99+' : unreadChatCount }}</b>
        </button>
        <button class="history-action" type="button" :aria-expanded="historyOpen" @click="historyOpen = true">
          <span>تاریخچه</span><b>{{ historyEvents.length }}</b>
        </button>
        <button
          v-if="mySeat && !state.undo_request"
          class="undo-action"
          :disabled="!canUndo"
          :title="canUndo ? 'بازگشت یک مرحله' : 'حرکتی برای بازگشت وجود ندارد'"
          @click="proposeUndo"
        >
          ↺ <span>بازگشت</span>
        </button>
      </div>
    </header>

    <section class="play-workspace" :class="{ spectator: !mySeat }">
      <aside class="play-rail play-left">
        <section class="play-panel players-deck">
          <header><span><b>بازیکنان</b><small>برای دیدن هم‌پیمانان معتمد کلیک کنید</small></span></header>
          <div class="player-grid">
            <button
              v-for="seatPublic in playersInTurnOrder" :key="seatPublic.seat_index"
              class="compact-player"
              :class="{
                active: seatPublic.seat_index === activeSeatIndex,
                mine: mySeat?.seatIndex === seatPublic.seat_index,
                connected: mySeat && presenceReady && isSeatOnline(seatPublic.seat_index),
                disconnected: mySeat && presenceReady && !isSeatOnline(seatPublic.seat_index),
                reconnected: reconnectedSeatIndexes.includes(seatPublic.seat_index),
                'pearl-gained': pearlFeedbackFor(seatPublic.seat_index)?.delta > 0,
                'pearl-lost': pearlFeedbackFor(seatPublic.seat_index)?.delta < 0,
                'monster-token-gained': monsterTokenFeedbackFor(seatPublic.seat_index)?.delta > 0,
                'monster-token-lost': monsterTokenFeedbackFor(seatPublic.seat_index)?.delta < 0,
              }"
              @click="expandedSeat = seatPublic.seat_index"
            >
              <div class="player-stats">
                <div class="player-identity">
                  <span
                    class="player-logo"
                    :class="playerLogo(seatPublic.logo, seatPublic.seat_index).value"
                    :title="playerLogo(seatPublic.logo, seatPublic.seat_index).label"
                  >
                    <Icon :icon="playerLogo(seatPublic.logo, seatPublic.seat_index).icon" aria-hidden="true" />
                  </span>
                  <b>{{ seatLabel(seatPublic.seat_index) }}</b>
                  <span
                    v-if="mySeat"
                    class="player-presence"
                    :class="{
                      connected: presenceReady && isSeatOnline(seatPublic.seat_index),
                      disconnected: presenceReady && !isSeatOnline(seatPublic.seat_index),
                      reconnected: reconnectedSeatIndexes.includes(seatPublic.seat_index),
                    }"
                    role="status"
                    :aria-label="`${seatLabel(seatPublic.seat_index)}: ${presenceLabel(seatPublic.seat_index)}`"
                    :title="presenceLabel(seatPublic.seat_index)"
                  />
                </div>
                <span class="player-resources" :aria-label="`مروارید ${seatPublic.pearls}، کلید ${totalKeys(seatPublic)}، نشان هیولا ${seatPublic.monster_tokens_held ?? 0}`">
                  <span
                    class="player-pearl-stat"
                    :key="pearlFeedbackFor(seatPublic.seat_index)?.id ?? `pearl-${seatPublic.seat_index}`"
                  ><i class="pearl-dot" aria-hidden="true" />{{ seatPublic.pearls }}</span>
                  <span
                    class="player-key-stat"
                    :class="{
                      gained: keyFeedbackFor(seatPublic.seat_index)?.delta > 0,
                      lost: keyFeedbackFor(seatPublic.seat_index)?.delta < 0,
                    }"
                    :key="keyFeedbackFor(seatPublic.seat_index)?.id ?? `key-${seatPublic.seat_index}`"
                  ><Icon icon="mdi:key" aria-hidden="true" />{{ totalKeys(seatPublic) }}</span>
                  <span
                    class="player-token-stat"
                    :key="monsterTokenFeedbackFor(seatPublic.seat_index)?.id ?? `monster-token-${seatPublic.seat_index}`"
                  ><Icon class="player-token-icon" icon="mdi:hexagon-slice-6" aria-hidden="true" />{{ seatPublic.monster_tokens_held ?? 0 }}</span>
                </span>
              </div>
              <span
                v-if="pearlFeedbackFor(seatPublic.seat_index)"
                :key="pearlFeedbackFor(seatPublic.seat_index).id"
                class="pearl-change-burst"
                :class="pearlFeedbackFor(seatPublic.seat_index).delta > 0 ? 'gain' : 'loss'"
                role="status"
                :aria-label="pearlChangeLabel(pearlFeedbackFor(seatPublic.seat_index))"
              >
                <i class="pearl-burst-orb" aria-hidden="true" />
                <b>{{ signedResourceDelta(pearlFeedbackFor(seatPublic.seat_index)) }}</b>
              </span>
              <span
                v-if="monsterTokenFeedbackFor(seatPublic.seat_index)"
                :key="monsterTokenFeedbackFor(seatPublic.seat_index).id"
                class="monster-token-change-burst"
                :class="monsterTokenFeedbackFor(seatPublic.seat_index).delta > 0 ? 'gain' : 'loss'"
                role="status"
                :aria-label="monsterTokenChangeLabel(monsterTokenFeedbackFor(seatPublic.seat_index))"
              >
                <Icon icon="mdi:hexagon-slice-6" aria-hidden="true" />
                <b>{{ signedResourceDelta(monsterTokenFeedbackFor(seatPublic.seat_index)) }}</b>
              </span>
              <span
                v-if="keyFeedbackFor(seatPublic.seat_index)"
                :key="keyFeedbackFor(seatPublic.seat_index).id"
                class="key-change-burst"
                :class="keyFeedbackFor(seatPublic.seat_index).delta > 0 ? 'gain' : 'loss'"
                role="status"
                :aria-label="keyChangeLabel(keyFeedbackFor(seatPublic.seat_index))"
              >
                <Icon icon="mdi:key" aria-hidden="true" />
                <b>{{ signedResourceDelta(keyFeedbackFor(seatPublic.seat_index)) }}</b>
              </span>
              <span
                v-if="lordFeedbackFor(seatPublic.seat_index)"
                :key="lordFeedbackFor(seatPublic.seat_index).id"
                class="collection-change-burst lord-change-burst"
                :class="collectionChangeKind(lordFeedbackFor(seatPublic.seat_index))"
                role="status"
                :aria-label="collectionChangeLabel(lordFeedbackFor(seatPublic.seat_index), 'لرد')"
              >
                <Icon icon="mdi:crown" aria-hidden="true" />
                <b>{{ collectionChangeSymbol(lordFeedbackFor(seatPublic.seat_index)) }}</b>
              </span>
              <span
                v-if="locationFeedbackFor(seatPublic.seat_index)"
                :key="locationFeedbackFor(seatPublic.seat_index).id"
                class="collection-change-burst location-change-burst"
                :class="collectionChangeKind(locationFeedbackFor(seatPublic.seat_index))"
                role="status"
                :aria-label="collectionChangeLabel(locationFeedbackFor(seatPublic.seat_index), 'منطقه')"
              >
                <Icon icon="mdi:map-marker-radius" aria-hidden="true" />
                <b>{{ collectionChangeSymbol(locationFeedbackFor(seatPublic.seat_index)) }}</b>
              </span>
              <PlayerTableau
                :seatPublic="seatPublic" :lordDefs="lordDefs" :locationDefs="locationDefs"
                :lordChange="lordFeedbackFor(seatPublic.seat_index)"
                :locationChange="locationFeedbackFor(seatPublic.seat_index)"
                @zoom-lord="openLordZoom" @zoom-location="zoomLocationSlug = $event"
              />
            </button>
          </div>
        </section>

        <section class="play-panel locations-panel">
          <header><b>مناطق</b><small>{{ state.board.available_locations.length }} منطقه رو شده</small></header>
          <div class="location-strip">
            <button
              v-for="slug in state.board.available_locations" :key="slug"
              @click="zoomLocationSlug = slug"
            >
              <img
                v-if="locationDefs[slug]?.image_path"
                :src="locationDefs[slug].image_path"
                alt=""
                loading="lazy"
              >
              <span class="location-copy">
                <b>{{ locationDefs[slug]?.name_fa || slug }}</b>
                <small>مشاهده جزئیات</small>
              </span>
              <span class="location-arrow">←</span>
            </button>
            <p v-if="!state.board.available_locations.length" class="empty-state">منطقه‌ای فعال نیست</p>
          </div>
        </section>
      </aside>

      <section class="play-center">
        <section class="play-panel threat-panel">
          <header><b>هیولا</b></header>
          <ThreatGauge :position="state.board.threat_track_position" />
        </section>

        <section class="play-panel board-zone court-zone">
          <header class="zone-heading">
            <div><span class="zone-mark">♛</span><b>لردها</b></div>
            <p><b>{{ state.board.lord_deck_count }}</b> لرد باقی‌مانده</p>
          </header>
          <div class="court-grid">
            <button
              v-for="(slug, index) in courtSlots" :key="`court-${index}`"
              class="lord-board-slot" :class="{
                filled: slug,
                empty: !slug,
                'court-card-dealt': slug && cardRevealEvent?.kind === 'lord'
                  && cardRevealEvent.slug === slug,
              }"
              @click="openLordZoom(slug)"
            >
              <LordCard v-if="slug" v-bind="lordDefs[slug] || { name_fa: slug }" />
              <template v-else><span>{{ index + 1 }}</span><small>جایگاه خالی</small></template>
            </button>
          </div>
        </section>

        <section
          class="play-panel board-zone exploration-zone"
          :class="{
            'monster-encounter-active': monsterEvent?.kind === 'encounter',
            'monster-defeated-active': monsterEvent?.kind === 'defeated',
          }"
        >
          <header class="zone-heading compact">
            <div><span class="zone-mark">⌁</span><span><b>مسیر اکتشاف</b></span></div>
            <p>پشته <b>{{ state.board.exploration_deck_count }}</b><i /> دورریز <b>{{ state.board.exploration_discard_count }}</b></p>
          </header>
          <div class="explore-grid" :class="{ 'has-offer': state.pending?.type === 'ally_buy_offer' }">
            <div
              v-for="(entry, index) in trackSlots" :key="`track-${index}`"
              class="ally-track-item"
              :class="{ offered: isOfferedSlot(index) }"
            >
              <div
                class="ally-board-slot"
                :class="{
                  filled: entry,
                  empty: !entry,
                  final: index === trackSlots.length - 1,
                  'monster-card-shake': monsterEvent?.kind === 'encounter'
                    && monsterEvent.trackIndex === index
                    && entry?.card?.type === 'monster',
                  'ally-card-dealt': cardRevealEvent?.kind === 'ally'
                    && cardRevealEvent.trackIndex === index
                    && entry?.card?.type === 'ally',
                }"
                :title="index === trackSlots.length - 1 ? 'خانه آخر: 1 مروارید اضافه' : undefined"
              >
                <GameCard v-if="entry" :race="entry.card.race ?? null" :value="entry.card.value ?? null" :type="entry.card.type" />
                <span v-else class="slot-number">{{ index + 1 }}</span>
                <span v-if="index === trackSlots.length - 1" class="final-slot-bonus">
                  <i class="pearl-dot" /> +1
                </span>
              </div>
              <div v-if="isOfferedSlot(index)" class="offer-dock" dir="rtl">
                <div class="offer-price" title="قیمت خرید" :aria-label="`قیمت خرید: ${allyOfferPrice} مروارید`">
                  <i class="pearl-dot" aria-hidden="true" />
                  <b>{{ allyOfferPrice }}</b>
                  <small>مروارید</small>
                </div>
                <div v-if="isMyBuyDecision" class="offer-actions">
                  <button class="offer-buy" type="button" :disabled="buyBusy" @click="buyCard">
                    خرید
                  </button>
                  <button class="offer-pass" type="button" :disabled="buyBusy" @click="passCard">
                    رد
                  </button>
                </div>
                <div v-else class="offer-waiting">
                  <span>منتظر {{ seatLabel(state.pending.payload.current_seat) }}</span>
                </div>
              </div>
            </div>
          </div>
          <div class="exploration-council">
            <span class="council-label"><b>شورا</b></span>
            <div class="council-stack">
              <button
                v-for="race in RACES" :key="race"
                class="council-race" :class="[race, {
                  selected: selectedSupportRaces.includes(race),
                }]"
                :disabled="!availableCouncilRaces.includes(race) || !isMyTurn"
                @click="toggleSupportRace(race)"
              >
                <Icon :icon="raceIcon(race)" /><b>{{ state.board.council[race] }}</b>
              </button>
            </div>
          </div>
          <span
            v-if="monsterEvent"
            :key="monsterEvent.id"
            class="monster-action-flash"
            :class="monsterEvent.kind"
            role="status"
            :aria-label="monsterEvent.kind === 'encounter' ? 'هیولا ظاهر شد' : 'هیولا شکست خورد'"
          >
            <Icon :icon="monsterEvent.kind === 'encounter' ? 'game-icons:sea-dragon' : 'game-icons:crossed-swords'" aria-hidden="true" />
          </span>
        </section>
      </section>

    </section>

    <div v-if="mySeat && chatOpen" class="chat-drawer-backdrop" aria-hidden="true" @click="closeChat" />
    <aside
      v-if="mySeat"
      id="room-chat-sidebar"
      class="chat-drawer"
      :class="{ open: chatOpen }"
      :aria-hidden="!chatOpen"
      :inert="!chatOpen"
      aria-label="گفت‌وگوی اتاق"
    >
      <RoomChatPanel
        :room-code="roomCode"
        :my-seat="mySeat"
        :seat-names="seatNames"
        :echo-client="realtime"
        closable
        @close="closeChat"
        @error="showToast($event?.message || $event)"
        @message-received="handleChatMessage"
      />
    </aside>

    <section class="play-lower" :class="{ spectator: !mySeat }">
      <section v-if="mySeat" class="play-panel private-hand">
        <div class="hand-control-row">
          <section class="hand-actions action-panel">
            <header><b>اقدامات ممکن</b><small>{{ isMyTurn ? 'نوبت شما' : 'در انتظار نوبت' }}</small></header>
            <div class="hand-actions-body" :class="{ 'plot-actions': isMyTurn && state.turn.phase === 'plot_at_court' }">
              <ExplorePanel :state="state" :mySeat="mySeat" :roomCode="roomCode" :isMyTurn="isMyTurn" />
              <template v-if="isMyTurn && state.turn.phase === 'plot_at_court'">
                <button class="primary-board-action" :disabled="!canPlot" title="هزینه: 1 مروارید" @click="doPlot"><span>♛</span><div><b>رو کردن لرد جدید</b></div><em>←</em></button>
                <div class="support-actions">
                  <div class="support-grid">
                    <button
                      v-for="race in availableCouncilRaces" :key="race"
                      :class="[race, { selected: selectedSupportRaces.includes(race) }]"
                      @click="toggleSupportRace(race)"
                    ><Icon :icon="raceIcon(race)" /><b>{{ state.board.council[race] }}</b></button>
                  </div>
                  <button v-if="hasAlchemist && selectedSupportRaces.length" class="confirm-support" @click="confirmSupport">تأیید {{ selectedSupportRaces.length }}/2</button>
                </div>
                <ActivatedPowersPanel :state="state" :hand="hand" :mySeat="mySeat" :roomCode="roomCode" :lordDefs="lordDefs" />
              </template>
              <span v-if="!isMyTurn" class="waiting-copy">منتظر نوبت خود بمانید</span>
              <p v-if="actionError" class="action-error">{{ actionError }}</p>
            </div>
          </section>

          <section class="hand-resources" aria-label="منابع شما">
            <header><b>منابع شما</b></header>
            <div class="resource-panel">
              <span
                class="pearl-resource"
                :class="{
                  'pearl-gained': pearlFeedbackFor(mySeat.seatIndex)?.delta > 0,
                  'pearl-lost': pearlFeedbackFor(mySeat.seatIndex)?.delta < 0,
                }"
                data-tooltip="مروارید"
                :aria-label="`مروارید: ${myPearls}`"
                tabindex="0"
              >
                <span class="resource-icon"><i class="pearl-dot" /></span>
                <b :key="pearlFeedbackFor(mySeat.seatIndex)?.id ?? 'my-pearls'">{{ myPearls }}</b>
                <span
                  v-if="pearlFeedbackFor(mySeat.seatIndex)"
                  :key="pearlFeedbackFor(mySeat.seatIndex).id"
                  class="pearl-resource-delta"
                  :class="pearlFeedbackFor(mySeat.seatIndex).delta > 0 ? 'gain' : 'loss'"
                  aria-hidden="true"
                >{{ signedResourceDelta(pearlFeedbackFor(mySeat.seatIndex)) }}</span>
              </span>
              <span
                class="key-resource"
                :class="{
                  'key-gained': keyFeedbackFor(mySeat.seatIndex)?.delta > 0,
                  'key-lost': keyFeedbackFor(mySeat.seatIndex)?.delta < 0,
                }"
                data-tooltip="کلیدها"
                :aria-label="`کلیدها: ${myTotalKeys}`"
                tabindex="0"
              >
                <span class="resource-icon"><Icon icon="mdi:key" /></span>
                <b :key="keyFeedbackFor(mySeat.seatIndex)?.id ?? 'my-keys'">{{ myTotalKeys }}</b>
                <span
                  v-if="keyFeedbackFor(mySeat.seatIndex)"
                  :key="keyFeedbackFor(mySeat.seatIndex).id"
                  class="key-resource-delta"
                  :class="keyFeedbackFor(mySeat.seatIndex).delta > 0 ? 'gain' : 'loss'"
                  aria-hidden="true"
                >{{ signedResourceDelta(keyFeedbackFor(mySeat.seatIndex)) }}</span>
              </span>
              <span
                class="token-resource"
                :class="{
                  'monster-token-gained': monsterTokenFeedbackFor(mySeat.seatIndex)?.delta > 0,
                  'monster-token-lost': monsterTokenFeedbackFor(mySeat.seatIndex)?.delta < 0,
                }"
                data-tooltip="نشان هیولا"
                :aria-label="`نشان هیولا: ${myPublicSeat?.monster_tokens_held ?? 0}`"
                tabindex="0"
              >
                <span class="resource-icon"><Icon icon="mdi:hexagon-slice-6" /></span>
                <b :key="monsterTokenFeedbackFor(mySeat.seatIndex)?.id ?? 'my-monster-tokens'">{{ myPublicSeat?.monster_tokens_held ?? 0 }}</b>
                <span
                  v-if="monsterTokenFeedbackFor(mySeat.seatIndex)"
                  :key="monsterTokenFeedbackFor(mySeat.seatIndex).id"
                  class="monster-token-resource-delta"
                  :class="monsterTokenFeedbackFor(mySeat.seatIndex).delta > 0 ? 'gain' : 'loss'"
                  aria-hidden="true"
                >{{ signedResourceDelta(monsterTokenFeedbackFor(mySeat.seatIndex)) }}</span>
              </span>
              <span
                class="lord-resource"
                :class="lordFeedbackFor(mySeat.seatIndex)
                  ? `lord-${collectionChangeKind(lordFeedbackFor(mySeat.seatIndex))}`
                  : null"
                data-tooltip="لردها"
                :aria-label="`لردها: ${myPublicSeat?.recruited_lords.length ?? 0}`"
                tabindex="0"
              >
                <span class="resource-icon"><Icon icon="mdi:crown" /></span>
                <b :key="lordFeedbackFor(mySeat.seatIndex)?.id ?? 'my-lords'">{{ myPublicSeat?.recruited_lords.length ?? 0 }}</b>
                <span
                  v-if="lordFeedbackFor(mySeat.seatIndex)"
                  :key="lordFeedbackFor(mySeat.seatIndex).id"
                  class="lord-resource-delta"
                  :class="collectionChangeKind(lordFeedbackFor(mySeat.seatIndex))"
                  aria-hidden="true"
                >{{ collectionChangeSymbol(lordFeedbackFor(mySeat.seatIndex)) }}</span>
              </span>
            </div>
          </section>
        </div>

        <header class="hand-heading">
          <b>دست شما</b>
        </header>
        <div class="hand-spread">
          <button
            v-for="(card, index) in sortedHand" :key="card.id"
            class="hand-card" :class="{ 'group-start': isGroupStart(sortedHand, index) }"
            :style="{ '--hand-i': index, '--hand-n': sortedHand.length }"
          ><GameCard :race="card.race" :value="card.value" type="ally" /></button>
          <p v-if="!hand.length" class="empty-state">دست شما خالی است</p>
        </div>
      </section>
    </section>

    <ControlLocationPanel v-if="showControlLocation" :state="state" :lordDefs="lordDefs" :locationDefs="locationDefs" :mySeat="mySeat" :roomCode="roomCode" @zoom-location="zoomLocationSlug = $event" />
    <PendingInteractionOverlay v-if="state.pending && state.pending.type !== 'ally_buy_offer'" :pending="state.pending" :state="state" :mySeat="mySeat" :lordDefs="lordDefs" :locationDefs="locationDefs" :roomCode="roomCode" :hand="hand" :seatNames="seatNames" @zoom-lord="openLordZoom" @zoom-location="zoomLocationSlug = $event" />
    <RecruitLordPanel v-if="recruitTarget" :lordSlug="recruitTarget" :lordDef="lordDefs[recruitTarget]" :hand="hand" :myPearls="myPearls" :armedDiscount="armedSelfDiscount" :mySeat="mySeat" :roomCode="roomCode" :hasMasterOfMagic="myPublicSeat?.recruited_lords.some(lord => lord.lord_slug === 'master_of_magic' && lord.status === 'free')" :canChooseAnyRace="myPublicSeat?.recruited_lords.some(lord => lord.lord_slug === 'diplomat' && lord.status === 'free')" :trustedAlliesCount="myPublicSeat?.affiliated_allies.length ?? 0" @show-allies="expandedSeat = mySeat.seatIndex" @close="recruitTarget = null" />
    <UndoVoteOverlay v-if="state.undo_request" :undoRequest="state.undo_request" :mySeat="mySeat" :seatLabel="seatLabel" :roomCode="roomCode" />
    <LordZoomOverlay v-if="zoomLordSlug" :lordDef="lordDefs[zoomLordSlug] || { name_fa: zoomLordSlug }" :canRecruit="zoomCanRecruit" @close="zoomLordSlug = null" @recruit="confirmRecruitFromZoom" />
    <LocationZoomOverlay v-if="zoomLocationSlug" :locationDef="locationDefs[zoomLocationSlug] || { name_fa: zoomLocationSlug, description_fa: '' }" @close="zoomLocationSlug = null" />
    <SeatAlliesOverlay v-if="expandedSeatPublic" :seatPublic="expandedSeatPublic" :seatName="seatLabel(expandedSeat)" :state="state" :mySeat="mySeat" :roomCode="roomCode" @close="expandedSeat = null" />
    <ScoreboardOverlay
      v-if="gameStatus === 'finished' && state.final_scores"
      :finalScores="state.final_scores"
      :winnerSeat="state.winner_seat"
      :seatNames="seatNames"
      :room-code="roomCode"
      :my-seat="mySeat"
    />
    <GameHistoryPanel
      :open="historyOpen"
      :board-theme="boardTheme"
      :events="historyEvents"
      :seat-names="seatNames"
      :lord-defs="lordDefs"
      :location-defs="locationDefs"
      :loading="historyLoading"
      :error="historyError"
      @close="historyOpen = false"
      @retry="loadHistory"
    />
  </main>

  <div v-else-if="loadError" class="game-load-error" dir="rtl">
    <b>بارگذاری صفحه بازی ناموفق بود</b>
    <p>{{ loadError }}</p>
    <button type="button" @click="reloadPage">تلاش دوباره</button>
  </div>
  <div v-else class="game-loading">در حال بارگذاری...</div>
</template>

<style scoped src="../../css/play-board.css"></style>
<style src="../../css/board-themes.css"></style>
