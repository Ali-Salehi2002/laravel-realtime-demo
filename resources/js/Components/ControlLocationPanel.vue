<script setup>
import { computed, ref } from 'vue';
import LordCard from './LordCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
});
const emit = defineEmits(['zoom-location']);

const error = ref('');
const busy = ref(false);
const selectedLocationSlug = ref(null);
const selectedLordIds = ref([]);
const drawCount = ref(4);

const mySeatPublic = computed(() => props.state.seats_public.find((s) => s.seat_index === props.mySeat.seatIndex));
const drawUsed = computed(() => props.state.turn.location_draw_used ?? false);
const availableLocations = computed(() => props.state.board.available_locations || []);

const plan = computed(() => {
  const sp = mySeatPublic.value;
  const freeKeysToSpend = Math.min(sp.free_keys, 3);
  const remaining = 3 - freeKeysToSpend;
  const freeLords = sp.recruited_lords.filter((rl) => rl.status === 'free' && (props.lordDefs[rl.lord_slug]?.key_count ?? 0) > 0);
  const eligibleLords = Object.fromEntries(freeLords.map((rl) => [rl.instance_id, props.lordDefs[rl.lord_slug].key_count]));
  const totalLordKeys = Object.values(eligibleLords).reduce((a, b) => a + b, 0);

  if (remaining <= 0) return { freeKeysToSpend, needsChoice: false, remaining: 0, forcedIds: [], eligibleLords: {} };
  if (totalLordKeys <= remaining) return { freeKeysToSpend, needsChoice: false, remaining, forcedIds: Object.keys(eligibleLords), eligibleLords: {} };
  return { freeKeysToSpend, needsChoice: true, remaining, forcedIds: [], eligibleLords };
});

const selectedKeySum = computed(() => selectedLordIds.value.reduce((sum, id) => sum + plan.value.eligibleLords[id], 0));
const canConfirmKeys = computed(() => !plan.value.needsChoice || selectedKeySum.value >= plan.value.remaining);

function toggleLord(id) {
  const i = selectedLordIds.value.indexOf(id);
  if (i === -1) selectedLordIds.value.push(id);
  else selectedLordIds.value.splice(i, 1);
}
function lordSlugFor(id) {
  return mySeatPublic.value.recruited_lords.find((rl) => rl.instance_id === id)?.lord_slug;
}

async function drawTiles() {
  error.value = ''; busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, 'control_location_draw', { draw_count: drawCount.value }); }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}

async function confirmTake() {
  error.value = ''; busy.value = true;
  try {
    const input = { location_slug: selectedLocationSlug.value };
    if (plan.value.needsChoice) input.cover_lord_instance_ids = selectedLordIds.value;
    await sendAction(props.roomCode, props.mySeat, 'control_location', input);
  } catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <p class="overlay-title">کنترل منطقه</p>

      <p class="mini-label">یکی از کاشی‌های روی‌میز را انتخاب کنید:</p>
      <div class="loc-row">
        <div
          v-for="slug in availableLocations" :key="slug"
          class="loc-pick" :class="{ selected: selectedLocationSlug === slug }"
          @click="selectedLocationSlug = slug"
        >
          <span class="loc-name">{{ locationDefs[slug]?.name_fa || slug }}</span>
          <button class="info-btn" @click.stop="emit('zoom-location', slug)">؟</button>
        </div>
        <p v-if="!availableLocations.length" class="empty-note">در حال حاضر هیچ کاشی روی‌میز نیست</p>
      </div>

      <div v-if="!drawUsed" class="draw-block">
        <p class="mini-label">یا به‌جای آن، کاشی‌های جدید کشف کنید:</p>
        <div class="draw-row">
          <select v-model.number="drawCount">
            <option v-for="n in [1, 2, 3, 4]" :key="n" :value="n">{{ n }}</option>
          </select>
          <button class="btn-outline small" :disabled="busy" @click="drawTiles">کشف کن</button>
        </div>
      </div>

      <template v-if="selectedLocationSlug">
        <template v-if="!plan.needsChoice && plan.forcedIds.length">
          <p class="mini-label">این لردها زیر منطقه پوشیده می‌شوند — چاره‌ای نیست:</p>
          <div class="lord-row">
            <LordCard v-for="id in plan.forcedIds" :key="id" v-bind="lordDefs[lordSlugFor(id)] || {}" />
          </div>
        </template>
        <template v-else-if="!plan.needsChoice">
          <p class="mini-label">این منطقه بدون پوشاندن هیچ لردی گرفته می‌شود</p>
        </template>
        <template v-else>
          <p class="mini-label">
            {{ plan.remaining }} کلید دیگر لازم است — لردهایی برای پوشاندن انتخاب کنید
            (انتخاب فعلی: {{ selectedKeySum }} کلید)
          </p>
          <div class="lord-row">
            <div v-for="(kc, id) in plan.eligibleLords" :key="id" class="pickable" :class="{ selected: selectedLordIds.includes(id) }" @click="toggleLord(id)">
              <LordCard v-bind="lordDefs[lordSlugFor(id)] || {}" />
            </div>
          </div>
          <p class="warning-note">لردهای انتخابی قدرت خود را برای همیشه از دست می‌دهند</p>
        </template>

        <button class="btn-amber" :disabled="busy || !canConfirmKeys" @click="confirmTake">تأیید</button>
      </template>

      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.8); display: flex; align-items: center; justify-content: center; z-index: 55; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2rem; width: min(92vw, 600px); font-family: var(--font-fa); text-align: center; max-height: 85vh; overflow-y: auto; }
.overlay-title { font-family: var(--font-display); font-size: 1.2rem; color: var(--color-pearl); margin-bottom: 1rem; }
.mini-label { color: var(--color-pearl-dim); font-size: 0.8rem; margin-bottom: 0.6rem; }
.loc-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1rem; }
.loc-pick { display: flex; align-items: center; gap: 0.4rem; border: 1.5px solid var(--color-current); border-radius: 8px; padding: 0.5rem 0.9rem; cursor: pointer; }
.loc-pick.selected { border-color: var(--color-teal); box-shadow: 0 0 8px rgba(53, 216, 196, 0.3); }
.loc-name { font-family: var(--font-fa); font-size: 0.85rem; color: var(--color-pearl); }
.info-btn { background: transparent; border: 1px solid var(--color-pearl-dim); color: var(--color-pearl-dim); border-radius: 50%; width: 18px; height: 18px; font-size: 0.7rem; cursor: pointer; line-height: 1; }
.empty-note { color: var(--color-pearl-dim); font-size: 0.8rem; }
.draw-block { margin-bottom: 1rem; padding-top: 0.5rem; border-top: 1px dashed var(--color-current); }
.draw-row { display: flex; gap: 0.5rem; justify-content: center; align-items: center; }
.draw-row select { background: var(--color-abyss); border: 1px solid var(--color-current); color: var(--color-pearl); border-radius: 6px; padding: 0.3rem 0.5rem; font-family: var(--font-mono); }
.lord-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 0.5rem; }
.pickable { cursor: pointer; border-radius: 10px; padding: 3px; }
.pickable.selected { box-shadow: 0 0 0 2px var(--color-teal); }
.warning-note { color: var(--color-amber); font-size: 0.75rem; margin-bottom: 1rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.55rem 1.2rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); margin-top: 0.5rem; }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline.small { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 6px; padding: 0.3rem 0.7rem; font-size: 0.8rem; cursor: pointer; font-family: var(--font-fa); }
.btn-outline.small:disabled { opacity: 0.4; cursor: not-allowed; }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
</style>