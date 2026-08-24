<script setup>
import { computed, ref } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from './GameCard.vue';
import { sortHand } from '../cardSort';
import { sendAction } from '../gameActions';

const props = defineProps({
  seatPublic: { type: Object, required: true },
  seatName: { type: String, required: true },
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  roomCode: { type: String, required: true },
});
const emit = defineEmits(['close']);
const sortedAllies = computed(() => sortHand(props.seatPublic.affiliated_allies ?? []));
const busy = ref(false);
const error = ref('');
const donated = ref(false);
const myPublicSeat = computed(() => props.mySeat
  ? props.state.seats_public.find((seat) => seat.seat_index === props.mySeat.seatIndex)
  : null);
const donationUsed = computed(() => (
  props.state.turn.activated_this_turn ?? []
).includes('pearl_donation'));
const showDonation = computed(() => props.state.settings?.enable_pearl_donations === true
  && props.mySeat
  && props.seatPublic.seat_index !== props.mySeat.seatIndex);
const donationWindowOpen = computed(() => props.state.turn.active_seat === props.mySeat?.seatIndex
  && props.state.turn.phase === 'plot_at_court'
  && props.state.pending === null);
const canDonate = computed(() => showDonation.value
  && donationWindowOpen.value
  && !donationUsed.value
  && (myPublicSeat.value?.pearls ?? 0) > 0);
const donationHint = computed(() => {
  if (donated.value || donationUsed.value) return 'شیتیل این نوبت داده شده است.';
  if (!donationWindowOpen.value) return 'فقط پیش از اقدام اصلی در نوبت شما قابل استفاده است.';
  if ((myPublicSeat.value?.pearls ?? 0) < 1) return 'مرواریدی برای شیتیل دادن ندارید.';
  return `یک مروارید به ${props.seatName} بدهید.`;
});

async function donatePearl() {
  if (!canDonate.value || busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    await sendAction(props.roomCode, props.mySeat, 'donate_pearl', {
      target_seat: props.seatPublic.seat_index,
    });
    donated.value = true;
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <p class="overlay-title"><Icon icon="mdi:account-group-outline" /> هم‌پیمانان معتمد — {{ seatName }}</p>
      <div v-if="seatPublic.affiliated_allies.length" class="allies-row">
        <GameCard v-for="(a, i) in sortedAllies" :key="`${a.race}-${a.value}-${i}`" :race="a.race" :value="a.value" type="ally" />
      </div>
      <p v-else class="empty-note"> خالی </p>
      <section v-if="showDonation" class="donation-box">
        <span class="donation-copy">
          <Icon icon="mdi:hand-coin-outline" />
          <span><b>شیتیل</b><small>{{ donationHint }}</small></span>
        </span>
        <button class="donation-btn" type="button" :disabled="busy || !canDonate" @click="donatePearl">
          <i aria-hidden="true" />
          {{ busy ? 'در حال انتقال…' : donated || donationUsed ? 'انجام شد' : 'دادن ۱ مروارید' }}
        </button>
        <p v-if="error" class="donation-error">{{ error }}</p>
      </section>
      <button class="btn-outline" @click="emit('close')"><Icon icon="mdi:close" /> بستن</button>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position:fixed; inset:0; padding:16px; background:rgba(0,7,11,.84); backdrop-filter:blur(12px); display:flex; align-items:center; justify-content:center; z-index:70; }
.overlay-panel { position:relative; width:min(92vw,520px); max-height:calc(100dvh - 32px); overflow-y:auto; overscroll-behavior:contain; padding:1.75rem; border:1px solid rgba(77,229,208,.5); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); font-family:var(--font-fa); text-align:center; box-shadow:0 30px 90px rgba(0,0,0,.68); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.overlay-title { display:flex; align-items:center; justify-content:center; gap:.4rem; font-family:var(--font-display); font-size:1.05rem; color:var(--color-pearl); margin-bottom:1rem; }
.overlay-title svg { color:var(--color-amber); }
.allies-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1.25rem; }
.empty-note { color: var(--color-pearl-dim); font-size: 0.85rem; margin-bottom: 1.25rem; }
.donation-box { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:.75rem; margin:0 0 1rem; padding:.72rem; border:1px solid rgba(217,168,78,.3); border-radius:10px; background:rgba(217,168,78,.055); text-align:right; }
.donation-copy { min-width:0; display:flex; align-items:center; gap:.55rem; color:var(--color-amber); }
.donation-copy > svg { width:22px; height:22px; flex:0 0 auto; }
.donation-copy > span { min-width:0; display:flex; flex-direction:column; gap:.16rem; }
.donation-copy b { color:var(--color-pearl); font-size:.78rem; }
.donation-copy small { color:var(--color-pearl-dim); font-size:.64rem; line-height:1.65; }
.donation-btn { min-height:38px; display:inline-flex; align-items:center; justify-content:center; gap:.35rem; padding:.45rem .7rem; border:1px solid rgba(217,168,78,.62); border-radius:7px; background:rgba(217,168,78,.1); color:var(--color-amber); font-family:var(--font-fa); font-size:.7rem; cursor:pointer; }
.donation-btn i { width:11px; height:11px; border:1px solid rgba(255,255,255,.8); border-radius:50%; background:radial-gradient(circle at 35% 30%,#fff,#d8dbd7 42%,#7c918c); box-shadow:0 0 7px rgba(220,242,236,.35); }
.donation-btn:disabled { opacity:.42; cursor:not-allowed; }
.donation-error { grid-column:1/-1; margin:0; color:#e29a91; font-size:.65rem; }
.btn-outline { display:inline-flex; align-items:center; justify-content:center; gap:.3rem; background:rgba(77,229,208,.045); color:var(--color-teal); border:1px solid rgba(77,229,208,.62); border-radius:7px; padding:.5rem 1.1rem; cursor:pointer; font-family:var(--font-fa); }
@media (max-width:520px) {
  .donation-box { grid-template-columns:1fr; }
  .donation-btn { width:100%; }
}
@media (max-height:600px) {
  .overlay-backdrop { padding:8px; }
  .overlay-panel { max-height:calc(100dvh - 16px); padding:.9rem; }
  .overlay-title { margin-bottom:.65rem; }
  .allies-row { gap:.45rem; margin-bottom:.75rem; }
}
</style>
