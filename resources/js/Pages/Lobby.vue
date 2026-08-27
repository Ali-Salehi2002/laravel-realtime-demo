<!-- Drop-in replacement for resources/js/Pages/Lobby.vue -->
<script setup>
import { router } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, computed, watch } from 'vue';
import { Icon } from '@iconify/vue';
import { makeEcho } from '../echo';
import { PLAYER_LOGOS, playerLogo } from '../playerLogos';
import { joinRoomPresence } from '../roomPresence';
import { findMySeat, normalizeSeatIdentity, seatIdentityFromPage } from '../seatIdentity';

const props = defineProps({
  roomCode: String,
  status: String,
  seats: Array,
  seatIdentity: Object,
  lords: { type: Array, default: () => [] },
  testingMode: { type: Boolean, default: false },
  testStartUrl: { type: String, default: null },
});
const liveSeats = ref(props.seats.map((seat) => ({ ...seat })));
const liveStatus = ref(props.status);
const displayName = ref('');
const selectedLogo = ref('octopus');
const mySeat = ref(findMySeat(props.roomCode, props.seatIdentity));
const joinError = ref('');
const joining = ref(false);
const copied = ref(false);
const showStartConfirmation = ref(false);
const showLordPicker = ref(false);
const starting = ref(false);
const startError = ref('');
const selectedLordSlugs = ref([]);
const draftLordSlugs = ref([]);
const lordSearch = ref('');
const lordGuildFilter = ref('all');
const onlineSeatIndexes = ref([]);
const reconnectedSeatIndexes = ref([]);
const presenceReady = ref(false);
let echo;
let presence;
let statusPoll;
let enteringGame = false;
let pageMounted = false;
const disconnectedPresenceSeats = new Set();
const reconnectTimers = new Map();

const logoOptions = PLAYER_LOGOS;
const claimedCount = computed(() => liveSeats.value.filter((seat) => seat.claimed).length);
const roomIsFull = computed(() => claimedCount.value >= liveSeats.value.length);
const canStart = computed(() => claimedCount.value >= 2 && Boolean(mySeat.value));
const GUILD_FILTERS = [
  { value: 'all', label: 'همه' },
  { value: 'ambassador', label: 'سفیران' },
  { value: 'politician', label: 'سیاستمداران' },
  { value: 'military', label: 'نظامیان' },
  { value: 'farmer', label: 'کشاورزان' },
  { value: 'mage', label: 'جادوگران' },
  { value: 'merchant', label: 'بازرگانان' },
];
const selectedLordCount = computed(() => selectedLordSlugs.value.length);
const draftLordCount = computed(() => draftLordSlugs.value.length);
const filteredLords = computed(() => {
  const query = lordSearch.value.trim().toLocaleLowerCase('fa');
  return props.lords.filter((lord) => {
    const matchesGuild = lordGuildFilter.value === 'all' || lord.guild === lordGuildFilter.value;
    const matchesQuery = !query
      || lord.name_fa?.toLocaleLowerCase('fa').includes(query)
      || lord.slug?.toLowerCase().includes(query);
    return matchesGuild && matchesQuery;
  });
});
const startButtonLabel = computed(() => {
  if (!mySeat.value) return 'برای شروع، ابتدا به اتاق بپیوندید';
  if (claimedCount.value < 2) return 'در انتظار بازیکن دوم';
  return `شروع بازی با ${claimedCount.value} بازیکن`;
});
const startedStatuses = new Set(['active', 'final_round', 'finished']);

