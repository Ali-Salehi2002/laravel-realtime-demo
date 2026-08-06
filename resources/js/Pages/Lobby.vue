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

const props = defineProps({ roomCode: String, status: String, playerCount: Number, seats: Array });
const page = usePage();

const liveSeats = ref(props.seats.map((seat) => ({ ...seat })));
const liveStatus = ref(props.status);
const displayName = ref('');
const mySeat = ref(findMySeat(props.roomCode));
const joinError = ref('');
const copied = ref(false);
let echo;
let statusPoll;
let enteringGame = false;

const seatIcons = [octopusIcon, crabIcon, jellyfishIcon, seahorseIcon];
const seatRaces = ['octopus', 'crab', 'jellyfish', 'seahorse'];
const allClaimed = computed(() => liveSeats.value.every((seat) => seat.claimed));
const claimedCount = computed(() => liveSeats.value.filter((seat) => seat.claimed).length);
const startedStatuses = new Set(['active', 'final_round', 'finished']);

function gameHasStarted(status) {
  return startedStatuses.has(status);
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
    }
  });

  channel.listen('.state.updated', (event) => {
    if (event.last_event?.type === 'game_started') {
      enterGame();
    }
  });

  statusPoll = window.setInterval(checkGameStatus, 2500);
});

onUnmounted(() => {
  echo?.disconnect();
  if (statusPoll) window.clearInterval(statusPoll);
});

function join() {
  if (!displayName.value.trim()) {
    joinError.value = 'نام خود را وارد کنید.';
    return;
  }

  joinError.value = '';
  router.post(`/rooms/${props.roomCode}/join`, { display_name: displayName.value }, {
    onSuccess: () => {
      const token = page.props.flash?.rejoin_token;
      const seatIndex = page.props.flash?.claimed_seat_index;
      if (token && seatIndex !== null && seatIndex !== undefined) {
        localStorage.setItem(`abyss:${props.roomCode}:seat:${seatIndex}`, token);
        mySeat.value = { seatIndex, token };
      }
    },
    onError: (errors) => {
      joinError.value = errors.message || 'خطا در پیوستن.';
    },
  });
}

