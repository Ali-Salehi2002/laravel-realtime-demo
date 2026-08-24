<script setup>
import { computed, ref } from 'vue';
import { Icon } from '@iconify/vue';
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
      <span class="undo-mark"><Icon icon="mdi:undo-variant" /></span>
      <p class="overlay-title">درخواست بازگشت آخرین حرکت</p>
      <p class="overlay-sub">پیشنهاد‌دهنده: {{ seatLabel(undoRequest.proposed_by_seat) }}</p>
      <p v-if="undoRequest.steps_available > 1" class="history-note">
        {{ undoRequest.steps_available - 1 }} حرکت قدیمی‌تر نیز پس از این بازگشت قابل بازگشت می‌ماند.
      </p>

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
.overlay-backdrop { position:fixed; inset:0; padding:16px; background:rgba(0,7,11,.86); backdrop-filter:blur(12px); display:flex; align-items:center; justify-content:center; z-index:300; }
.overlay-panel { position:relative; width:min(90vw,430px); max-height:calc(100dvh - 32px); overflow-y:auto; overscroll-behavior:contain; padding:2rem; border:1px solid rgba(217,168,78,.56); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); font-family:var(--font-fa); text-align:center; box-shadow:0 30px 90px rgba(0,0,0,.68); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.undo-mark { width:44px; height:44px; display:grid; place-items:center; margin:0 auto .7rem; border:1px solid rgba(217,168,78,.38); border-radius:50%; background:rgba(217,168,78,.07); color:var(--color-amber-bright); }
.undo-mark svg { width:23px; height:23px; }
.overlay-title { font-family: var(--font-display); font-size: 1.15rem; color: var(--color-pearl); margin-bottom: 0.4rem; }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.82rem; margin-bottom: 1.25rem; }
.vote-list { display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1.25rem; }
.vote-row { display:flex; justify-content:space-between; border:1px solid rgba(70,128,132,.3); border-radius:7px; padding:.48rem .8rem; background:rgba(1,10,14,.46); font-size:.85rem; color:var(--color-pearl); }
.vote-status.yes { color: var(--color-teal); }
.vote-status.no { color: var(--color-amber); }
.overlay-actions { display: flex; gap: 0.75rem; justify-content: center; }
.waiting { color: var(--color-pearl-dim); font-size: 0.85rem; }
.history-note { margin:-.35rem 0 .85rem; color:#79a8a5; font-size:.72rem; }
.btn-amber { background:linear-gradient(135deg,#edc96f,#b97b2f); color:var(--color-abyss); border:1px solid #e6bd63; border-radius:7px; padding:.55rem 1.2rem; font-weight:600; cursor:pointer; font-family:var(--font-fa); box-shadow:0 8px 20px rgba(185,123,47,.18); }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline { background:rgba(77,229,208,.045); color:var(--color-teal); border:1px solid rgba(77,229,208,.62); border-radius:7px; padding:.55rem 1.2rem; cursor:pointer; font-family:var(--font-fa); }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
@media (max-height:600px) {
  .overlay-backdrop { padding:8px; }
  .overlay-panel { max-height:calc(100dvh - 16px); padding:.9rem; }
  .undo-mark { width:38px; height:38px; margin-bottom:.4rem; }
  .overlay-sub { margin-bottom:.7rem; }
  .vote-list { gap:.35rem; margin-bottom:.7rem; }
}
</style>
