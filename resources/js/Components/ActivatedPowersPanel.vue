<script setup>
import { computed, ref } from 'vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  hand: { type: Array, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
});

const error = ref('');
const busy = ref(false);
const mode = ref(null);

function hasFreeLord(slug) {
  const sp = props.state.seats_public.find((s) => s.seat_index === props.mySeat.seatIndex);
  return sp?.recruited_lords.some((rl) => rl.lord_slug === slug && rl.status === 'free') ?? false;
}
const usedThisTurn = computed(() => props.state.turn.activated_this_turn || []);
const showOpportunist = computed(() => hasFreeLord('opportunist') && !usedThisTurn.value.includes('opportunist_refresh_court'));
const showOracle = computed(() => hasFreeLord('oracle') && !usedThisTurn.value.includes('oracle_discard_council'));
const showSlaver = computed(() => hasFreeLord('slaver') && !usedThisTurn.value.includes('slaver_discard_for_pearls'));
const availableCouncilRaces = computed(() =>
  Object.entries(props.state.board.council).filter(([, count]) => count > 0).map(([race]) => race)
);

async function run(action, input) {
  error.value = '';
  busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, action, input); mode.value = null; }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <div v-if="showOpportunist || showOracle || showSlaver" class="activated-panel">
    <div class="toggle-row">
      <button v-if="showOpportunist" class="btn-outline small" @click="mode = mode === 'opportunist' ? null : 'opportunist'">فرصت‌طلب</button>
      <button v-if="showOracle" class="btn-outline small" @click="mode = mode === 'oracle' ? null : 'oracle'">پیشگو</button>
      <button v-if="showSlaver" class="btn-outline small" @click="mode = mode === 'slaver' ? null : 'slaver'">برده‌دار</button>
    </div>

    <div v-if="mode === 'opportunist'" class="sub-row">
      <p class="mini-label">لرد دربار برای جایگزینی:</p>
      <button v-for="slug in state.board.court" :key="slug" class="target-btn" :disabled="busy" @click="run('opportunist_refresh_court', { lord_slug: slug })">{{ slug }}</button>
    </div>
    <div v-if="mode === 'oracle'" class="sub-row">
      <p class="mini-label">پشته شورا برای دور ریختن:</p>
      <button v-for="race in availableCouncilRaces" :key="race" class="target-btn" :disabled="busy" @click="run('oracle_discard_council', { race })">{{ race }} ({{ state.board.council[race] }})</button>
    </div>
    <div v-if="mode === 'slaver'" class="sub-row">
      <p class="mini-label">کارتی از دست برای مبادله با ۲ مروارید:</p>
      <div class="hand-row">
        <div v-for="card in hand" :key="card.id" class="pickable" @click="!busy && run('slaver_discard_for_pearls', { ally_card_id: card.id })">
          <GameCard :race="card.race" :value="card.value" type="ally" />
        </div>
      </div>
    </div>
    <p v-if="error" class="action-error">{{ error }}</p>
  </div>
</template>

<style scoped>
.activated-panel { margin-top: 0.75rem; font-family: var(--font-fa); }
.toggle-row { display: flex; gap: 0.5rem; }
.btn-outline.small { padding: 0.35rem 0.7rem; font-size: 0.78rem; background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 6px; cursor: pointer; font-family: var(--font-fa); }
.sub-row { margin-top: 0.5rem; display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center; }
.mini-label { width: 100%; font-size: 0.78rem; color: var(--color-pearl-dim); }
.target-btn { background: transparent; border: 1px solid var(--color-current); color: var(--color-pearl); border-radius: 8px; padding: 0.4rem 0.8rem; cursor: pointer; font-family: var(--font-fa); }
.hand-row { display: flex; gap: 0.5rem; flex-wrap: wrap; }
.pickable { cursor: pointer; border-radius: 10px; padding: 3px; }
.action-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.5rem; }
</style>