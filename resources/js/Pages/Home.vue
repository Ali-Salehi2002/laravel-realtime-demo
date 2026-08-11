<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Icon } from '@iconify/vue';
import crabIcon from '@iconify-icons/game-icons/crab';
import jellyfishIcon from '@iconify-icons/game-icons/jellyfish';
import nautilusIcon from '@iconify-icons/game-icons/nautilus-shell';
import octopusIcon from '@iconify-icons/game-icons/octopus';
import seahorseIcon from '@iconify-icons/game-icons/seahorse';

const playerCount = ref(4);
const joinCode = ref('');
const showSettings = ref(false);
const disableSevenLordsTrigger = ref(true);

const showcase = [
  { race: 'octopus', value: 3, icon: octopusIcon },
  { race: 'crab', value: 5, icon: crabIcon },
  { race: 'seahorse', value: 2, icon: seahorseIcon },
  { race: 'jellyfish', value: 4, icon: jellyfishIcon },
  { race: 'nautilus', value: 1, icon: nautilusIcon },
];

function createRoom() {
  router.post('/rooms', {
    player_count: playerCount.value,
    disable_seven_lords_trigger: disableSevenLordsTrigger.value,
  });
}

function joinRoom() {
  const code = joinCode.value.trim().toUpperCase();
  if (code) router.visit(`/rooms/${code}`);
}
</script>

<template>
  <main class="home" dir="rtl">
    <div class="surface-glow" aria-hidden="true" />
    <div class="current-lines" aria-hidden="true" />
    <div class="bubbles" aria-hidden="true"><i /><i /><i /><i /><i /><i /></div>

    <div class="shell">
      <section class="hero" aria-labelledby="page-title">
        <div class="card-fan" aria-label="نژادهای بازی">
          <div
            v-for="(card, index) in showcase"
            :key="card.race"
            class="fan-item"
            :style="{ '--card-index': index }"
          >
            <article class="showcase-card" :class="card.race">
              <div class="card-frame">
                <span class="card-value">{{ card.value }}</span>
                <span class="card-sigil"><Icon :icon="card.icon" /></span>
                <span class="card-race">{{ {
                  octopus: 'اختاپوس', crab: 'خرچنگ', seahorse: 'اسب دریایی',
                  jellyfish: 'عروس دریایی', nautilus: 'صدف پوش'
                }[card.race] }}</span>
                <span class="card-gems">• ✦ •</span>
              </div>
            </article>
          </div>
        </div>

        <div class="title-lockup">
          <span class="title-ornament" aria-hidden="true" />
          <h1 id="page-title">اعماق</h1>
          <span class="title-ornament reverse" aria-hidden="true" />
        </div>
      </section>

      <section class="lobby-panel" aria-label="ورود به بازی">
        <div class="panel-glint" aria-hidden="true" />

        <section class="lobby-block create-block">
          <div class="section-heading">
            <span class="heading-icon">✦</span>
            <h2>اتاق جدید</h2>
          </div>

          <label class="field-label">تعداد بازیکنان</label>
          <div class="segmented" role="group" aria-label="تعداد بازیکنان">
            <button
              v-for="count in [2, 3, 4]"
              :key="count"
              type="button"
              :class="{ active: playerCount === count }"
              :aria-pressed="playerCount === count"
              @click="playerCount = count"
            ><b>{{ count }}</b><span>نفر</span></button>
          </div>

          <button class="settings-toggle" type="button" :aria-expanded="showSettings" @click="showSettings = !showSettings">
            <Icon class="settings-icon" icon="mdi:tune-variant" aria-hidden="true" />
            <span>تنظیمات پیشرفته</span>
            <Icon class="chevron" :class="{ open: showSettings }" icon="mdi:chevron-down" aria-hidden="true" />
          </button>

          <div class="settings-drawer" :class="{ open: showSettings }" :aria-hidden="!showSettings">
            <div class="settings-inner">
              <label class="check-field">
                <input v-model="disableSevenLordsTrigger" type="checkbox" />
                <span class="custom-check">✓</span>
                <span>پایان بازی فقط با اتمام لردهای دربار</span>
              </label>
            </div>
          </div>

          <button class="primary-button" type="button" @click="createRoom">
            <span>ساخت اتاق</span><span class="arrow">←</span>
          </button>
        </section>

        <div class="divider" aria-hidden="true"><span>یا</span></div>

        <form class="lobby-block join-block" @submit.prevent="joinRoom">
          <div class="section-heading">
            <span class="heading-icon cyan">⌘</span>
            <h2>پیوستن به اتاق</h2>
          </div>

          <label class="field-label" for="room-code">نشان مخفی اتاق</label>
          <div class="code-field">
            <span aria-hidden="true">#</span>
            <input
              id="room-code"
              v-model="joinCode"
              placeholder="ABYSS"
              maxlength="8"
              autocomplete="off"
              autocapitalize="characters"
              enterkeyhint="go"
              inputmode="text"
              spellcheck="false"
              aria-describedby="code-hint"
              @input="joinCode = joinCode.toUpperCase()"
            />
          </div>
          <p id="code-hint" class="field-hint">کد 5 تا 8 حرفی اتاق را وارد کنید</p>

          <button class="secondary-button" type="submit" :disabled="!joinCode.trim()">
            <span>ورود به بازی</span><span class="arrow">←</span>
          </button>
        </form>
      </section>
    </div>
  </main>