function start() {
  router.post(`/rooms/${props.roomCode}/start`);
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
      <span class="connection-state"><i /> اتصال زنده</span>
    </nav>

    <section class="lobby-wrap">
      <header class="lobby-heading">
        <p><span />آماده‌سازی سفر<span /></p>
        <h1>تالار انتظار</h1>
        <span>هم‌پیمانان خود را گرد آورید؛ دروازه‌های اعماق به‌زودی گشوده می‌شوند</span>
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
            <div><span class="tiny-label">خدمه سفر</span><h2>دریانوردان حاضر</h2></div>
            <span class="seat-count"><b>{{ claimedCount }}</b> / {{ liveSeats.length }}</span>
          </div>

          <div class="seat-grid">
            <article
              v-for="seat in liveSeats"
              :key="seat.seat_index"
              class="seat-card"
              :class="[
                seat.claimed ? ['claimed', seatRaces[seat.seat_index % seatRaces.length]] : 'vacant',
                { mine: mySeat?.seatIndex === seat.seat_index },
              ]"
            >
              <span class="seat-number">۰{{ seat.seat_index + 1 }}</span>
              <div class="porthole">
                <span class="porthole-rim" />
                <Icon v-if="seat.claimed" :icon="seatIcons[seat.seat_index % seatIcons.length]" class="seat-creature" />
                <span v-else class="waiting-mark">+</span>
              </div>
              <strong>{{ seat.claimed ? seat.display_name : 'در انتظار' }}</strong>
              <span class="seat-status">
                {{ seat.claimed ? (mySeat?.seatIndex === seat.seat_index ? 'جایگاه شما' : 'آماده') : 'جایگاه خالی' }}
              </span>
              <i class="status-light" />
            </article>
          </div>

          <div class="join-dock">
            <form v-if="!mySeat" @submit.prevent="join">
              <div class="join-copy"><span class="tiny-label">به جمع بپیوندید</span><strong>نام دریانورد خود را وارد کنید</strong></div>
              <div class="name-field" :class="{ 'has-error': joinError }">
                <input v-model="displayName" placeholder="مثلاً آرش" aria-label="نام شما" />
                <button type="submit">ورود به اتاق <span>←</span></button>
              </div>
              <p v-if="joinError" class="inline-error">{{ joinError }}</p>
            </form>
            <div v-else class="joined-message">
              <span>✓</span><div><b>شما به خدمه پیوستید</b><small>منتظر بمانید تا میزبان بازی را آغاز کند</small></div>
            </div>
          </div>
        </section>

        <aside class="mission-panel">
          <div class="mission-top"><span class="mission-gem">✦</span><div><span class="tiny-label">مشخصات سفر</span><h2>قوانین این اتاق</h2></div></div>
          <dl class="mission-list">
            <div><dt>تعداد بازیکنان</dt><dd>{{ playerCount }} دریانورد</dd></div>
            <div><dt>نوع دسترسی</dt><dd>اتاق خصوصی</dd></div>
            <div><dt>وضعیت</dt><dd class="waiting">{{ liveStatus === 'active' ? 'فعال' : 'در انتظار' }}</dd></div>
          </dl>

          <div class="active-rule">
            <span class="rule-check">✓</span>
            <div><b>قانون پایان بازی</b><p>بازی فقط با اتمام لردهای دربار پایان می‌یابد.</p></div>
          </div>

          <div class="host-note"><span>♜</span><p>تنها میزبان می‌تواند سفر را آغاز کند.</p></div>

          <div v-if="liveStatus === 'active'" class="game-live"><span /> بازی آغاز شد</div>
          <button v-else class="start-game" type="button" :disabled="!allClaimed" @click="start">
            <span>{{ allClaimed ? 'آغاز سفر' : 'در انتظار تکمیل خدمه' }}</span><b>←</b>
          </button>
          <p class="start-hint">{{ allClaimed ? 'همه دریانوردان آماده‌اند' : 'با ورود آخرین بازیکن، دکمه فعال می‌شود' }}</p>
        </aside>
      </div>

      <footer class="lobby-footer"><span /><p>موج‌ها گوش می‌سپارند؛ آرام صحبت کنید</p><span /></footer>
    </section>
  </main>
</template>

