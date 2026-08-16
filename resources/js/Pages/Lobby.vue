<!-- Drop-in replacement for resources/js/Pages/Lobby.vue -->
<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { Icon } from '@iconify/vue';
import crabIcon from '@iconify-icons/game-icons/crab';
import jellyfishIcon from '@iconify-icons/game-icons/jellyfish';
import octopusIcon from '@iconify-icons/game-icons/octopus';
import seahorseIcon from '@iconify-icons/game-icons/seahorse';
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';

const props = defineProps({ roomCode: String, status: String, seats: Array, seatIdentity: Object });
const page = usePage();

const liveSeats = ref(props.seats.map((seat) => ({ ...seat })));
const liveStatus = ref(props.status);
const displayName = ref('');
const selectedLogo = ref('octopus');
const mySeat = ref(findMySeat(props.roomCode, props.seatIdentity));
const joinError = ref('');
const copied = ref(false);
const showStartConfirmation = ref(false);
const starting = ref(false);
const startError = ref('');
let echo;
let statusPoll;
let enteringGame = false;

const logoOptions = [
  { value: 'octopus', label: 'هشت‌پا', icon: octopusIcon },
  { value: 'crab', label: 'خرچنگ', icon: crabIcon },
  { value: 'jellyfish', label: 'عروس دریایی', icon: jellyfishIcon },
  { value: 'seahorse', label: 'اسب دریایی', icon: seahorseIcon },
];
const claimedCount = computed(() => liveSeats.value.filter((seat) => seat.claimed).length);
const roomIsFull = computed(() => claimedCount.value >= liveSeats.value.length);
const canStart = computed(() => claimedCount.value >= 2 && Boolean(mySeat.value));
const startButtonLabel = computed(() => {
  if (!mySeat.value) return 'برای شروع، ابتدا به اتاق بپیوندید';
  if (claimedCount.value < 2) return 'در انتظار بازیکن دوم';
  return `شروع بازی با ${claimedCount.value} بازیکن`;
});
const startedStatuses = new Set(['active', 'final_round', 'finished']);

function gameHasStarted(status) {
  return startedStatuses.has(status);
}

function handleKeydown(event) {
  if (event.key === 'Escape') closeStartConfirmation();
}

function closeStartConfirmation() {
  if (!starting.value) showStartConfirmation.value = false;
}

function logoOption(value, seatIndex = 0) {
  return logoOptions.find((option) => option.value === value)
    ?? logoOptions[seatIndex % logoOptions.length];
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
  if (gameHasStarted(props.status)) {
    enterGame();
    return;
  }

  echo = makeEcho(null);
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
    if (event.last_event?.type === 'game_started') {
      enterGame();
    }
  });

  statusPoll = window.setInterval(checkGameStatus, 2500);
  window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
  echo?.disconnect();
  if (statusPoll) window.clearInterval(statusPoll);
  window.removeEventListener('keydown', handleKeydown);
});

function join() {
  if (!displayName.value.trim()) {
    joinError.value = 'نام خود را وارد کنید.';
    return;
  }

  joinError.value = '';
  router.post(`/rooms/${props.roomCode}/join`, {
    display_name: displayName.value,
    logo: selectedLogo.value,
  }, {
    onSuccess: () => {
      const token = page.props.flash?.rejoin_token;
      const seatIndex = page.props.flash?.claimed_seat_index;
      if (token && seatIndex !== null && seatIndex !== undefined) {
        localStorage.setItem(`abyss:${props.roomCode}:seat:${seatIndex}`, token);
        mySeat.value = { seatIndex, token };
        const seat = liveSeats.value.find((item) => item.seat_index === seatIndex);
        if (seat) {
          seat.claimed = true;
          seat.display_name = displayName.value;
          seat.logo = selectedLogo.value;
        }
      }
    },
    onError: (errors) => {
      joinError.value = errors.display_name || errors.logo || 'خطا در پیوستن.';
    },
  });
}

function requestStart() {
  if (!canStart.value) return;
  startError.value = '';
  showStartConfirmation.value = true;
}

