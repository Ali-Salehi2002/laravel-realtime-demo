<!-- resources/js/Components/ControlLocationPanel.vue -->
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
const selectedIds = ref([]);

const mySeatPublic = computed(() => props.state.seats_public.find((s) => s.seat_index === props.mySeat.seatIndex));

const plan = computed(() => {
  const sp = mySeatPublic.value;
  const freeKeysToSpend = Math.min(sp.free_keys, 3);
  const remaining = 3 - freeKeysToSpend;
  const freeLords = sp.recruited_lords.filter((rl) => rl.status === 'free' && (props.lordDefs[rl.lord_slug]?.key_count ?? 0) > 0);
  const eligible = Object.fromEntries(freeLords.map((rl) => [rl.instance_id, props.lordDefs[rl.lord_slug].key_count]));
  const totalLordKeys = Object.values(eligible).reduce((a, b) => a + b, 0);

  if (remaining <= 0) return { freeKeysToSpend, needsChoice: false, remaining: 0, eligible: {}, forcedIds: [] };
  if (totalLordKeys <= remaining) return { freeKeysToSpend, needsChoice: false, remaining, eligible: {}, forcedIds: Object.keys(eligible) };
  return { freeKeysToSpend, needsChoice: true, remaining, eligible, forcedIds: [] };
});

const selectedSum = computed(() => selectedIds.value.reduce((sum, id) => sum + plan.value.eligible[id], 0));
const canConfirm = computed(() => !plan.value.needsChoice || selectedSum.value >= plan.value.remaining);

function toggle(id) {
  const i = selectedIds.value.indexOf(id);
  if (i === -1) selectedIds.value.push(id);
  else selectedIds.value.splice(i, 1);
}

function lordSlugFor(id) {
  return mySeatPublic.value.recruited_lords.find((rl) => rl.instance_id === id)?.lord_slug;
}

const availableLocation = computed(() => props.state.board.available_locations?.[0] ?? null);

async function confirm() {
  error.value = ''; busy.value = true;
  try {
    const input = plan.value.needsChoice ? { cover_lord_instance_ids: selectedIds.value } : {};
    await sendAction(props.roomCode, props.mySeat, 'control_location', input);
  } catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <p class="overlay-title">کنترل منطقه</p>
      <p class="overlay-sub" v-if="availableLocation">شما در حال گرفتن «{{ availableLocation }}» هستید</p>

      <template v-if="!plan.needsChoice && plan.forcedIds.length">
        <p class="mini-label">این لردها زیر منطقه پوشیده می‌شوند — چاره‌ای نیست:</p>
        <div class="lord-row">
          <LordCard v-for="id in plan.forcedIds" :key="id" v-bind="lordDefs[lordSlugFor(id)] || {}" />
        </div>
      </template>

      <template v-else-if="!plan.needsChoice">
        <p class="mini-label">این منطقه بدون پوشاندن هیچ لردی، فقط با مروارید‌های آزاد گرفته می‌شود</p>
      </template>

      <template v-else>
        <p class="mini-label">
          {{ plan.remaining }} کلید دیگر لازم است — لردهایی برای پوشاندن انتخاب کنید
          (انتخاب فعلی: {{ selectedSum }} کلید)
        </p>
        <div class="lord-row">
          <div v-for="(kc, id) in plan.eligible" :key="id" class="pickable" :class="{ selected: selectedIds.includes(id) }" @click="toggle(id)">
            <LordCard v-bind="lordDefs[lordSlugFor(id)] || {}" />
          </div>
        </div>
        <p class="warning-note">لردهای انتخابی قدرت خود را برای همیشه از دست می‌دهند</p>
      </template>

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