<style scoped>
.stage { min-height:100svh; position:relative; isolation:isolate; overflow-x:hidden; padding:24px clamp(18px,4vw,60px) 26px; color:var(--color-pearl); background:radial-gradient(circle at 50% -20%,rgba(76,222,205,.20),transparent 36%),radial-gradient(circle at 15% 65%,rgba(18,91,101,.14),transparent 30%),linear-gradient(180deg,#071c27 0%,#031019 47%,#010609 100%); }
.stage::before { content:""; position:fixed; inset:0; z-index:-3; pointer-events:none; opacity:.13; background-image:linear-gradient(30deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%),linear-gradient(150deg,transparent 49%,rgba(91,212,196,.2) 50%,transparent 51%); background-size:42px 72px; mask-image:linear-gradient(to bottom,black,transparent 76%); }
.rays { position:fixed; z-index:-2; top:-25%; left:12%; width:76%; height:70%; opacity:.16; background:conic-gradient(from 248deg at 50% 0%,transparent 0 8deg,rgba(96,225,209,.24) 9deg 12deg,transparent 13deg 27deg,rgba(96,225,209,.18) 28deg 31deg,transparent 32deg); filter:blur(12px); pointer-events:none; }
.currents { position:fixed; z-index:-2; inset:auto -20% -28%; height:65%; opacity:.14; background:repeating-radial-gradient(ellipse at 50% 100%,transparent 0 47px,rgba(77,229,208,.24) 49px,transparent 51px 94px); pointer-events:none; }
.bubbles { position:fixed; inset:0; z-index:-1; pointer-events:none; } .bubbles i { position:absolute; width:5px; height:5px; border:1px solid rgba(132,226,217,.32); border-radius:50%; animation:rise 9s ease-in infinite; } .bubbles i:nth-child(1){left:9%;bottom:18%;animation-delay:-4s}.bubbles i:nth-child(2){left:17%;bottom:4%;width:10px;height:10px;animation-delay:-7s}.bubbles i:nth-child(3){right:12%;bottom:20%;width:8px;height:8px;animation-delay:-2s}.bubbles i:nth-child(4){right:6%;bottom:5%;animation-delay:-6s}.bubbles i:nth-child(5){left:28%;bottom:0;animation-delay:-1s}.bubbles i:nth-child(6){right:25%;bottom:10%;width:12px;height:12px;animation-delay:-8s}
.lobby-nav { width:min(1160px,100%); margin:0 auto; display:flex; align-items:center; justify-content:space-between; color:#789397; font-size:10px; } .back-link { display:flex; align-items:center; gap:7px; border:0; color:#829da0; background:none; cursor:pointer; } .back-link span { color:var(--color-teal); font:14px Arial; } .back-link:hover { color:var(--color-pearl); } .connection-state { display:flex; align-items:center; gap:7px; } .connection-state i { width:5px;height:5px;border-radius:50%;background:var(--color-teal);box-shadow:0 0 10px var(--color-teal); }
.lobby-wrap { width:min(1040px,100%); margin:12px auto 0; } .lobby-heading { text-align:center; margin-bottom:24px; } .lobby-heading>p { margin:0 0 7px;display:flex;align-items:center;justify-content:center;gap:10px;color:var(--color-amber-bright);font-size:9px;letter-spacing:.12em; } .lobby-heading>p span { width:32px;height:1px;background:linear-gradient(90deg,transparent,var(--color-amber)); } .lobby-heading>p span:last-child { transform:scaleX(-1); } .lobby-heading h1 { margin:0;color:transparent;background:linear-gradient(180deg,#fff7df,#d9bd70 60%,#976b31);-webkit-background-clip:text;background-clip:text;font-family:Georgia,serif;font-size:clamp(36px,5vw,54px);line-height:1.05;filter:drop-shadow(0 6px 12px rgba(0,0,0,.55)); } .lobby-heading>span { display:block;margin-top:7px;color:#829b9e;font-size:11px; }
.lobby-layout { display:grid;grid-template-columns:minmax(0,1fr) 270px;gap:16px;align-items:stretch;direction:rtl; } .crew-panel,.mission-panel { border:1px solid rgba(76,164,159,.29);border-radius:15px;background:linear-gradient(135deg,rgba(255,255,255,.035),transparent 38%),rgba(6,22,30,.9);box-shadow:0 25px 65px rgba(0,0,0,.36),inset 0 1px rgba(255,255,255,.035);backdrop-filter:blur(18px);position:relative; } .crew-panel { padding:20px 24px 22px; } .crew-panel::before,.mission-panel::before { content:"";position:absolute;top:-1px;left:30%;right:30%;height:1px;background:linear-gradient(90deg,transparent,var(--color-teal),transparent);opacity:.5; }
.room-strip { min-height:62px;display:flex;align-items:center;justify-content:space-between;gap:16px;padding:9px 12px 9px 10px;border:1px solid rgba(54,112,119,.28);border-radius:9px;background:rgba(1,9,13,.52); } .tiny-label { display:block;color:#668187;font-size:8px;letter-spacing:.04em; } .code-line { display:flex;align-items:center;gap:12px;margin-top:3px;direction:ltr; } .code-line b { color:var(--color-teal);font:600 20px/1.1 var(--font-mono);letter-spacing:.18em;text-shadow:0 0 15px rgba(77,229,208,.25); } .code-line span{color:#355a61;letter-spacing:2px}.copy-button{height:34px;display:flex;align-items:center;gap:7px;padding:0 12px;border:1px solid rgba(77,229,208,.28);border-radius:6px;color:#8ab8b5;background:rgba(77,229,208,.04);font-size:9px;cursor:pointer}.copy-glyph{color:var(--color-teal);font-size:13px}
.crew-title-row{display:flex;align-items:flex-end;justify-content:space-between;margin:20px 2px 11px}.crew-title-row h2,.mission-top h2{margin:2px 0 0;font-size:15px;color:#e7efec}.seat-count{direction:ltr;color:#688489;font:12px var(--font-mono)}.seat-count b{color:var(--color-teal)}
.seat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:9px;direction:rtl}.seat-card{min-width:0;height:148px;position:relative;display:flex;flex-direction:column;align-items:center;padding:11px 8px 9px;border:1px solid rgba(64,112,119,.28);border-radius:9px;background:linear-gradient(180deg,rgba(16,48,59,.62),rgba(3,15,21,.66));overflow:hidden}.seat-card::after{content:"";position:absolute;inset:auto 0 0;height:38%;opacity:.12;background:radial-gradient(circle at 50% 100%,var(--seat-color,var(--color-teal)),transparent 70%)}.seat-card.claimed{--seat-color:#536baa;border-color:color-mix(in srgb,var(--seat-color) 52%,#4d7d81)}.seat-card.crab{--seat-color:#b9564d}.seat-card.jellyfish{--seat-color:#9169c0}.seat-card.seahorse{--seat-color:#b49a51}.seat-card.mine{border-color:var(--color-amber);box-shadow:inset 0 0 16px rgba(217,168,78,.07)}
.seat-number{position:absolute;top:7px;right:8px;color:#3d5b62;font:8px var(--font-mono)}.porthole{width:65px;height:65px;position:relative;display:grid;place-items:center;margin-bottom:6px;border:2px solid color-mix(in srgb,var(--seat-color,#36545b) 55%,#5c7b80);border-radius:50%;color:#f3e4b7;background:radial-gradient(circle at 35% 27%,rgba(255,255,255,.09),rgba(8,25,32,.45) 34%,#020a0e 72%);box-shadow:inset 0 0 16px rgba(0,0,0,.75),0 0 13px color-mix(in srgb,var(--seat-color,#000) 18%,transparent)}.porthole-rim{position:absolute;inset:4px;border:1px dashed color-mix(in srgb,var(--seat-color,#5d7a80) 48%,transparent);border-radius:50%;opacity:.7}.seat-creature{width:37px;height:37px;filter:drop-shadow(0 0 7px color-mix(in srgb,var(--seat-color) 60%,transparent))}.waiting-mark{color:#3d5c63;font:300 23px Arial}.seat-card strong{max-width:100%;color:#e6eeeb;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.seat-status{margin-top:2px;color:#607d82;font-size:7px}.status-light{position:absolute;left:8px;top:8px;width:4px;height:4px;border-radius:50%;background:#365159}.claimed .status-light{background:var(--color-teal);box-shadow:0 0 7px var(--color-teal)}
.join-dock{min-height:87px;margin-top:13px;padding:12px;border-top:1px solid rgba(62,111,117,.22);border-radius:0 0 8px 8px;background:linear-gradient(180deg,rgba(0,0,0,.05),rgba(1,9,13,.28))}.join-dock form{display:grid;grid-template-columns:150px 1fr;gap:13px;align-items:center}.join-copy strong{display:block;margin-top:3px;color:#cbd9d6;font-size:10px;font-weight:500}.name-field{height:43px;display:flex;direction:rtl;border:1px solid rgba(62,112,119,.38);border-radius:7px;background:rgba(1,8,12,.68);overflow:hidden}.name-field:focus-within{border-color:var(--color-teal);box-shadow:0 0 0 3px rgba(77,229,208,.07)}.name-field.has-error{border-color:#b9564d}.name-field input{flex:1;min-width:0;padding:0 12px;border:0;outline:0;color:var(--color-pearl);background:transparent;font-size:11px}.name-field button{display:flex;align-items:center;gap:9px;padding:0 15px;border:0;color:#161108;background:linear-gradient(135deg,#f0cf79,#b97b2f);font-size:10px;font-weight:700;cursor:pointer}.inline-error{grid-column:2;margin:-8px 3px 0;color:#d8776f;font-size:8px}.joined-message{min-height:60px;display:flex;align-items:center;justify-content:center;gap:10px;color:#9eddd3}.joined-message>span{width:28px;height:28px;display:grid;place-items:center;border:1px solid rgba(77,229,208,.45);border-radius:50%;color:var(--color-teal)}.joined-message b,.joined-message small{display:block}.joined-message b{font-size:11px}.joined-message small{margin-top:2px;color:#617f83;font-size:8px}
.mission-panel{padding:21px 19px 18px;display:flex;flex-direction:column}.mission-top{display:flex;align-items:center;gap:10px;padding-bottom:16px;border-bottom:1px solid rgba(60,108,114,.25)}.mission-gem{width:32px;height:32px;display:grid;place-items:center;border:1px solid rgba(217,168,78,.45);color:var(--color-amber-bright);transform:rotate(45deg);background:rgba(217,168,78,.05)}.mission-list{margin:14px 0 0}.mission-list>div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid rgba(53,96,102,.16);font-size:9px}.mission-list dt{color:#668087}.mission-list dd{margin:0;color:#b7c7c6}.mission-list .waiting{color:var(--color-amber-bright)}.active-rule{display:flex;align-items:flex-start;gap:9px;margin-top:14px;padding:11px 10px;border:1px solid rgba(77,229,208,.22);border-radius:7px;background:rgba(77,229,208,.035)}.rule-check{width:17px;height:17px;flex:0 0 auto;display:grid;place-items:center;border:1px solid rgba(77,229,208,.45);border-radius:50%;color:var(--color-teal);font-size:9px}.active-rule b{display:block;color:#afc7c5;font-size:9px}.active-rule p{margin:3px 0 0;color:#617c80;font-size:7px;line-height:1.7}.host-note{display:flex;align-items:center;gap:7px;margin:13px 2px 14px;color:#526d72}.host-note p{margin:0;font-size:7px}.start-game{width:100%;min-height:43px;margin-top:auto;display:flex;align-items:center;justify-content:center;gap:10px;border:1px solid #e2bb61;border-radius:7px;color:#1c1508;background:linear-gradient(135deg,#f0cf79,#b77a2f);font-size:10px;font-weight:700;cursor:pointer}.start-game:disabled{border-color:#304b50;color:#587075;background:rgba(27,51,58,.45);cursor:not-allowed}.start-hint{margin:7px 0 0;color:#4c696e;font-size:7px;text-align:center}.game-live{min-height:43px;margin-top:auto;display:flex;align-items:center;justify-content:center;gap:8px;border:1px solid rgba(77,229,208,.4);border-radius:7px;color:var(--color-teal);font-size:10px}.game-live span{width:5px;height:5px;border-radius:50%;background:var(--color-teal);box-shadow:0 0 8px var(--color-teal)}
.lobby-footer{width:min(480px,90%);margin:17px auto 0;display:flex;align-items:center;gap:12px;color:#4d696e;font-size:7px;text-align:center}.lobby-footer p{margin:0}.lobby-footer span{flex:1;height:1px;background:linear-gradient(90deg,transparent,rgba(87,136,140,.24))}.lobby-footer span:last-child{transform:scaleX(-1)}
@keyframes rise{0%{transform:translateY(30px) scale(.7);opacity:0}15%{opacity:1}100%{transform:translateY(-70vh) scale(1.15);opacity:0}}
@media(max-width:850px){.lobby-layout{grid-template-columns:1fr}.mission-panel{min-height:310px}}@media(max-width:620px){.stage{padding:18px 13px 24px}.lobby-heading>span{padding:0 14px;line-height:1.8}.crew-panel{padding:16px 13px 17px}.seat-grid{grid-template-columns:repeat(2,1fr)}.seat-card{height:140px}.join-dock form{grid-template-columns:1fr}.join-copy{text-align:center}.inline-error{grid-column:1}.room-strip{align-items:flex-start}.code-line b{font-size:17px}.copy-button{flex:0 0 auto}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
</style>
