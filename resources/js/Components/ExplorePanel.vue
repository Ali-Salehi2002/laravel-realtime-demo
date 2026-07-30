<script setup>
import { computed, ref } from 'vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  roomCode: { type: String, required: true },
  isMyTurn: { type: Boolean, required: true },
});

const error = ref('');
const busy = ref(false);

async function run(action, input) {
  error.value = '';
  busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, action, input); }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}

const lastEntry = computed(() => {
  const track = props.state.board.exploration_track;
  return track && track.length ? track[track.length - 1] : null;
});

const showStart = computed(() => props.isMyTurn && props.state.turn.phase === 'plot_at_court');
const canStart = computed(() => props.state.board.exploration_deck_count > 0);

const midExplore = computed(() =>
  props.isMyTurn && props.state.turn.phase === 'exploring' && !props.state.pending && lastEntry.value
);
const isMonster = computed(() => midExplore.value && lastEntry.value.card.type === 'monster' && lastEntry.value.status !== 'fought');
const isUnsoldAlly = computed(() => midExplore.value && lastEntry.value.card.type === 'ally' && lastEntry.value.status === 'unsold');
const forcedTake = computed(() => props.state.turn.forced_take);
const forcedFight = computed(() => props.state.turn.forced_fight);
</script>

<template>
  <div v-if="showStart" class="explore-panel">
    <button class="btn-outline" :disabled="!canStart" @click="run('explore')">کاوش</button>
  </div>

  <div v-else-if="isMonster" class="explore-panel">
    <p class="mini-label">هیولا ظاهر شد!</p>
    <div class="row-buttons">
      <button class="btn-amber" :disabled="busy" @click="run('explore_fight')">مبارزه</button>
      <button v-if="!forcedFight" class="btn-outline" :disabled="busy" @click="run('explore_continue')">ادامه کاوش</button>
    </div>
  </div>

  <div v-else-if="isUnsoldAlly" class="explore-panel">
    <p class="mini-label">هیچ‌کس نخرید</p>
    <div class="row-buttons">
      <button class="btn-amber" :disabled="busy" @click="run('explore_take_free')">برداشتن رایگان</button>
      <button v-if="!forcedTake" class="btn-outline" :disabled="busy" @click="run('explore_continue')">ادامه کاوش</button>
    </div>
  </div>

  <p v-if="error" class="action-error">{{ error }}</p>
</template>

<style scoped>
.explore-panel { font-family: var(--font-fa); margin-top: 0.75rem; }
.mini-label { font-size: 0.8rem; color: var(--color-pearl-dim); margin-bottom: 0.5rem; }
.row-buttons { display: flex; gap: 0.75rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.5rem 1rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.5rem 1rem; cursor: pointer; font-family: var(--font-fa); }
.action-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.5rem; }
</style>