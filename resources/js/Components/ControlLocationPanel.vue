<script setup>
import { computed, ref } from 'vue';
import LordCard from './LordCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
});

const error = ref('');
const busy = ref(false);
const selectedLordId = ref(null);

const myFreeLords = computed(() => {
  const sp = props.state.seats_public.find((s) => s.seat_index === props.mySeat.seatIndex);
  return sp ? sp.recruited_lords.filter((rl) => rl.status === 'free') : [];
});

const hasFreeLords = computed(() => myFreeLords.value.length > 0);
const canConfirm = computed(() => !hasFreeLords.value || selectedLordId.value !== null);

const availableLocation = computed(() => props.state.board.available_locations?.[0] ?? null);

async function confirm() {
  error.value = '';
  busy.value = true;
  try {
    const input = {};
    if (hasFreeLords.value) input.cover_lord_instance_id = selectedLordId.value;
    await sendAction(props.roomCode, props.mySeat, 'control_location', input);
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <p class="overlay-title">کنترل منطقه</p>
      <p class="overlay-sub" v-if="availableLocation">شما در حال گرفتن «{{ availableLocation }}» هستید</p>

      <template v-if="hasFreeLords">
        <p class="mini-label">یکی از لردهای آزاد خود را برای پوشاندن انتخاب کنید:</p>
        <div class="lord-row">
          <div
            v-for="rl in myFreeLords" :key="rl.instance_id"
            class="pickable" :class="{ selected: selectedLordId === rl.instance_id }"
            @click="selectedLordId = rl.instance_id"
          >
            <LordCard v-bind="lordDefs[rl.lord_slug] || { name_fa: rl.lord_slug }" />
          </div>
        </div>
        <p class="warning-note">لرد انتخابی قدرت خود را برای همیشه از دست می‌دهد</p>
      </template>
      <p v-else class="mini-label">شما هیچ لرد آزادی ندارید — این منطقه بدون پوشش گرفته می‌شود</p>

      <button class="btn-amber" :disabled="busy || !canConfirm" @click="confirm">تأیید</button>
      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.8); display: flex; align-items: center; justify-content: center; z-index: 55; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2rem; width: min(92vw, 560px); font-family: var(--font-fa); text-align: center; }
.overlay-title { font-family: var(--font-display); font-size: 1.2rem; color: var(--color-pearl); margin-bottom: 0.4rem; }
.overlay-sub { color: var(--color-teal); font-size: 0.85rem; margin-bottom: 1rem; }
.mini-label { color: var(--color-pearl-dim); font-size: 0.8rem; margin-bottom: 0.6rem; }
.lord-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 0.5rem; }
.pickable { cursor: pointer; border-radius: 10px; padding: 3px; }
.pickable.selected { box-shadow: 0 0 0 2px var(--color-teal); }
.warning-note { color: var(--color-amber); font-size: 0.75rem; margin-bottom: 1rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.55rem 1.2rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); margin-top: 0.5rem; }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
</style>