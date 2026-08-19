<script setup>
import { computed, ref } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  hand: { type: Array, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
  lordDefs: { type: Object, default: () => ({}) },
});

const error = ref('');
const busy = ref(false);
const mode = ref(null);
const RACE_NAMES_FA = {
  octopus: 'اختاپوس',
  crab: 'خرچنگ',
  seahorse: 'اسب دریایی',
  jellyfish: 'عروس دریایی',
  nautilus: 'صدف پوش',
};
const RACE_ICONS = {
  octopus: 'game-icons:octopus',
  crab: 'game-icons:crab',
  seahorse: 'game-icons:seahorse',
  jellyfish: 'game-icons:jellyfish',
  nautilus: 'game-icons:nautilus-shell',
};

function raceName(race) {
  return RACE_NAMES_FA[race] || race;
}

function formatNumber(value) {
  return Number(value).toLocaleString('en-US');
}

function hasFreeLord(slug) {
  const seat = props.state.seats_public.find(
    (item) => item.seat_index === props.mySeat.seatIndex,
  );

  return seat?.recruited_lords.some(
    (lord) => lord.lord_slug === slug && lord.status === 'free',
  ) ?? false;
}

const usedThisTurn = computed(() => props.state.turn.activated_this_turn || []);
const showOpportunist = computed(() => hasFreeLord('opportunist') && !usedThisTurn.value.includes('opportunist_refresh_court'));
const showOracle = computed(() => hasFreeLord('oracle') && !usedThisTurn.value.includes('oracle_discard_council'));
const showSlaver = computed(() => hasFreeLord('slaver') && !usedThisTurn.value.includes('slaver_discard_for_pearls'));

const availableCouncilRaces = computed(() =>
  Object.entries(props.state.board.council)
    .filter(([, count]) => count > 0)
    .map(([race]) => race),
);

function toggleMode(nextMode) {
  mode.value = mode.value === nextMode ? null : nextMode;
  error.value = '';
}