function gameHasStarted(status) {
  return startedStatuses.has(status);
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

function seatPresenceLabel(seat) {
  if (!seat.claimed) return 'در انتظار';
  if (!mySeat.value || !presenceReady.value) {
    return mySeat.value?.seatIndex === seat.seat_index ? 'جایگاه شما' : 'آماده';
  }
  if (reconnectedSeatIndexes.value.includes(seat.seat_index)) return 'دوباره متصل شد';
  if (isSeatOnline(seat.seat_index)) {
    return mySeat.value.seatIndex === seat.seat_index ? 'جایگاه شما · متصل' : 'متصل';
  }
  return 'ارتباط قطع است';
}

function bindRealtime() {
  presence?.leave();
  echo?.disconnect();
  presence = null;
  presenceReady.value = false;
  onlineSeatIndexes.value = [];

  echo = makeEcho(
    mySeat.value?.token ?? null,
    props.roomCode,
    mySeat.value?.seatIndex ?? null,
  );
  const channel = echo.channel(`games.${props.roomCode}`);

  channel.listen('.seat.claimed', (event) => {
    const seat = liveSeats.value.find((item) => item.seat_index === event.seat_index);
    if (seat) {
      seat.claimed = true;
      seat.display_name = event.display_name;
      seat.logo = event.logo;
    }
  });

  channel.listen('.state.updated', (event) => {
    if (event.last_event?.type === 'game_started') enterGame();
  });

  if (!mySeat.value) return;
  presence = joinRoomPresence(echo, props.roomCode, {
    onHere: (seatIndexes) => {
      onlineSeatIndexes.value = seatIndexes;
      presenceReady.value = true;
    },
    onJoin: (seatIndex) => {
      const reconnected = disconnectedPresenceSeats.delete(seatIndex);
      addOnlineSeat(seatIndex);
      presenceReady.value = true;
      if (reconnected) markSeatReconnected(seatIndex);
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

function handleKeydown(event) {
  if (event.key !== 'Escape') return;
  if (showLordPicker.value) closeLordPicker();
  else closeStartConfirmation();
}

function closeStartConfirmation() {
  if (!starting.value) showStartConfirmation.value = false;
}

function openLordPicker() {
  draftLordSlugs.value = [...selectedLordSlugs.value];
  lordSearch.value = '';
  lordGuildFilter.value = 'all';
  showLordPicker.value = true;
}

function closeLordPicker() {
  showLordPicker.value = false;
}

function toggleDraftLord(slug) {
  const index = draftLordSlugs.value.indexOf(slug);
  if (index === -1) draftLordSlugs.value.push(slug);
  else draftLordSlugs.value.splice(index, 1);
}

function clearDraftLords() {
  draftLordSlugs.value = [];
}

function applyLordSelection() {
  selectedLordSlugs.value = [...draftLordSlugs.value];
  closeLordPicker();
}

function guildLabel(guild) {
  return GUILD_FILTERS.find((item) => item.value === guild)?.label ?? guild;
}

function logoOption(value, seatIndex = 0) {
  return playerLogo(value, seatIndex);
}

function enterGame() {
  if (enteringGame) return;
  enteringGame = true;
  liveStatus.value = 'active';
  router.visit(`/rooms/${props.roomCode}/play`, {
    replace: true,
    onError: () => { enteringGame = false; },
  });
}

async function checkGameStatus() {
  try {
    const response = await fetch(`/rooms/${props.roomCode}/state`, {
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) return;
    const data = await response.json();
    if (gameHasStarted(data.status)) enterGame();
  } catch {
    // The live channel remains the primary path; polling retries automatically.
  }
}

onMounted(() => {
  pageMounted = true;
  if (gameHasStarted(props.status)) {
    enterGame();
    return;
  }

  bindRealtime();

  statusPoll = window.setInterval(checkGameStatus, 2500);
  window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
  pageMounted = false;
  presence?.leave();
  echo?.disconnect();
  if (statusPoll) window.clearInterval(statusPoll);
  for (const timer of reconnectTimers.values()) window.clearTimeout(timer);
  reconnectTimers.clear();
  window.removeEventListener('keydown', handleKeydown);
});

function join() {
  if (joining.value) return;
  const submittedName = displayName.value.trim();
  const submittedLogo = selectedLogo.value;
  if (!submittedName) {
    joinError.value = 'نام خود را وارد کنید.';
    return;
  }

  joinError.value = '';
  router.post(`/rooms/${props.roomCode}/join`, {
    display_name: submittedName,
    logo: submittedLogo,
  }, {
    onStart: () => { joining.value = true; },
    onSuccess: (responsePage) => {
      if (!applyJoinedIdentity(seatIdentityFromPage(responsePage.props), submittedName, submittedLogo)) {
        router.reload({
          only: ['seatIdentity', 'seats'],
          onSuccess: (reloadedPage) => {
            applyJoinedIdentity(seatIdentityFromPage(reloadedPage.props), submittedName, submittedLogo);
          },
        });
      }
    },
    onError: (errors) => {
      joinError.value = errors.display_name || errors.logo || 'خطا در پیوستن.';
    },
    onFinish: () => { joining.value = false; },
  });
}

function applyJoinedIdentity(identity, name = displayName.value.trim(), logo = selectedLogo.value) {
  if (!identity) return false;

  localStorage.setItem(`abyss:${props.roomCode}:seat:${identity.seatIndex}`, identity.token);
  mySeat.value = identity;
  const seat = liveSeats.value.find((item) => item.seat_index === identity.seatIndex);
  if (seat) {
    seat.claimed = true;
    seat.display_name = seat.display_name || name;
    seat.logo = seat.logo || logo;
  }
  if (pageMounted) bindRealtime();
  return true;
}

watch(
  () => props.seatIdentity,
  (identity) => {
    applyJoinedIdentity(normalizeSeatIdentity(identity));
  },
  { deep: true },
);

function requestStart() {
  if (!canStart.value) return;
  startError.value = '';
  showStartConfirmation.value = true;
}

function confirmStart() {
  if (!canStart.value || starting.value) return;

  router.post(props.testingMode ? props.testStartUrl : `/rooms/${props.roomCode}/start`, {
    confirmed: true,
    seat_index: mySeat.value.seatIndex,
    rejoin_token: mySeat.value.token,
    ...(props.testingMode && selectedLordCount.value ? { test_lord_slugs: selectedLordSlugs.value } : {}),
  }, {
    onStart: () => { starting.value = true; },
    onError: (errors) => {
      startError.value = errors.start
        || errors.test_lord_slugs
        || Object.values(errors)[0]
        || 'شروع بازی ناموفق بود. دوباره تلاش کنید.';
      showStartConfirmation.value = false;
    },
    onFinish: () => { starting.value = false; },
  });
}

async function copyRoomCode() {
  await navigator.clipboard?.writeText(props.roomCode);
  copied.value = true;
  window.setTimeout(() => { copied.value = false; }, 1600);
}
</script>

<template>
  <main class="stage" dir="rtl">
    <div class="rays" aria-hidden="true" />
    <div class="currents" aria-hidden="true" />
    <div class="bubbles" aria-hidden="true"><i /><i /><i /><i /><i /><i /></div>

    <nav class="lobby-nav" aria-label="مسیر صفحه">
      <button class="back-link" type="button" @click="router.visit('/')"><span>→</span> بازگشت</button>
    </nav>

    <section class="lobby-wrap">
      <header class="lobby-heading">
        <h1>تالار انتظار</h1>
      </header>

      <div class="lobby-layout">
        <section class="crew-panel">
          <div class="room-strip">
            <div class="room-meta">
              <span class="tiny-label">نشان مخفی اتاق</span>
              <div class="code-line"><b>{{ roomCode }}</b><span>•••</span></div>
            </div>
            <button type="button" class="copy-button" aria-label="کپی کد اتاق" @click="copyRoomCode">
              <span class="copy-glyph">{{ copied ? '✓' : '▣' }}</span>
              {{ copied ? 'کپی شد' : 'کپی کد' }}
            </button>
          </div>

          <div class="crew-title-row">
            <h2>بازیکنان</h2>
            <span class="seat-count"><b>{{ claimedCount }}</b> / {{ liveSeats.length }}</span>
          </div>

          <div class="seat-grid">
            <article
              v-for="seat in liveSeats"
              :key="seat.seat_index"
              class="seat-card"
              :class="[
                seat.claimed ? ['claimed', logoOption(seat.logo, seat.seat_index).value] : 'vacant',
                {
                  mine: mySeat?.seatIndex === seat.seat_index,
                  connected: seat.claimed && presenceReady && isSeatOnline(seat.seat_index),
                  disconnected: seat.claimed && presenceReady && !isSeatOnline(seat.seat_index),
                  reconnected: reconnectedSeatIndexes.includes(seat.seat_index),
                },
              ]"
            >
              <span class="seat-number">0{{ seat.seat_index + 1 }}</span>
              <div class="porthole">
                <span class="porthole-rim" />
                <Icon v-if="seat.claimed" :icon="logoOption(seat.logo, seat.seat_index).icon" class="seat-creature" />
                <span v-else class="waiting-mark">+</span>
              </div>
              <strong>{{ seat.claimed ? seat.display_name : 'در انتظار' }}</strong>
              <span v-if="seat.claimed" class="seat-status">
                {{ seatPresenceLabel(seat) }}
              </span>
              <i
                class="status-light"
                :aria-label="seat.claimed ? seatPresenceLabel(seat) : undefined"
                :role="seat.claimed ? 'status' : undefined"
              />
            </article>
          </div>

          <div class="join-dock">
            <form v-if="!mySeat && !roomIsFull" @submit.prevent="join">
              <div class="logo-picker" role="radiogroup" aria-label="انتخاب نماد">
                <button
                  v-for="option in logoOptions"
                  :key="option.value"
                  type="button"
                  :class="{ selected: selectedLogo === option.value }"
                  :aria-label="option.label"
                  :aria-pressed="selectedLogo === option.value"
                  @click="selectedLogo = option.value"
                >
                  <Icon :icon="option.icon" />
                </button>
              </div>
              <div class="name-field" :class="{ 'has-error': joinError }">
                <input v-model="displayName" placeholder="نام" aria-label="نام شما" :disabled="joining" />
                <button type="submit" :disabled="joining">
                  {{ joining ? 'در حال ورود…' : 'ورود به اتاق' }} <span v-if="!joining">←</span>
                </button>
              </div>
              <p v-if="joinError" class="inline-error">{{ joinError }}</p>
            </form>
            <div v-else-if="mySeat" class="joined-message">
              <span>✓</span><div><b>شما به خدمه پیوستید</b><small>از ۲ بازیکن می‌توانید شروع کنید؛ ظرفیت اتاق ۵ نفر است.</small></div>
            </div>
            <div v-else class="joined-message room-full-message">
              <span>!</span><div><b>اتاق تکمیل است</b><small>هر پنج جایگاه گرفته شده است.</small></div>
            </div>
          </div>

          <button
            v-if="testingMode && liveStatus !== 'active'"
            class="test-lords-link"
            :class="{ configured: selectedLordCount > 0 }"
            type="button"
            @click="openLordPicker"
          >
            <Icon icon="mdi:flask-outline" aria-hidden="true" />
            <span>
              <b>ابزار تست: انتخاب لردهای بازی</b>
              <small>{{ selectedLordCount ? `بازی فقط با ${selectedLordCount} لرد منتخب شروع می‌شود` : 'یک دستهٔ دقیق برای آزمایش قدرت‌ها بسازید' }}</small>
            </span>
            <em>{{ selectedLordCount ? `${selectedLordCount} منتخب` : 'انتخاب ←' }}</em>
          </button>

          <button v-if="liveStatus !== 'active'" class="start-game" type="button" :disabled="!canStart" @click="requestStart">
            {{ startButtonLabel }}
          </button>
          <p v-if="startError" class="start-error" role="alert">{{ startError }}</p>
        </section>
      </div>
    </section>

    <div v-if="testingMode && showLordPicker" class="lord-picker-backdrop" @click.self="closeLordPicker">
      <section class="lord-picker-dialog" role="dialog" aria-modal="true" aria-labelledby="lord-picker-title">
        <header class="lord-picker-heading">
          <span class="lord-picker-icon"><Icon icon="mdi:flask-outline" /></span>
          <div>
            <h2 id="lord-picker-title">انتخاب لردهای بازی آزمایشی</h2>
            <p>لردهایی را که می‌خواهید در دربار و دسته باشند انتخاب کنید؛ ترتیب آن‌ها تصادفی خواهد بود.</p>
          </div>
          <button type="button" class="lord-picker-close" aria-label="بستن" @click="closeLordPicker">×</button>
        </header>

        <div class="lord-picker-toolbar">
          <label class="lord-search">
            <Icon icon="mdi:magnify" aria-hidden="true" />
            <input v-model="lordSearch" type="search" placeholder="جست‌وجوی نام لرد…" aria-label="جست‌وجوی لرد" />
          </label>
          <button type="button" class="clear-lords" :disabled="!draftLordCount" @click="clearDraftLords">
            بازگشت به دستهٔ عادی
          </button>
        </div>

        <div class="guild-filters" role="group" aria-label="فیلتر رستهٔ لردها">
          <button
            v-for="guild in GUILD_FILTERS"
            :key="guild.value"
            type="button"
            :class="{ selected: lordGuildFilter === guild.value }"
            :aria-pressed="lordGuildFilter === guild.value"
            @click="lordGuildFilter = guild.value"
          >{{ guild.label }}</button>
        </div>

        <div class="lord-picker-grid">
          <button
            v-for="lord in filteredLords"
            :key="lord.slug"
            type="button"
            class="lord-pick-card"
            :class="[lord.guild, { selected: draftLordSlugs.includes(lord.slug) }]"
            :aria-pressed="draftLordSlugs.includes(lord.slug)"
            @click="toggleDraftLord(lord.slug)"
          >
            <span class="lord-pick-art">
              <img v-if="lord.image_path" :src="lord.image_path" alt="" loading="lazy" />
              <Icon v-else icon="mdi:crown-outline" />
              <i class="lord-pick-check"><Icon icon="mdi:check" /></i>
              <b v-if="draftLordSlugs.includes(lord.slug)" class="lord-pick-order">{{ draftLordSlugs.indexOf(lord.slug) + 1 }}</b>
            </span>
            <strong>{{ lord.name_fa }}</strong>
            <small>{{ guildLabel(lord.guild) }}</small>
          </button>
          <p v-if="!filteredLords.length" class="no-lords-found">لردی با این جست‌وجو پیدا نشد.</p>
        </div>

        <footer class="lord-picker-footer">
          <p>
            <template v-if="draftLordCount === 0">دستهٔ عادی شامل همهٔ لردها استفاده می‌شود.</template>
            <template v-else><b>{{ draftLordCount }}</b> لرد انتخاب شده؛ فقط همین لردها وارد بازی می‌شوند.</template>
          </p>
          <div>
            <button type="button" class="cancel-lord-selection" @click="closeLordPicker">لغو</button>
            <button type="button" class="apply-lord-selection" @click="applyLordSelection">
              {{ draftLordCount ? 'ثبت دستهٔ آزمایشی' : 'استفاده از دستهٔ عادی' }}
            </button>
          </div>
        </footer>
      </section>
    </div>

    <div v-if="showStartConfirmation" class="confirm-backdrop" @click.self="closeStartConfirmation">
      <section class="confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-description">
        <span class="confirm-icon" aria-hidden="true">!</span>
        <h2 id="confirm-title">از شروع بازی مطمئنید؟</h2>
        <p id="confirm-description">
          بازی با <b>{{ claimedCount }}</b> بازیکن آغاز می‌شود و پس از شروع، بازیکن جدیدی نمی‌تواند وارد شود.
        </p>
        <p v-if="testingMode && selectedLordCount" class="test-start-note">
          حالت آزمایشی فعال است: دربار و دسته فقط از <b>{{ selectedLordCount }}</b> لرد انتخابی ساخته می‌شوند.
        </p>
        <div class="confirm-actions">
          <button type="button" class="cancel-start" :disabled="starting" @click="closeStartConfirmation">فعلاً نه</button>
          <button type="button" class="confirm-start" :disabled="starting" autofocus @click="confirmStart">
            {{ starting ? 'در حال شروع…' : 'بله، شروع شود' }}
          </button>
        </div>
      </section>
    </div>
  </main>
</template>

<style scoped>
.stage { min-height:100svh; position:relative; isolation:isolate; overflow-x:hidden; padding:24px clamp(18px,4vw,60px) 26px; color:var(--color-pearl); background:radial-gradient(circle at 50% -20%,rgba(76,222,205,.17),transparent 36%),radial-gradient(circle at 15% 65%,rgba(18,91,101,.11),transparent 30%),linear-gradient(180deg,rgba(7,28,39,.56),rgba(3,16,25,.71) 47%,rgba(1,6,9,.87)),url('/images/abyss-page-background.webp') center / cover fixed no-repeat,#010609; }
.stage::before { content:""; position:fixed; inset:0; z-index:-3; pointer-events:none; opacity:.13; background-image:linear-gradient(30deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%),linear-gradient(150deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%); background-size:42px 72px; mask-image:linear-gradient(to bottom,black,transparent 76%); }
.rays { position:fixed; z-index:-2; top:-25%; left:12%; width:76%; height:70%; opacity:.16; background:conic-gradient(from 248deg at 50% 0%,transparent 0 8deg,rgba(96,225,209,.24) 9deg 12deg,transparent 13deg 27deg,rgba(96,225,209,.18) 28deg 31deg,transparent 32deg); filter:blur(12px); pointer-events:none; }
.currents { position:fixed; z-index:-2; inset:auto -20% -28%; height:65%; opacity:.14; background:repeating-radial-gradient(ellipse at 50% 100%,transparent 0 47px,rgba(77,229,208,.24) 49px,transparent 51px 94px); pointer-events:none; }
.bubbles { position:fixed; inset:0; z-index:-1; pointer-events:none; } .bubbles i { position:absolute; width:5px; height:5px; border:1px solid rgba(132,226,217,.32); border-radius:50%; animation:rise 9s ease-in infinite; } .bubbles i:nth-child(1){left:9%;bottom:18%;animation-delay:-4s}.bubbles i:nth-child(2){left:17%;bottom:4%;width:10px;height:10px;animation-delay:-7s}.bubbles i:nth-child(3){right:12%;bottom:20%;width:8px;height:8px;animation-delay:-2s}.bubbles i:nth-child(4){right:6%;bottom:5%;animation-delay:-6s}.bubbles i:nth-child(5){left:28%;bottom:0;animation-delay:-1s}.bubbles i:nth-child(6){right:25%;bottom:10%;width:12px;height:12px;animation-delay:-8s}
.lobby-nav { width:min(1160px,100%); margin:0 auto; display:flex; align-items:center; color:#789397; font-size:10px; } .back-link { display:flex; align-items:center; gap:7px; border:0; color:#829da0; background:none; cursor:pointer; } .back-link span { color:var(--color-teal); font:14px Arial; } .back-link:hover { color:var(--color-pearl); }
.lobby-wrap { width:min(1040px,100%); margin:12px auto 0; } .lobby-heading { text-align:center; margin-bottom:24px; } .lobby-heading h1 { margin:0;color:transparent;background:linear-gradient(180deg,#fff7df,#d9bd70 60%,#976b31);-webkit-background-clip:text;background-clip:text;font-family:Georgia,serif;font-size:clamp(36px,5vw,54px);line-height:1.05;filter:drop-shadow(0 6px 12px rgba(0,0,0,.55)); }
.lobby-layout { direction:rtl; } .crew-panel { border:1px solid rgba(76,164,159,.29);border-radius:15px;background:linear-gradient(135deg,rgba(255,255,255,.035),transparent 38%),rgba(6,22,30,.9);box-shadow:0 25px 65px rgba(0,0,0,.36),inset 0 1px rgba(255,255,255,.035);backdrop-filter:blur(18px);position:relative;padding:20px 24px 22px; } .crew-panel::before { content:"";position:absolute;top:-1px;left:30%;right:30%;height:1px;background:linear-gradient(90deg,transparent,var(--color-teal),transparent);opacity:.5; }
.room-strip { min-height:62px;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:9px 12px 9px 10px;border:1px solid rgba(54,112,119,.28);border-radius:9px;background:rgba(1,9,13,.52); } .tiny-label { display:block;color:#668187;font-size:8px;letter-spacing:.04em; } .code-line { display:flex;align-items:center;gap:12px;margin-top:3px;direction:ltr; } .code-line b { color:var(--color-teal);font:600 20px/1.1 var(--font-mono);letter-spacing:.18em;text-shadow:0 0 15px rgba(77,229,208,.25); } .code-line span{color:#355a61;letter-spacing:2px}.copy-button{height:34px;display:flex;align-items:center;gap:7px;padding:0 12px;border:1px solid rgba(77,229,208,.28);border-radius:6px;color:#8ab8b5;background:rgba(77,229,208,.04);font-size:9px;cursor:pointer}.copy-glyph{color:var(--color-teal);font-size:13px}
.crew-title-row{display:flex;align-items:flex-end;justify-content:space-between;margin:20px 2px 11px}.crew-title-row h2{margin:2px 0 0;font-size:15px;color:#e7efec}.seat-count{direction:ltr;color:#688489;font:12px var(--font-mono)}.seat-count b{color:var(--color-teal)}
.seat-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:9px;direction:rtl}.seat-card{min-width:0;height:148px;position:relative;display:flex;flex-direction:column;align-items:center;padding:11px 8px 9px;border:1px solid rgba(64,112,119,.28);border-radius:9px;background:linear-gradient(180deg,rgba(16,48,59,.62),rgba(3,15,21,.66));overflow:hidden}.seat-card::after{content:"";position:absolute;inset:auto 0 0;height:38%;opacity:.12;background:radial-gradient(circle at 50% 100%,var(--seat-color,var(--color-teal)),transparent 70%)}.seat-card.claimed{--seat-color:#536baa;border-color:color-mix(in srgb,var(--seat-color) 52%,#4d7d81)}.seat-card.crab{--seat-color:#b9564d}.seat-card.jellyfish{--seat-color:#9169c0}.seat-card.seahorse{--seat-color:#b49a51}.seat-card.nautilus{--seat-color:#4c9b91}.seat-card.mine{border-color:var(--color-amber);box-shadow:inset 0 0 16px rgba(217,168,78,.07)}
.seat-number{position:absolute;top:7px;right:8px;color:#3d5b62;font:8px var(--font-mono)}.porthole{width:65px;height:65px;position:relative;display:grid;place-items:center;margin-bottom:6px;border:2px solid color-mix(in srgb,var(--seat-color,#36545b) 55%,#5c7b80);border-radius:50%;color:#f3e4b7;background:radial-gradient(circle at 35% 27%,rgba(255,255,255,.09),rgba(8,25,32,.45) 34%,#020a0e 72%);box-shadow:inset 0 0 16px rgba(0,0,0,.75),0 0 13px color-mix(in srgb,var(--seat-color,#000) 18%,transparent)}.porthole-rim{position:absolute;inset:4px;border:1px dashed color-mix(in srgb,var(--seat-color,#5d7a80) 48%,transparent);border-radius:50%;opacity:.7}.seat-creature{width:37px;height:37px;filter:drop-shadow(0 0 7px color-mix(in srgb,var(--seat-color) 60%,transparent))}.waiting-mark{color:#3d5c63;font:300 23px Arial}.seat-card strong{max-width:100%;color:#e6eeeb;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.seat-status{margin-top:2px;color:#607d82;font-size:7px}.status-light{position:absolute;left:8px;top:8px;width:6px;height:6px;border-radius:50%;background:#365159}.seat-card.connected .status-light{background:var(--color-teal);box-shadow:0 0 7px var(--color-teal)}.seat-card.disconnected{border-style:dashed;filter:saturate(.62)}.seat-card.disconnected .status-light{background:#c26a62;box-shadow:0 0 7px rgba(194,106,98,.55)}.seat-card.disconnected .seat-status{color:#bd746d}.seat-card.reconnected{animation:seat-reconnected 1s ease-out}.seat-card.reconnected .seat-status{color:#8fe6d9}
.join-dock{min-height:87px;margin-top:13px;padding:12px;border-top:1px solid rgba(62,111,117,.22);border-radius:0 0 8px 8px;background:linear-gradient(180deg,rgba(0,0,0,.05),rgba(1,9,13,.28))}.join-dock form{display:grid;grid-template-columns:auto 1fr;gap:13px;align-items:center}.logo-picker{display:flex;gap:6px;direction:ltr}.logo-picker button{width:39px;height:39px;display:grid;place-items:center;border:1px solid rgba(62,112,119,.38);border-radius:50%;color:#668187;background:rgba(1,8,12,.68);cursor:pointer;transition:border-color .18s,color .18s,background .18s,transform .18s}.logo-picker button:hover{color:#a8d5d1;border-color:rgba(77,229,208,.55);transform:translateY(-1px)}.logo-picker button.selected{color:var(--color-amber-bright);border-color:var(--color-amber);background:rgba(217,168,78,.1);box-shadow:0 0 12px rgba(217,168,78,.12)}.logo-picker svg{width:22px;height:22px}.name-field{height:43px;display:flex;direction:rtl;border:1px solid rgba(62,112,119,.38);border-radius:7px;background:rgba(1,8,12,.68);overflow:hidden}.name-field:focus-within{border-color:var(--color-teal);box-shadow:0 0 0 3px rgba(77,229,208,.07)}.name-field.has-error{border-color:#b9564d}.name-field input{flex:1;min-width:0;padding:0 12px;border:0;outline:0;color:var(--color-pearl);background:transparent;font-size:11px}.name-field button{display:flex;align-items:center;gap:9px;padding:0 15px;border:0;color:#161108;background:linear-gradient(135deg,#f0cf79,#b97b2f);font-size:10px;font-weight:700;cursor:pointer}.inline-error{grid-column:2;margin:-8px 3px 0;color:#d8776f;font-size:8px}.joined-message{min-height:60px;display:flex;align-items:center;justify-content:center;gap:10px;color:#9eddd3}.joined-message>span{width:28px;height:28px;display:grid;place-items:center;border:1px solid rgba(77,229,208,.45);border-radius:50%;color:var(--color-teal)}.joined-message b,.joined-message small{display:block}.joined-message b{font-size:11px}.joined-message small{margin-top:2px;color:#617f83;font-size:8px}
.test-lords-link{width:100%;min-height:52px;margin-top:12px;display:grid;grid-template-columns:27px minmax(0,1fr) auto;align-items:center;gap:10px;padding:8px 12px;border:1px dashed rgba(91,139,143,.38);border-radius:8px;color:#789497;background:rgba(2,12,17,.34);font-family:var(--font-fa);text-align:right;cursor:pointer;transition:.18s ease}.test-lords-link>svg{width:21px;height:21px;color:#68898d}.test-lords-link span b,.test-lords-link span small{display:block}.test-lords-link span b{color:#b8c9c7;font-size:10px}.test-lords-link span small{margin-top:3px;color:#617d81;font-size:8px}.test-lords-link em{color:#739194;font-size:9px;font-style:normal;white-space:nowrap}.test-lords-link:hover,.test-lords-link.configured{border-style:solid;border-color:rgba(77,229,208,.46);background:rgba(77,229,208,.045)}.test-lords-link:hover>svg,.test-lords-link.configured>svg,.test-lords-link.configured em{color:var(--color-teal)}.test-lords-link.configured span b{color:#cce2df}
@keyframes seat-reconnected{0%{box-shadow:0 0 0 rgba(77,229,208,0)}35%{box-shadow:0 0 24px rgba(77,229,208,.38),inset 0 0 18px rgba(77,229,208,.12)}100%{box-shadow:0 0 0 rgba(77,229,208,0)}}
.lord-picker-backdrop{position:fixed;inset:0;z-index:60;display:grid;place-items:center;padding:clamp(10px,2vw,24px);background:rgba(0,5,8,.84);backdrop-filter:blur(9px)}.lord-picker-dialog{width:min(1080px,100%);max-height:94dvh;display:grid;grid-template-rows:auto auto auto minmax(0,1fr) auto;overflow:hidden;border:1px solid rgba(77,229,208,.38);border-radius:15px;background:radial-gradient(circle at 50% 0%,rgba(77,229,208,.075),transparent 36%),#06161e;box-shadow:0 30px 90px rgba(0,0,0,.72)}
.lord-picker-heading{min-height:74px;display:grid;grid-template-columns:42px minmax(0,1fr) 32px;align-items:center;gap:12px;padding:14px 18px;border-bottom:1px solid rgba(70,125,130,.22)}.lord-picker-icon{width:40px;height:40px;display:grid;place-items:center;border:1px solid rgba(77,229,208,.38);border-radius:10px;color:var(--color-teal);background:rgba(77,229,208,.055)}.lord-picker-icon svg{width:23px;height:23px}.lord-picker-heading h2{margin:0;color:#e9f2ef;font-size:17px}.lord-picker-heading p{margin:4px 0 0;color:#718d90;font-size:9px}.lord-picker-close{width:31px;height:31px;display:grid;place-items:center;padding:0;border:1px solid rgba(83,125,129,.3);border-radius:7px;color:#82999a;background:rgba(255,255,255,.02);font:20px/1 Arial;cursor:pointer}
.lord-picker-toolbar{display:grid;grid-template-columns:minmax(220px,1fr) auto;gap:10px;padding:12px 18px 8px}.lord-search{height:39px;display:flex;align-items:center;gap:8px;padding:0 11px;border:1px solid rgba(67,119,124,.36);border-radius:7px;background:rgba(1,9,13,.62)}.lord-search:focus-within{border-color:var(--color-teal);box-shadow:0 0 0 2px rgba(77,229,208,.07)}.lord-search svg{width:17px;height:17px;color:#628185}.lord-search input{width:100%;border:0;outline:0;color:#dce8e5;background:transparent;font:10px var(--font-fa)}.lord-search input::placeholder{color:#526e72}.clear-lords{padding:0 13px;border:1px solid rgba(87,129,132,.32);border-radius:7px;color:#83999a;background:rgba(255,255,255,.025);font:9px var(--font-fa);cursor:pointer}.clear-lords:disabled{opacity:.35;cursor:not-allowed}
.guild-filters{display:flex;flex-wrap:wrap;gap:5px;padding:0 18px 10px}.guild-filters button{min-height:27px;padding:4px 10px;border:1px solid rgba(70,118,123,.28);border-radius:999px;color:#6f898c;background:rgba(2,12,17,.38);font:8px var(--font-fa);cursor:pointer}.guild-filters button.selected{border-color:rgba(77,229,208,.55);color:var(--color-teal);background:rgba(77,229,208,.07)}
.lord-picker-grid{min-height:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(108px,1fr));align-content:start;gap:8px;overflow-y:auto;padding:3px 18px 16px;scrollbar-width:thin;scrollbar-color:rgba(77,229,208,.28) transparent}.lord-pick-card{--guild-color:#8b9ba1;min-height:157px;position:relative;display:grid;grid-template-rows:118px auto auto;gap:3px;overflow:hidden;padding:4px 4px 7px;border:1px solid color-mix(in srgb,var(--guild-color) 35%,#36545b);border-radius:9px;color:#91a5a6;background:linear-gradient(180deg,color-mix(in srgb,var(--guild-color) 6%,#07171d),#020b0f);font-family:var(--font-fa);cursor:pointer;transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease,filter .16s ease}.lord-pick-card.ambassador{--guild-color:#d2a957}.lord-pick-card.politician{--guild-color:#7187ca}.lord-pick-card.military{--guild-color:#c6665c}.lord-pick-card.farmer{--guild-color:#75a864}.lord-pick-card.mage{--guild-color:#9b75c3}.lord-pick-card.merchant{--guild-color:#58a99e}.lord-pick-card:hover{transform:translateY(-2px);filter:brightness(1.07)}.lord-pick-card.selected{border-color:color-mix(in srgb,var(--guild-color) 82%,#fff);box-shadow:0 0 0 1px color-mix(in srgb,var(--guild-color) 22%,transparent),0 7px 18px rgba(0,0,0,.3),0 0 16px color-mix(in srgb,var(--guild-color) 20%,transparent)}.lord-pick-art{position:relative;display:grid;place-items:center;overflow:hidden;border-radius:6px;background:#07151b}.lord-pick-art>img{width:100%;height:100%;display:block;object-fit:cover;object-position:center 18%;filter:saturate(.72) brightness(.72);transition:.16s ease}.lord-pick-card:hover img,.lord-pick-card.selected img{filter:saturate(1) brightness(.95);transform:scale(1.025)}.lord-pick-art>svg{width:34px;height:34px;color:#567377}.lord-pick-check{position:absolute;top:5px;right:5px;width:20px;height:20px;display:grid;place-items:center;border:1px solid rgba(119,151,153,.4);border-radius:50%;color:transparent;background:rgba(1,8,12,.72)}.lord-pick-check svg{width:13px;height:13px}.selected .lord-pick-check{border-color:color-mix(in srgb,var(--guild-color) 80%,#fff);color:#07100d;background:color-mix(in srgb,var(--guild-color) 78%,#fff 12%)}.lord-pick-order{position:absolute;top:5px;left:5px;min-width:20px;height:20px;display:grid;place-items:center;padding:0 4px;border:1px solid color-mix(in srgb,var(--guild-color) 72%,#fff);border-radius:999px;color:#fff3d3;background:rgba(1,8,12,.82);font:700 8px var(--font-mono)}.lord-pick-card>strong{overflow:hidden;color:#d7e2df;font-size:9px;text-overflow:ellipsis;white-space:nowrap}.lord-pick-card>small{color:color-mix(in srgb,var(--guild-color) 62%,#aebcba);font-size:7px}.no-lords-found{grid-column:1/-1;margin:42px auto;color:#71888b;font-size:10px}
.lord-picker-footer{min-height:69px;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:11px 18px;border-top:1px solid rgba(70,125,130,.22);background:rgba(1,9,13,.44)}.lord-picker-footer>p{margin:0;color:#829a9b;font-size:9px;line-height:1.7}.lord-picker-footer>p b{color:var(--color-teal);font:700 11px var(--font-mono)}.lord-picker-footer>p.invalid{color:#dc7f77}.lord-picker-footer>p.invalid b{color:#ef9b92}.lord-picker-footer>div{display:flex;gap:8px;flex:0 0 auto}.lord-picker-footer button{min-height:39px;padding:7px 14px;border-radius:7px;font:700 9px var(--font-fa);cursor:pointer}.cancel-lord-selection{border:1px solid rgba(89,130,133,.34);color:#899fa0;background:rgba(255,255,255,.025)}.apply-lord-selection{border:1px solid rgba(77,229,208,.62);color:#06110f;background:linear-gradient(135deg,#72d8cc,#3f9f98)}.apply-lord-selection:disabled{opacity:.36;cursor:not-allowed}.test-lords-link:focus-visible,.lord-picker-dialog button:focus-visible,.lord-search input:focus-visible{outline:2px solid var(--color-teal);outline-offset:2px}
.start-game{width:100%;min-height:43px;margin-top:14px;display:flex;align-items:center;justify-content:center;border:1px solid #e2bb61;border-radius:7px;color:#1c1508;background:linear-gradient(135deg,#f0cf79,#b77a2f);font-size:10px;font-weight:700;cursor:pointer}.start-game:disabled{border-color:#304b50;color:#587075;background:rgba(27,51,58,.45);cursor:not-allowed}.start-game:focus-visible,.confirm-actions button:focus-visible{outline:2px solid var(--color-teal);outline-offset:3px}.start-error{margin:9px 2px 0;color:#e2847c;font-size:9px;text-align:center}
.confirm-backdrop{position:fixed;inset:0;z-index:50;display:grid;place-items:center;padding:18px;background:rgba(0,5,8,.78);backdrop-filter:blur(7px)}.confirm-dialog{width:min(420px,100%);padding:25px 24px 22px;border:1px solid rgba(217,168,78,.5);border-radius:14px;background:radial-gradient(circle at 50% 0%,rgba(217,168,78,.1),transparent 42%),#071820;box-shadow:0 28px 80px rgba(0,0,0,.65);text-align:center}.confirm-icon{width:42px;height:42px;margin:0 auto 12px;display:grid;place-items:center;border:1px solid rgba(217,168,78,.55);border-radius:50%;color:var(--color-amber-bright);background:rgba(217,168,78,.08);font:700 18px Georgia,serif}.confirm-dialog h2{margin:0;color:#f2ead5;font-size:18px}.confirm-dialog p{margin:10px auto 20px;color:#8fa6a7;font-size:10px;line-height:1.9}.confirm-dialog p b{color:var(--color-teal)}.confirm-actions{display:grid;grid-template-columns:1fr 1.35fr;gap:9px}.confirm-actions button{min-height:43px;border-radius:7px;font-size:10px;font-weight:700;cursor:pointer}.confirm-actions button:disabled{opacity:.55;cursor:wait}.cancel-start{border:1px solid rgba(90,130,133,.36);color:#8ba2a3;background:rgba(255,255,255,.025)}.confirm-start{border:1px solid #e2bb61;color:#1c1508;background:linear-gradient(135deg,#f0cf79,#b77a2f)}
.confirm-dialog .test-start-note{margin:-10px auto 18px;padding:8px 10px;border:1px solid rgba(77,229,208,.24);border-radius:7px;color:#8fb9b5;background:rgba(77,229,208,.045)}
@keyframes rise{0%{transform:translateY(30px) scale(.7);opacity:0}15%{opacity:1}100%{transform:translateY(-70vh) scale(1.15);opacity:0}}
@media(max-width:820px){.seat-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:620px){.stage{padding:18px 13px 24px}.crew-panel{padding:16px 13px 17px}.seat-grid{grid-template-columns:repeat(2,1fr)}.seat-card{height:140px}.join-dock form{grid-template-columns:1fr}.logo-picker{justify-content:center}.inline-error{grid-column:1}.room-strip{align-items:flex-start}.code-line b{font-size:17px}.copy-button{flex:0 0 auto}.test-lords-link{grid-template-columns:24px minmax(0,1fr)}.test-lords-link em{grid-column:2}.lord-picker-backdrop{padding:6px}.lord-picker-dialog{max-height:97dvh;border-radius:11px}.lord-picker-heading{grid-template-columns:35px minmax(0,1fr) 30px;padding:10px}.lord-picker-icon{width:34px;height:34px}.lord-picker-heading h2{font-size:14px}.lord-picker-heading p{display:none}.lord-picker-toolbar{grid-template-columns:1fr;padding:9px 10px 7px}.clear-lords{min-height:34px}.guild-filters{padding:0 10px 8px}.lord-picker-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:5px;padding:2px 10px 10px}.lord-pick-card{min-height:137px;grid-template-rows:100px auto auto}.lord-picker-footer{align-items:stretch;flex-direction:column;gap:7px;padding:9px 10px}.lord-picker-footer>div{display:grid;grid-template-columns:1fr 1.35fr}.lord-picker-footer button{padding-inline:8px}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
</style>
