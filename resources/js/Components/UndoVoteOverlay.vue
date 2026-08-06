<script setup>
import { computed, ref } from 'vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  undoRequest: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  seatLabel: { type: Function, required: true },
  roomCode: { type: String, required: true },
});

const error = ref('');
const busy = ref(false);

const myVote = computed(() => (props.mySeat ? props.undoRequest.votes[props.mySeat.seatIndex] : undefined));
const hasVoted = computed(() => myVote.value !== null && myVote.value !== undefined);

async function castVote(vote) {
  error.value = ''; busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, 'resolve_undo_vote', { vote }); }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <p class="overlay-title">درخواست بازگشت آخرین حرکت</p>
      <p class="overlay-sub">پیشنهاد‌دهنده: {{ seatLabel(undoRequest.proposed_by_seat) }}</p>

      <div class="vote-list">
        <div v-for="(vote, seatIndex) in undoRequest.votes" :key="seatIndex" class="vote-row">
          <span>{{ seatLabel(Number(seatIndex)) }}</span>
          <span class="vote-status" :class="vote">{{ vote === 'yes' ? 'موافق' : vote === 'no' ? 'مخالف' : 'در انتظار...' }}</span>
        </div>
      </div>

      <div v-if="mySeat && !hasVoted" class="overlay-actions">
        <button class="btn-amber" :disabled="busy" @click="castVote('yes')">موافقم</button>
        <button class="btn-outline" :disabled="busy" @click="castVote('no')">مخالفم</button>
      </div>
      <p v-else-if="mySeat" class="waiting">رأی شما ثبت شد — در انتظار سایرین...</p>

      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.85); display: flex; align-items: center; justify-content: center; z-index: 90; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-amber); border-radius: 16px; padding: 2rem; width: min(90vw, 420px); font-family: var(--font-fa); text-align: center; }
.overlay-title { font-family: var(--font-display); font-size: 1.15rem; color: var(--color-pearl); margin-bottom: 0.4rem; }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.82rem; margin-bottom: 1.25rem; }
.vote-list { display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1.25rem; }
.vote-row { display: flex; justify-content: space-between; border: 1px solid var(--color-current); border-radius: 8px; padding: 0.4rem 0.8rem; font-size: 0.85rem; color: var(--color-pearl); }
.vote-status.yes { color: var(--color-teal); }
.vote-status.no { color: var(--color-amber); }
.overlay-actions { display: flex; gap: 0.75rem; justify-content: center; }
.waiting { color: var(--color-pearl-dim); font-size: 0.85rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.55rem 1.2rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.55rem 1.2rem; cursor: pointer; font-family: var(--font-fa); }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
</style>