function confirmStart() {
  if (!canStart.value || starting.value) return;

  router.post(`/rooms/${props.roomCode}/start`, {
    confirmed: true,
    seat_index: mySeat.value.seatIndex,
    rejoin_token: mySeat.value.token,
  }, {
    onStart: () => { starting.value = true; },
    onError: (errors) => {
      startError.value = errors.start || 'شروع بازی ناموفق بود. دوباره تلاش کنید.';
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
                { mine: mySeat?.seatIndex === seat.seat_index },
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
                {{ mySeat?.seatIndex === seat.seat_index ? 'جایگاه شما' : 'آماده' }}
              </span>
              <i class="status-light" />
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
                <input v-model="displayName" placeholder="نام" aria-label="نام شما" />
                <button type="submit">ورود به اتاق <span>←</span></button>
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

          <button v-if="liveStatus !== 'active'" class="start-game" type="button" :disabled="!canStart" @click="requestStart">
            {{ startButtonLabel }}
          </button>
          <p v-if="startError" class="start-error" role="alert">{{ startError }}</p>
        </section>
      </div>
    </section>

    <div v-if="showStartConfirmation" class="confirm-backdrop" @click.self="closeStartConfirmation">
      <section class="confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-description">
        <span class="confirm-icon" aria-hidden="true">!</span>
        <h2 id="confirm-title">از شروع بازی مطمئنید؟</h2>
        <p id="confirm-description">
          بازی با <b>{{ claimedCount }}</b> بازیکن آغاز می‌شود و پس از شروع، بازیکن جدیدی نمی‌تواند وارد شود.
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
.stage { min-height:100svh; position:relative; isolation:isolate; overflow-x:hidden; padding:24px clamp(18px,4vw,60px) 26px; color:var(--color-pearl); background:radial-gradient(circle at 50% -20%,rgba(76,222,205,.17),transparent 36%),radial-gradient(circle at 15% 65%,rgba(18,91,101,.11),transparent 30%),linear-gradient(180deg,rgba(7,28,39,.56),rgba(3,16,25,.71) 47%,rgba(1,6,9,.87)),url('/images/abyss-page-background.png') center / cover fixed no-repeat,#010609; }
.stage::before { content:""; position:fixed; inset:0; z-index:-3; pointer-events:none; opacity:.13; background-image:linear-gradient(30deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%),linear-gradient(150deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%); background-size:42px 72px; mask-image:linear-gradient(to bottom,black,transparent 76%); }
.rays { position:fixed; z-index:-2; top:-25%; left:12%; width:76%; height:70%; opacity:.16; background:conic-gradient(from 248deg at 50% 0%,transparent 0 8deg,rgba(96,225,209,.24) 9deg 12deg,transparent 13deg 27deg,rgba(96,225,209,.18) 28deg 31deg,transparent 32deg); filter:blur(12px); pointer-events:none; }
.currents { position:fixed; z-index:-2; inset:auto -20% -28%; height:65%; opacity:.14; background:repeating-radial-gradient(ellipse at 50% 100%,transparent 0 47px,rgba(77,229,208,.24) 49px,transparent 51px 94px); pointer-events:none; }
.bubbles { position:fixed; inset:0; z-index:-1; pointer-events:none; } .bubbles i { position:absolute; width:5px; height:5px; border:1px solid rgba(132,226,217,.32); border-radius:50%; animation:rise 9s ease-in infinite; } .bubbles i:nth-child(1){left:9%;bottom:18%;animation-delay:-4s}.bubbles i:nth-child(2){left:17%;bottom:4%;width:10px;height:10px;animation-delay:-7s}.bubbles i:nth-child(3){right:12%;bottom:20%;width:8px;height:8px;animation-delay:-2s}.bubbles i:nth-child(4){right:6%;bottom:5%;animation-delay:-6s}.bubbles i:nth-child(5){left:28%;bottom:0;animation-delay:-1s}.bubbles i:nth-child(6){right:25%;bottom:10%;width:12px;height:12px;animation-delay:-8s}
.lobby-nav { width:min(1160px,100%); margin:0 auto; display:flex; align-items:center; color:#789397; font-size:10px; } .back-link { display:flex; align-items:center; gap:7px; border:0; color:#829da0; background:none; cursor:pointer; } .back-link span { color:var(--color-teal); font:14px Arial; } .back-link:hover { color:var(--color-pearl); }
.lobby-wrap { width:min(1040px,100%); margin:12px auto 0; } .lobby-heading { text-align:center; margin-bottom:24px; } .lobby-heading h1 { margin:0;color:transparent;background:linear-gradient(180deg,#fff7df,#d9bd70 60%,#976b31);-webkit-background-clip:text;background-clip:text;font-family:Georgia,serif;font-size:clamp(36px,5vw,54px);line-height:1.05;filter:drop-shadow(0 6px 12px rgba(0,0,0,.55)); }
.lobby-layout { direction:rtl; } .crew-panel { border:1px solid rgba(76,164,159,.29);border-radius:15px;background:linear-gradient(135deg,rgba(255,255,255,.035),transparent 38%),rgba(6,22,30,.9);box-shadow:0 25px 65px rgba(0,0,0,.36),inset 0 1px rgba(255,255,255,.035);backdrop-filter:blur(18px);position:relative;padding:20px 24px 22px; } .crew-panel::before { content:"";position:absolute;top:-1px;left:30%;right:30%;height:1px;background:linear-gradient(90deg,transparent,var(--color-teal),transparent);opacity:.5; }
.room-strip { min-height:62px;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:9px 12px 9px 10px;border:1px solid rgba(54,112,119,.28);border-radius:9px;background:rgba(1,9,13,.52); } .tiny-label { display:block;color:#668187;font-size:8px;letter-spacing:.04em; } .code-line { display:flex;align-items:center;gap:12px;margin-top:3px;direction:ltr; } .code-line b { color:var(--color-teal);font:600 20px/1.1 var(--font-mono);letter-spacing:.18em;text-shadow:0 0 15px rgba(77,229,208,.25); } .code-line span{color:#355a61;letter-spacing:2px}.copy-button{height:34px;display:flex;align-items:center;gap:7px;padding:0 12px;border:1px solid rgba(77,229,208,.28);border-radius:6px;color:#8ab8b5;background:rgba(77,229,208,.04);font-size:9px;cursor:pointer}.copy-glyph{color:var(--color-teal);font-size:13px}
.crew-title-row{display:flex;align-items:flex-end;justify-content:space-between;margin:20px 2px 11px}.crew-title-row h2{margin:2px 0 0;font-size:15px;color:#e7efec}.seat-count{direction:ltr;color:#688489;font:12px var(--font-mono)}.seat-count b{color:var(--color-teal)}
.seat-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:9px;direction:rtl}.seat-card{min-width:0;height:148px;position:relative;display:flex;flex-direction:column;align-items:center;padding:11px 8px 9px;border:1px solid rgba(64,112,119,.28);border-radius:9px;background:linear-gradient(180deg,rgba(16,48,59,.62),rgba(3,15,21,.66));overflow:hidden}.seat-card::after{content:"";position:absolute;inset:auto 0 0;height:38%;opacity:.12;background:radial-gradient(circle at 50% 100%,var(--seat-color,var(--color-teal)),transparent 70%)}.seat-card.claimed{--seat-color:#536baa;border-color:color-mix(in srgb,var(--seat-color) 52%,#4d7d81)}.seat-card.crab{--seat-color:#b9564d}.seat-card.jellyfish{--seat-color:#9169c0}.seat-card.seahorse{--seat-color:#b49a51}.seat-card.mine{border-color:var(--color-amber);box-shadow:inset 0 0 16px rgba(217,168,78,.07)}
.seat-number{position:absolute;top:7px;right:8px;color:#3d5b62;font:8px var(--font-mono)}.porthole{width:65px;height:65px;position:relative;display:grid;place-items:center;margin-bottom:6px;border:2px solid color-mix(in srgb,var(--seat-color,#36545b) 55%,#5c7b80);border-radius:50%;color:#f3e4b7;background:radial-gradient(circle at 35% 27%,rgba(255,255,255,.09),rgba(8,25,32,.45) 34%,#020a0e 72%);box-shadow:inset 0 0 16px rgba(0,0,0,.75),0 0 13px color-mix(in srgb,var(--seat-color,#000) 18%,transparent)}.porthole-rim{position:absolute;inset:4px;border:1px dashed color-mix(in srgb,var(--seat-color,#5d7a80) 48%,transparent);border-radius:50%;opacity:.7}.seat-creature{width:37px;height:37px;filter:drop-shadow(0 0 7px color-mix(in srgb,var(--seat-color) 60%,transparent))}.waiting-mark{color:#3d5c63;font:300 23px Arial}.seat-card strong{max-width:100%;color:#e6eeeb;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.seat-status{margin-top:2px;color:#607d82;font-size:7px}.status-light{position:absolute;left:8px;top:8px;width:4px;height:4px;border-radius:50%;background:#365159}.claimed .status-light{background:var(--color-teal);box-shadow:0 0 7px var(--color-teal)}
.join-dock{min-height:87px;margin-top:13px;padding:12px;border-top:1px solid rgba(62,111,117,.22);border-radius:0 0 8px 8px;background:linear-gradient(180deg,rgba(0,0,0,.05),rgba(1,9,13,.28))}.join-dock form{display:grid;grid-template-columns:auto 1fr;gap:13px;align-items:center}.logo-picker{display:flex;gap:6px;direction:ltr}.logo-picker button{width:39px;height:39px;display:grid;place-items:center;border:1px solid rgba(62,112,119,.38);border-radius:50%;color:#668187;background:rgba(1,8,12,.68);cursor:pointer;transition:border-color .18s,color .18s,background .18s,transform .18s}.logo-picker button:hover{color:#a8d5d1;border-color:rgba(77,229,208,.55);transform:translateY(-1px)}.logo-picker button.selected{color:var(--color-amber-bright);border-color:var(--color-amber);background:rgba(217,168,78,.1);box-shadow:0 0 12px rgba(217,168,78,.12)}.logo-picker svg{width:22px;height:22px}.name-field{height:43px;display:flex;direction:rtl;border:1px solid rgba(62,112,119,.38);border-radius:7px;background:rgba(1,8,12,.68);overflow:hidden}.name-field:focus-within{border-color:var(--color-teal);box-shadow:0 0 0 3px rgba(77,229,208,.07)}.name-field.has-error{border-color:#b9564d}.name-field input{flex:1;min-width:0;padding:0 12px;border:0;outline:0;color:var(--color-pearl);background:transparent;font-size:11px}.name-field button{display:flex;align-items:center;gap:9px;padding:0 15px;border:0;color:#161108;background:linear-gradient(135deg,#f0cf79,#b97b2f);font-size:10px;font-weight:700;cursor:pointer}.inline-error{grid-column:2;margin:-8px 3px 0;color:#d8776f;font-size:8px}.joined-message{min-height:60px;display:flex;align-items:center;justify-content:center;gap:10px;color:#9eddd3}.joined-message>span{width:28px;height:28px;display:grid;place-items:center;border:1px solid rgba(77,229,208,.45);border-radius:50%;color:var(--color-teal)}.joined-message b,.joined-message small{display:block}.joined-message b{font-size:11px}.joined-message small{margin-top:2px;color:#617f83;font-size:8px}
.start-game{width:100%;min-height:43px;margin-top:14px;display:flex;align-items:center;justify-content:center;border:1px solid #e2bb61;border-radius:7px;color:#1c1508;background:linear-gradient(135deg,#f0cf79,#b77a2f);font-size:10px;font-weight:700;cursor:pointer}.start-game:disabled{border-color:#304b50;color:#587075;background:rgba(27,51,58,.45);cursor:not-allowed}.start-game:focus-visible,.confirm-actions button:focus-visible{outline:2px solid var(--color-teal);outline-offset:3px}.start-error{margin:9px 2px 0;color:#e2847c;font-size:9px;text-align:center}
.confirm-backdrop{position:fixed;inset:0;z-index:50;display:grid;place-items:center;padding:18px;background:rgba(0,5,8,.78);backdrop-filter:blur(7px)}.confirm-dialog{width:min(420px,100%);padding:25px 24px 22px;border:1px solid rgba(217,168,78,.5);border-radius:14px;background:radial-gradient(circle at 50% 0%,rgba(217,168,78,.1),transparent 42%),#071820;box-shadow:0 28px 80px rgba(0,0,0,.65);text-align:center}.confirm-icon{width:42px;height:42px;margin:0 auto 12px;display:grid;place-items:center;border:1px solid rgba(217,168,78,.55);border-radius:50%;color:var(--color-amber-bright);background:rgba(217,168,78,.08);font:700 18px Georgia,serif}.confirm-dialog h2{margin:0;color:#f2ead5;font-size:18px}.confirm-dialog p{margin:10px auto 20px;color:#8fa6a7;font-size:10px;line-height:1.9}.confirm-dialog p b{color:var(--color-teal)}.confirm-actions{display:grid;grid-template-columns:1fr 1.35fr;gap:9px}.confirm-actions button{min-height:43px;border-radius:7px;font-size:10px;font-weight:700;cursor:pointer}.confirm-actions button:disabled{opacity:.55;cursor:wait}.cancel-start{border:1px solid rgba(90,130,133,.36);color:#8ba2a3;background:rgba(255,255,255,.025)}.confirm-start{border:1px solid #e2bb61;color:#1c1508;background:linear-gradient(135deg,#f0cf79,#b77a2f)}
@keyframes rise{0%{transform:translateY(30px) scale(.7);opacity:0}15%{opacity:1}100%{transform:translateY(-70vh) scale(1.15);opacity:0}}
@media(max-width:820px){.seat-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:620px){.stage{padding:18px 13px 24px}.crew-panel{padding:16px 13px 17px}.seat-grid{grid-template-columns:repeat(2,1fr)}.seat-card{height:140px}.join-dock form{grid-template-columns:1fr}.logo-picker{justify-content:center}.inline-error{grid-column:1}.room-strip{align-items:flex-start}.code-line b{font-size:17px}.copy-button{flex:0 0 auto}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
</style>