</template>

<style scoped>
.home { min-height:100svh; position:relative; isolation:isolate; display:grid; place-items:center; overflow-x:hidden; padding:clamp(32px,5vh,64px) clamp(20px,4vw,64px); background:radial-gradient(circle at 50% -15%,rgba(58,176,170,.20),transparent 35%),radial-gradient(circle at 8% 65%,rgba(19,83,94,.16),transparent 30%),linear-gradient(180deg,#071b26,#031019 45%,#01060a); }
.home::before { content:""; position:fixed; inset:0; pointer-events:none; z-index:-3; opacity:.16; background-image:linear-gradient(30deg, transparent 49%, rgba(91,212,196,.22) 50%, transparent 51%), linear-gradient(150deg, transparent 49%, rgba(91,212,196,.22) 50%, transparent 51%); background-size:42px 72px; mask-image:linear-gradient(to bottom, black, transparent 68%); }
.home::after { content:""; position:fixed; inset:auto 0 0; height:42%; pointer-events:none; z-index:-2; opacity:.12; background:repeating-radial-gradient(ellipse at 50% 110%, transparent 0 30px, rgba(77,229,208,.25) 31px 32px, transparent 33px 60px); }
.surface-glow { position:fixed; width:72vw; height:240px; top:-205px; left:14vw; border-radius:50%; box-shadow:0 0 120px 60px rgba(81,226,209,.12); z-index:-1; }
.current-lines { position:fixed; inset:10% -20% auto; height:44%; opacity:.12; transform:rotate(-8deg); background:repeating-radial-gradient(ellipse at center, transparent 0 45px, rgba(121,229,216,.23) 47px, transparent 49px 86px); mask-image:radial-gradient(ellipse, black, transparent 67%); z-index:-2; pointer-events:none; }
.bubbles { position:fixed; inset:0; z-index:-1; pointer-events:none; }
.bubbles i { position:absolute; width:5px; height:5px; border:1px solid rgba(132,226,217,.32); border-radius:50%; animation:rise 9s ease-in infinite; }
.bubbles i:nth-child(1) { left:9%; bottom:18%; animation-delay:-4s; } .bubbles i:nth-child(2) { left:17%; bottom:4%; width:10px; height:10px; animation-delay:-7s; } .bubbles i:nth-child(3) { right:12%; bottom:20%; width:8px; height:8px; animation-delay:-2s; } .bubbles i:nth-child(4) { right:6%; bottom:5%; animation-delay:-6s; } .bubbles i:nth-child(5) { left:28%; bottom:0; animation-delay:-1s; } .bubbles i:nth-child(6) { right:25%; bottom:10%; width:12px; height:12px; animation-delay:-8s; }
.shell { width:min(960px,100%); margin:auto; display:flex; flex-direction:column; align-items:center; gap:clamp(24px,3vh,36px); }
.hero { width:100%; text-align:center; }
.card-fan { position:relative; width:340px; height:174px; margin:0 auto -2px; direction:ltr; }
.fan-item { --rotate:calc((var(--card-index) - 2) * 8deg); position:absolute; width:96px; height:142px; left:calc(50% - 48px + (var(--card-index) - 2) * 48px); bottom:6px; transform-origin:50% 125%; transform:rotate(var(--rotate)); transition:transform .25s ease, filter .25s ease; z-index:calc(var(--card-index) + 1); filter:drop-shadow(0 12px 12px rgba(0,0,0,.45)); }
.fan-item:hover { transform:rotate(var(--rotate)) translateY(-13px) scale(1.03); filter:brightness(1.12) drop-shadow(0 14px 14px rgba(0,0,0,.5)); z-index:10; }
.showcase-card { --race:#536baa; width:96px; height:142px; padding:4px; border-radius:8px; background:linear-gradient(145deg,color-mix(in srgb,var(--race) 78%,#fff 5%),#07131a 50%,color-mix(in srgb,var(--race) 55%,#000)); border:1px solid color-mix(in srgb,var(--race) 75%,#d4fff6 20%); box-shadow:0 12px 26px rgba(0,0,0,.42),0 0 18px color-mix(in srgb,var(--race) 16%,transparent); }
.showcase-card.crab { --race:var(--race-crab); } .showcase-card.octopus { --race:var(--race-octopus); } .showcase-card.seahorse { --race:var(--race-seahorse); } .showcase-card.jellyfish { --race:var(--race-jellyfish); } .showcase-card.nautilus { --race:var(--race-nautilus); }
.card-frame { height:100%; border:1px solid rgba(235,247,239,.33); border-radius:5px; display:flex; flex-direction:column; align-items:center; position:relative; overflow:hidden; background:radial-gradient(circle at 50% 42%,color-mix(in srgb,var(--race) 38%,transparent),transparent 46%),repeating-radial-gradient(circle at 50% 45%,transparent 0 10px,rgba(238,245,224,.07) 11px 12px); }
.card-frame::before,.card-frame::after { content:""; position:absolute; width:30px; height:30px; border:1px solid rgba(239,224,176,.26); transform:rotate(45deg); } .card-frame::before { top:-19px; left:-19px; } .card-frame::after { bottom:-19px; right:-19px; }
.card-value { align-self:flex-start; margin:5px 0 0 7px; color:#fff4d7; font:700 16px/1 Georgia,serif; text-shadow:0 1px 3px #000; }
.card-sigil { margin-top:13px; display:grid; place-items:center; width:52px; height:52px; color:#fff3cb; filter:drop-shadow(0 0 8px color-mix(in srgb,var(--race) 70%,transparent)); } .card-sigil svg { width:47px; height:47px; }
.card-race { margin-top:7px; font-size:7px; color:rgba(255,255,255,.78); } .card-gems { margin-top:5px; font-size:6px; color:var(--color-amber-bright); letter-spacing:2px; }
.title-lockup { display:flex; align-items:center; justify-content:center; gap:22px; margin-top:14px; } .title-lockup h1 { margin:0; font-family:Georgia,serif; font-size:clamp(56px,7vw,80px); line-height:.9; letter-spacing:-.07em; color:transparent; background:linear-gradient(180deg,#fff9e7 5%,#dbc27b 47%,#8e622a); -webkit-background-clip:text; background-clip:text; filter:drop-shadow(0 5px 15px rgba(0,0,0,.75)); }
.title-ornament { width:clamp(45px,7vw,80px); height:1px; position:relative; background:linear-gradient(90deg,transparent,rgba(216,168,78,.7)); } .title-ornament::after { content:"◆"; position:absolute; right:-4px; top:-7px; color:var(--color-amber); font-size:10px; } .title-ornament.reverse { transform:scaleX(-1); }
.lobby-panel { width:min(860px,100%); position:relative; display:grid; grid-template-columns:minmax(0,1fr) 64px minmax(0,1fr); padding:32px 36px 34px; border:1px solid rgba(77,170,166,.34); border-radius:18px; background:linear-gradient(135deg,rgba(255,255,255,.04),transparent 42%),radial-gradient(circle at 50% 0%,rgba(72,208,191,.08),transparent 48%),rgba(6,22,30,.9); box-shadow:0 28px 78px rgba(0,0,0,.48),inset 0 1px rgba(255,255,255,.045); backdrop-filter:blur(18px); }
.lobby-panel::before,.lobby-panel::after { content:""; position:absolute; width:18px; height:18px; border-color:var(--color-amber); opacity:.65; pointer-events:none; } .lobby-panel::before { top:-1px; right:-1px; border-top:1px solid; border-right:1px solid; border-radius:0 16px 0 0; } .lobby-panel::after { bottom:-1px; left:-1px; border-bottom:1px solid; border-left:1px solid; border-radius:0 0 0 16px; }
.panel-glint { position:absolute; top:-1px; left:30%; right:30%; height:1px; background:linear-gradient(90deg,transparent,var(--color-teal),transparent); opacity:.55; }
.lobby-block { display:flex; min-width:0; flex-direction:column; padding:2px 8px; } .section-heading { display:flex; gap:12px; align-items:center; margin-bottom:24px; padding-bottom:14px; border-bottom:1px solid rgba(70,125,130,.18); text-align:right; } .heading-icon { width:38px; height:38px; flex:0 0 auto; display:grid; place-items:center; padding-top:1px; border:1px solid rgba(217,168,78,.42); border-radius:10px; color:var(--color-amber-bright); font-size:13px; line-height:1; background:rgba(217,168,78,.06); box-shadow:inset 0 0 14px rgba(217,168,78,.04); } .heading-icon.cyan { color:var(--color-teal); border-color:rgba(77,229,208,.36); background:rgba(77,229,208,.045); box-shadow:inset 0 0 14px rgba(77,229,208,.04); }
.section-heading h2 { margin:0; color:#edf5f2; font-size:18px; font-weight:700; } .field-label { display:block; margin-bottom:9px; color:#acbdbd; font-size:11px; font-weight:600; }
.segmented { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; padding:5px; direction:rtl; border:1px solid rgba(70,130,137,.3); border-radius:10px; background:rgba(1,8,12,.72); box-shadow:inset 0 1px 8px rgba(0,0,0,.2); } .segmented button { min-height:52px; border:1px solid transparent; border-radius:7px; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; padding:0 10px; background:transparent; color:#718a8f; transition:.2s ease; } .segmented button b { display:block; font:600 19px/1 Georgia,serif; } .segmented button span { display:block; font-size:8px; line-height:1; } .segmented button:hover { color:var(--color-pearl); background:rgba(77,229,208,.05); } .segmented button.active { border-color:rgba(217,168,78,.55); color:var(--color-amber-bright); background:linear-gradient(180deg,rgba(217,168,78,.16),rgba(217,168,78,.045)); box-shadow:0 4px 12px rgba(0,0,0,.16),inset 0 1px rgba(255,255,255,.04); }
.settings-toggle { width:100%; min-height:44px; margin:18px 0 4px; padding:10px 9px; display:flex; align-items:center; gap:9px; border:1px solid transparent; border-radius:8px; background:rgba(77,229,208,.018); color:#78969a; font-size:10px; line-height:1.5; cursor:pointer; } .settings-toggle:hover { border-color:rgba(77,229,208,.14); color:var(--color-teal); background:rgba(77,229,208,.035); } .settings-icon { width:17px; height:17px; flex:0 0 auto; color:#668a8e; } .chevron { width:18px; height:18px; flex:0 0 auto; margin-right:auto; transition:transform .2s ease; } .chevron.open { transform:rotate(180deg); }
.settings-drawer { display:grid; grid-template-rows:0fr; opacity:0; transition:grid-template-rows .25s,opacity .2s; } .settings-drawer.open { grid-template-rows:1fr; opacity:1; } .settings-inner { min-height:0; overflow:hidden; } .check-field { display:flex; align-items:center; gap:9px; margin:5px 0 12px; padding:10px 9px; border:1px solid rgba(70,125,130,.2); border-radius:7px; background:rgba(1,8,12,.34); color:#91a8aa; font-size:9px; line-height:1.8; cursor:pointer; } .check-field input { position:absolute; opacity:0; } .custom-check { width:17px; height:17px; flex:0 0 auto; display:grid; place-items:center; border:1px solid #35565d; border-radius:4px; color:transparent; line-height:1; } .check-field input:checked + .custom-check { background:var(--color-teal-dim); border-color:var(--color-teal); color:var(--color-abyss); }
.primary-button,.secondary-button { width:100%; min-height:50px; margin-top:auto; display:flex; align-items:center; justify-content:center; gap:12px; border-radius:8px; font-size:12px; font-weight:700; cursor:pointer; transition:.2s ease; } .primary-button { border:1px solid #e9c66c; color:#1d170b; background:linear-gradient(135deg,#f0cf79,#b97b2f); box-shadow:0 8px 24px rgba(183,119,38,.2); } .secondary-button { border:1px solid rgba(77,229,208,.62); color:var(--color-teal); background:linear-gradient(180deg,rgba(77,229,208,.1),rgba(77,229,208,.025)); } .primary-button:hover,.secondary-button:not(:disabled):hover { transform:translateY(-2px); filter:brightness(1.08); } .secondary-button:disabled { opacity:.38; cursor:not-allowed; } .primary-button:focus-visible,.secondary-button:focus-visible,.segmented button:focus-visible,.settings-toggle:focus-visible { outline:2px solid var(--color-teal); outline-offset:3px; } .arrow { font:16px Arial,sans-serif; }
.divider { display:flex; align-items:center; justify-content:center; position:relative; } .divider::before { content:""; position:absolute; top:0; bottom:0; width:1px; background:linear-gradient(transparent,rgba(77,146,150,.28) 20%,rgba(77,146,150,.28) 80%,transparent); } .divider span { position:relative; z-index:1; display:grid; place-items:center; width:24px; height:24px; border-radius:50%; border:1px solid rgba(77,146,150,.25); background:#071921; color:#5f7f84; font-size:8px; }
.code-field { height:55px; display:flex; align-items:center; direction:ltr; padding:0 15px; border:1px solid rgba(62,114,122,.44); border-radius:9px; background:rgba(1,8,12,.74); transition:.2s; } .code-field:focus-within { border-color:var(--color-teal); box-shadow:0 0 0 3px rgba(77,229,208,.08); } .code-field > span { color:#3f686e; font:17px monospace; } .code-field input { width:100%; min-width:0; border:0; outline:0; color:var(--color-pearl); background:transparent; text-align:center; direction:ltr; font:600 17px/1.2 var(--font-mono); letter-spacing:.16em; text-transform:uppercase; } .code-field input::placeholder { color:#315159; opacity:.65; } .field-hint { margin:7px 2px 15px; color:#5e7d82; font-size:8px; text-align:right; }
@keyframes rise { 0% { transform:translateY(30px) scale(.7); opacity:0; } 15% { opacity:1; } 100% { transform:translateY(-70vh) scale(1.15); opacity:0; } }
@media (max-width:700px) {
  .home {
    min-height:100dvh;
    display:block;
    overflow-y:auto;
    padding:max(20px,env(safe-area-inset-top)) max(12px,env(safe-area-inset-right)) max(28px,env(safe-area-inset-bottom)) max(12px,env(safe-area-inset-left));
    background:radial-gradient(circle at 50% -8%,rgba(58,176,170,.2),transparent 27%),linear-gradient(180deg,#071b26,#031019 44%,#01060a);
  }
  .shell { width:min(440px,100%); margin:0 auto; gap:20px; }
  .hero { overflow:hidden; }
  .card-fan { width:min(300px,100%); height:134px; margin:0 auto -2px; }
  .fan-item {
    width:78px;
    height:116px;
    left:calc(50% - 39px + (var(--card-index) - 2) * 39px);
    bottom:4px;
  }
  .showcase-card { width:78px; height:116px; padding:3px; border-radius:7px; }
  .card-value { margin:4px 0 0 5px; font-size:13px; }
  .card-sigil { width:41px; height:41px; margin-top:9px; }
  .card-sigil svg { width:38px; height:38px; }
  .card-race { margin-top:5px; font-size:6px; }
  .card-gems { margin-top:3px; font-size:5px; }
  .title-lockup { gap:12px; margin-top:4px; }
  .title-lockup h1 { font-size:clamp(48px,16vw,62px); }
  .title-ornament { width:clamp(32px,12vw,54px); }
  .lobby-panel {
    grid-template-columns:minmax(0,1fr);
    gap:16px;
    padding:22px 16px 24px;
    border-radius:16px;
  }
  .lobby-block { padding-inline:0; }
  .section-heading { margin-bottom:16px; padding-bottom:10px; }
  .section-heading h2 { font-size:17px; }
  .field-label { margin-bottom:8px; font-size:11px; }
  .segmented button { min-height:52px; }
  .segmented button b { font-size:21px; }
  .settings-toggle { min-height:48px; margin-top:9px; padding-inline:8px; font-size:11px; }
  .check-field { min-height:52px; margin-bottom:8px; font-size:10px; }
  .primary-button,.secondary-button { min-height:52px; margin-top:14px; font-size:13px; touch-action:manipulation; }
  .divider { height:26px; }
  .divider::before {
    left:0;
    right:0;
    top:50%;
    bottom:auto;
    width:auto;
    height:1px;
    background:linear-gradient(90deg,transparent,rgba(77,146,150,.28) 20%,rgba(77,146,150,.28) 80%,transparent);
  }
  .code-field { height:56px; }
  .code-field input { font-size:18px; }
  .field-hint { margin-top:8px; font-size:9px; }
  .segmented button,.settings-toggle,.check-field,.code-field input { touch-action:manipulation; }
}
@media (max-width:360px) {
  .home { padding-right:max(9px,env(safe-area-inset-right)); padding-left:max(9px,env(safe-area-inset-left)); }
  .card-fan { height:126px; }
  .title-lockup { gap:9px; }
  .lobby-panel { padding-inline:12px; }
}
@media (hover:none) {
  .fan-item:hover { transform:rotate(var(--rotate)); filter:drop-shadow(0 12px 12px rgba(0,0,0,.45)); z-index:calc(var(--card-index) + 1); }
  .primary-button:active,.secondary-button:not(:disabled):active,.segmented button:active,.settings-toggle:active { transform:scale(.985); }
}
@media (prefers-reduced-motion:reduce) { *,*::before,*::after { animation-duration:.01ms !important; animation-iteration-count:1 !important; transition-duration:.01ms !important; } }
</style>