async function run(action, input) {
  error.value = '';
  busy.value = true;
  try {
    await sendAction(props.roomCode, props.mySeat, action, input);
    mode.value = null;
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div
    v-if="showOpportunist || showOracle || showSlaver"
    class="activated-panel"
    dir="rtl"
  >
    <div class="toggle-row">
      <span class="powers-label"><Icon icon="mdi:creation-outline" /> قدرت لردها</span>
      <button v-if="showOpportunist" class="power-btn" :class="{ active: mode === 'opportunist' }" :disabled="busy" @click="toggleMode('opportunist')"><Icon icon="mdi:refresh" /><span>فرصت‌طلب</span></button>
      <button v-if="showOracle" class="power-btn" :class="{ active: mode === 'oracle' }" :disabled="busy" @click="toggleMode('oracle')"><Icon icon="mdi:eye-outline" /><span>پیشگو</span></button>
      <button v-if="showSlaver" class="power-btn" :class="{ active: mode === 'slaver' }" :disabled="busy" @click="toggleMode('slaver')"><Icon icon="mdi:cards-outline" /><span>برده‌دار</span></button>
    </div>

    <div v-if="mode" class="power-popover">
      <div class="popover-header">
        <p v-if="mode === 'opportunist'" class="popover-title">لردی را برای جایگزینی انتخاب کنید</p>
        <p v-else-if="mode === 'oracle'" class="popover-title">نژادی را از شورای متحدان دور بریزید</p>
        <p v-else class="popover-title">کارتی را با دو مروارید مبادله کنید</p>
        <button class="close-btn" type="button" :disabled="busy" aria-label="بستن" @click="mode = null"><Icon icon="mdi:close" /></button>
      </div>

      <div v-if="mode === 'opportunist'" class="target-row">
        <button
          v-for="slug in state.board.court"
          :key="slug"
          class="target-btn"
          :disabled="busy"
          @click="run('opportunist_refresh_court', { lord_slug: slug })"
        >{{ lordDefs[slug]?.name_fa || slug }}</button>
        <p v-if="!state.board.court.length" class="empty-note">هیچ لردی در دربار نیست</p>
      </div>

      <div v-else-if="mode === 'oracle'" class="target-row">
        <button
          v-for="race in availableCouncilRaces"
          :key="race"
          class="target-btn council-target"
          :disabled="busy"
          :aria-label="`دور ریختن نژاد ${raceName(race)}؛ ${formatNumber(state.board.council[race])} هم‌پیمان موجود`"
          @click="run('oracle_discard_council', { race })"
        >
          <span class="race-label"><Icon :icon="RACE_ICONS[race]" />{{ raceName(race) }}</span>
          <span class="target-count">{{ formatNumber(state.board.council[race]) }}</span>
        </button>
        <p v-if="!availableCouncilRaces.length" class="empty-note">شورای متحدان خالی است</p>
      </div>

      <div v-else-if="mode === 'slaver'" class="cards-scroll">
        <button
          v-for="card in hand"
          :key="card.id"
          class="pickable"
          type="button"
          :disabled="busy"
          @click="run('slaver_discard_for_pearls', { ally_card_id: card.id })"
        ><GameCard :race="card.race" :value="card.value" type="ally" /></button>
        <p v-if="!hand.length" class="empty-note">کارتی در دست ندارید</p>
      </div>

      <p v-if="error" class="action-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.activated-panel {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
  font-family: var(--font-fa);
  direction: rtl;
  text-align: right;
}

.toggle-row { display:flex; align-items:center; flex-wrap:wrap; gap:.3rem; direction:rtl; }
.powers-label { color:var(--color-pearl-dim); font-size:.67rem; white-space:nowrap; }

.power-btn,.target-btn,.close-btn {
  border:1px solid var(--color-current);
  background:rgba(2,11,15,.62);
  color:var(--color-pearl);
  font-family:var(--font-fa);
  cursor:pointer;
}
.power-btn { min-height:29px; padding:.24rem .54rem; border-color:color-mix(in srgb,var(--color-teal) 60%,var(--color-current)); border-radius:7px; color:var(--color-teal); font-size:.68rem; white-space:nowrap; }
.power-btn:hover:not(:disabled),.power-btn.active { transform:translateY(-1px); background:color-mix(in srgb,var(--color-teal) 11%,transparent); }
.power-btn.active { border-color:var(--color-amber); color:var(--color-amber); background:color-mix(in srgb,var(--color-amber) 9%,transparent); }
button:disabled { opacity:.4; cursor:not-allowed; }

.power-popover {
  position:fixed;
  z-index:100;
  right:clamp(8px,1vw,16px);
  bottom:calc(var(--lower-height, 210px) + clamp(8px,1vw,14px));
  width:min(520px,calc(100vw - 24px));
  max-height:min(42dvh,320px);
  overflow-x:hidden;
  overflow-y:auto;
  overscroll-behavior:contain;
  padding:.72rem;
  border:1px solid color-mix(in srgb,var(--color-current) 70%,var(--color-teal) 30%);
  border-radius:12px;
  background:linear-gradient(145deg,color-mix(in srgb,var(--color-trench) 95%,var(--color-teal) 5%),color-mix(in srgb,var(--color-abyss) 92%,var(--color-trench)));
  box-shadow:0 18px 45px rgba(0,0,0,.48),0 0 18px color-mix(in srgb,var(--color-teal) 8%,transparent);
  direction:rtl;
  text-align:right;
}

.popover-header { display:flex; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:.55rem; }
.popover-title { margin:0; color:var(--color-pearl-dim); font-size:.74rem; }
.close-btn { width:25px; height:25px; flex:0 0 auto; display:grid; place-items:center; padding:0; border-radius:6px; color:var(--color-pearl-dim); font-size:1rem; line-height:1; }
.close-btn:hover:not(:disabled) { border-color:var(--color-amber); color:var(--color-amber); }

.target-row,.cards-scroll { min-height:0; display:grid; direction:rtl; }
.target-row { grid-template-columns:repeat(auto-fit,minmax(88px,1fr)); gap:.4rem; }
.target-btn { display:flex; align-items:center; justify-content:space-between; gap:.35rem; min-height:32px; padding:.34rem .58rem; border-radius:7px; font-size:.68rem; }
.target-btn:hover:not(:disabled) { border-color:var(--color-teal); color:var(--color-teal); background:color-mix(in srgb,var(--color-teal) 9%,var(--color-abyss)); }
.target-count { min-width:19px; height:19px; display:inline-grid; place-items:center; border-radius:999px; background:color-mix(in srgb,var(--color-teal) 14%,transparent); font: .62rem var(--font-mono); }
.race-label { min-width:0; display:inline-flex; align-items:center; gap:.32rem; white-space:nowrap; }
.race-label svg { width:15px; height:15px; flex:0 0 auto; color:var(--color-teal); }

.cards-scroll { grid-template-columns:repeat(auto-fit,minmax(46px,1fr)); gap:.36rem; max-height:170px; overflow:auto; padding:.15rem; }
.pickable { width:100%; max-width:76px; min-width:0; aspect-ratio:92/128; justify-self:center; padding:3px; overflow:hidden; border:1px solid transparent; border-radius:8px; background:transparent; cursor:pointer; transition:.15s; }
.pickable :deep(.game-card) { width:100%!important; height:100%!important; }
.pickable:hover:not(:disabled) { border-color:var(--color-amber); transform:translateY(-2px); }

.empty-note { grid-column:1/-1; margin:.35rem auto; color:var(--color-pearl-dim); font-size:.7rem; }
.action-error { margin:.5rem 0 0; padding:.34rem .5rem; border:1px solid color-mix(in srgb,var(--color-amber) 35%,transparent); border-radius:6px; background:color-mix(in srgb,var(--color-amber) 6%,transparent); color:var(--color-amber); font-size:.68rem; }

@media (max-height:700px) {
  .power-popover { max-height:36dvh; padding:.55rem; }
  .cards-scroll { max-height:128px; grid-template-columns:repeat(auto-fit,minmax(44px,1fr)); }
}

@media (max-width:700px) {
  .powers-label { display:none; }
  .power-popover { right:.5rem; left:.5rem; width:auto; }
  .power-btn { padding-inline:.42rem; font-size:.64rem; }
}

/* Board 2.0 */
.activated-panel { width:100%; padding-top:.42rem; border-top:1px solid rgba(70,128,132,.26); }
.toggle-row { width:100%; gap:.35rem; }
.powers-label { display:inline-flex; align-items:center; gap:.3rem; color:#789397; }
.powers-label svg { width:14px; height:14px; color:var(--color-amber); }
.power-btn { flex:1; min-width:0; display:inline-flex; align-items:center; justify-content:center; gap:.28rem; min-height:32px; border-color:rgba(77,229,208,.36); background:linear-gradient(180deg,rgba(77,229,208,.055),rgba(1,10,14,.52)); }
.power-btn svg { width:14px; height:14px; flex:0 0 auto; }
.power-popover { border-color:rgba(77,229,208,.5); background:linear-gradient(145deg,rgba(13,43,53,.98),rgba(2,11,16,.99)); box-shadow:0 26px 70px rgba(0,0,0,.64),inset 0 1px rgba(255,255,255,.04); }
.power-popover::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.popover-title { color:#d6e1de; }
.target-btn { border-color:rgba(64,119,124,.34); border-radius:7px; background:rgba(1,10,14,.55); }
.pickable { background:rgba(1,10,14,.38); }
</style>
