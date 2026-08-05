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

const mySeatPublic = computed(() =>
  props.state.seats_public.find(
    (seat) => seat.seat_index === props.mySeat.seatIndex,
  ),
);

const drawUsed = computed(
  () => props.state.turn.location_draw_used ?? false,
);

const availableLocations = computed(
  () => props.state.board.available_locations || [],
);

const plan = computed(() => {
  const seat = mySeatPublic.value;

  if (!seat) {
    return {
      freeKeysToSpend: 0,
      needsChoice: false,
      remaining: 0,
      forcedIds: [],
      eligibleLords: {},
    };
  }

  const freeKeysToSpend = Math.min(seat.free_keys, 3);
  const remaining = 3 - freeKeysToSpend;

  const freeLords = seat.recruited_lords.filter(
    (lord) =>
      lord.status === 'free' &&
      (props.lordDefs[lord.lord_slug]?.key_count ?? 0) > 0,
  );

  const eligibleLords = Object.fromEntries(
    freeLords.map((lord) => [
      lord.instance_id,
      props.lordDefs[lord.lord_slug].key_count,
    ]),
  );

  const totalLordKeys = Object.values(eligibleLords).reduce(
    (sum, keys) => sum + keys,
    0,
  );

  if (remaining <= 0) {
    return {
      freeKeysToSpend,
      needsChoice: false,
      remaining: 0,
      forcedIds: [],
      eligibleLords: {},
    };
  }

  if (totalLordKeys <= remaining) {
    return {
      freeKeysToSpend,
      needsChoice: false,
      remaining,
      forcedIds: Object.keys(eligibleLords),
      eligibleLords: {},
    };
  }

  return {
    freeKeysToSpend,
    needsChoice: true,
    remaining,
    forcedIds: [],
    eligibleLords,
  };
});

const selectedKeySum = computed(() =>
  selectedLordIds.value.reduce(
    (sum, id) => sum + (plan.value.eligibleLords[id] ?? 0),
    0,
  ),
);

const canConfirmKeys = computed(
  () =>
    !plan.value.needsChoice ||
    selectedKeySum.value >= plan.value.remaining,
);

function selectLocation(slug) {
  selectedLocationSlug.value = slug;
  selectedLordIds.value = [];
  error.value = '';
}

function toggleLord(id) {
  const index = selectedLordIds.value.indexOf(id);

  if (index === -1) {
    selectedLordIds.value.push(id);
  } else {
    selectedLordIds.value.splice(index, 1);
  }
}

function lordSlugFor(id) {
  return mySeatPublic.value?.recruited_lords.find(
    (lord) => lord.instance_id === id,
  )?.lord_slug;
}

async function drawTiles() {
  error.value = '';
  busy.value = true;

  try {
    await sendAction(
      props.roomCode,
      props.mySeat,
      'control_location_draw',
      {
        draw_count: drawCount.value,
      },
    );
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}

async function confirmTake() {
  if (!selectedLocationSlug.value) return;

  error.value = '';
  busy.value = true;

  try {
    const input = {
      location_slug: selectedLocationSlug.value,
    };

    if (plan.value.needsChoice) {
      input.cover_lord_instance_ids = selectedLordIds.value;
    }

    await sendAction(
      props.roomCode,
      props.mySeat,
      'control_location',
      input,
    );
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
      <header class="overlay-header">
        <div>
          <p class="overlay-kicker">مرحله اجباری</p>
          <h2 class="overlay-title">کنترل منطقه</h2>
        </div>

        <div class="key-summary">
          <span>کلید آزاد</span>
          <strong>{{ mySeatPublic?.free_keys ?? 0 }}</strong>
        </div>
      </header>

      <section class="panel-section">
        <p class="section-label">
          یکی از کاشی‌های روی میز را انتخاب کنید
        </p>

        <div class="loc-row">
          <div
            v-for="slug in availableLocations"
            :key="slug"
            class="loc-pick"
            :class="{
              selected: selectedLocationSlug === slug,
            }"
            @click="selectLocation(slug)"
          >
            <span class="loc-name">
              {{ locationDefs[slug]?.name_fa || slug }}
            </span>

            <button
              class="info-btn"
              type="button"
              title="مشاهده منطقه"
              @click.stop="emit('zoom-location', slug)"
            >
              ؟
            </button>
          </div>

          <p
            v-if="!availableLocations.length"
            class="empty-note"
          >
            در حال حاضر هیچ کاشی روی میز نیست
          </p>
        </div>
      </section>

      <section v-if="!drawUsed" class="draw-block">
        <div>
          <p class="section-label">
            کشف کاشی‌های جدید
          </p>

          <p class="section-help">
            می‌توانید به‌جای یکی از مناطق فعلی، مناطق جدیدی بکشید.
          </p>
        </div>

        <div class="draw-row">
          <label class="draw-select">
            <span>تعداد</span>

            <select v-model.number="drawCount">
              <option
                v-for="n in [1, 2, 3, 4]"
                :key="n"
                :value="n"
              >
                {{ n }}
              </option>
            </select>
          </label>

          <button
            class="btn-outline"
            :disabled="busy"
            @click="drawTiles"
          >
            کشف کن
          </button>
        </div>
      </section>

      <section
        v-if="selectedLocationSlug"
        class="payment-section"
      >
        <div class="payment-heading">
          <div>
            <p class="section-label">
              پرداخت کلیدهای منطقه
            </p>

            <p class="section-help">
              سه کلید برای کنترل این منطقه لازم است.
            </p>
          </div>

          <div class="key-progress">
            <span>کلید انتخاب‌شده</span>

            <strong>
              {{
                Math.min(
                  3,
                  plan.freeKeysToSpend + selectedKeySum,
                )
              }}/۳
            </strong>
          </div>
        </div>

        <template
          v-if="
            !plan.needsChoice &&
            plan.forcedIds.length
          "
        >
          <p class="notice amber">
            این لردها به‌صورت اجباری زیر منطقه پوشیده می‌شوند.
          </p>

          <div class="lord-row">
            <div
              v-for="id in plan.forcedIds"
              :key="id"
              class="lord-card-wrap forced"
            >
              <LordCard
                v-bind="
                  lordDefs[lordSlugFor(id)] || {}
                "
              />
            </div>
          </div>
        </template>

        <template v-else-if="!plan.needsChoice">
          <p class="notice teal">
            این منطقه بدون پوشاندن هیچ لردی کنترل می‌شود.
          </p>
        </template>

        <template v-else>
          <p class="notice amber">
            {{ plan.remaining }} کلید دیگر لازم است.
            لردهایی را که باید پوشیده شوند انتخاب کنید.
          </p>

          <div class="lord-row selectable-row">
            <button
              v-for="(keyCount, id) in plan.eligibleLords"
              :key="id"
              class="lord-card-wrap pickable"
              :class="{
                selected: selectedLordIds.includes(id),
              }"
              type="button"
              @click="toggleLord(id)"
            >
              <LordCard
                v-bind="
                  lordDefs[lordSlugFor(id)] || {}
                "
              />

              <span class="lord-key-count">
                {{ keyCount }}
              </span>
            </button>
          </div>

          <p class="warning-note">
            لردهای انتخابی قدرت خود را برای همیشه از دست می‌دهند.
          </p>
        </template>
      </section>

      <footer class="overlay-footer">
        <p v-if="error" class="overlay-error">
          {{ error }}
        </p>

        <button
          v-if="selectedLocationSlug"
          class="btn-amber"
          :disabled="busy || !canConfirmKeys"
          @click="confirmTake"
        >
          تأیید کنترل منطقه
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop {
  position: fixed;
  inset: 0;
  z-index: 55;

  display: grid;
  place-items: center;

  padding: clamp(0.7rem, 2vw, 1.5rem);

  background:
    radial-gradient(
      circle at 50% 30%,
      color-mix(
        in srgb,
        var(--color-teal) 7%,
        transparent
      ),
      transparent 42%
    ),
    rgba(3, 8, 13, 0.87);

  backdrop-filter: blur(6px);
}

.overlay-panel {
  width: min(94vw, 720px);
  max-height: min(92vh, 790px);
  max-height: min(92dvh, 790px);
  min-width: 0;
  overflow-y: auto;

  padding: clamp(1rem, 2.4vw, 1.55rem);

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 72%,
    var(--color-teal) 28%
  );
  border-radius: 16px;

  background:
    linear-gradient(
      145deg,
      color-mix(
        in srgb,
        var(--color-trench) 95%,
        var(--color-teal) 5%
      ),
      color-mix(
        in srgb,
        var(--color-abyss) 90%,
        var(--color-trench)
      )
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.04),
    0 25px 70px rgba(0, 0, 0, 0.55);

  font-family: var(--font-fa);
  scrollbar-width: thin;
  scrollbar-color: var(--color-current) transparent;
}

.overlay-panel::-webkit-scrollbar {
  width: 6px;
}

.overlay-panel::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.overlay-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;

  margin-bottom: 1rem;
}

.overlay-kicker {
  margin: 0 0 0.18rem;

  color: var(--color-amber);
  font-size: 0.67rem;
}

.overlay-title {
  margin: 0;

  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: clamp(1.05rem, 2vw, 1.3rem);
}

.key-summary,
.key-progress {
  flex: 0 0 auto;

  display: flex;
  flex-direction: column;
  align-items: center;

  min-width: 74px;
  padding: 0.42rem 0.65rem;

  border: 1px solid var(--color-current);
  border-radius: 9px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 70%,
    transparent
  );
}

.key-summary span,
.key-progress span {
  color: var(--color-pearl-dim);
  font-size: 0.61rem;
}

.key-summary strong,
.key-progress strong {
  color: var(--color-teal);
  font-family: var(--font-mono);
  font-size: 0.9rem;
}

.panel-section,
.payment-section {
  padding: 0.8rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 78%,
    transparent
  );
  border-radius: 11px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 54%,
    transparent
  );
}

.payment-section {
  margin-top: 0.75rem;
}

.section-label {
  margin: 0 0 0.45rem;

  color: var(--color-pearl);
  font-size: 0.76rem;
  font-weight: 600;
}

.section-help {
  margin: 0;

  color: var(--color-pearl-dim);
  font-size: 0.68rem;
  line-height: 1.7;
}

.loc-row {
  display: grid;
  grid-template-columns: repeat(
    auto-fit,
    minmax(135px, 1fr)
  );
  gap: 0.45rem;
}

.loc-pick {
  min-width: 0;

  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.45rem;

  padding: 0.48rem 0.58rem;

  border: 1px solid var(--color-current);
  border-radius: 8px;

  background: color-mix(
    in srgb,
    var(--color-trench) 48%,
    transparent
  );

  cursor: pointer;

  transition:
    border-color 150ms ease,
    background 150ms ease,
    transform 150ms ease,
    box-shadow 150ms ease;
}

.loc-pick:hover {
  border-color: color-mix(
    in srgb,
    var(--color-teal) 60%,
    var(--color-current)
  );

  background: color-mix(
    in srgb,
    var(--color-teal) 7%,
    var(--color-trench)
  );

  transform: translateY(-1px);
}

.loc-pick.selected {
  border-color: var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 11%,
    var(--color-trench)
  );

  box-shadow:
    0 0 0 2px color-mix(
      in srgb,
      var(--color-teal) 20%,
      transparent
    ),
    0 7px 16px rgba(0, 0, 0, 0.22);
}

.loc-name {
  overflow: hidden;

  color: var(--color-pearl);
  font-size: 0.74rem;

  text-overflow: ellipsis;
  white-space: nowrap;
}

.info-btn {
  width: 23px;
  height: 23px;
  flex: 0 0 auto;

  display: grid;
  place-items: center;

  padding: 0;

  border: 1px solid var(--color-pearl-dim);
  border-radius: 50%;

  background: transparent;
  color: var(--color-pearl-dim);

  font-family: var(--font-mono);
  font-size: 0.67rem;
  cursor: pointer;
}

.info-btn:hover {
  border-color: var(--color-teal);
  color: var(--color-teal);
}

.draw-block {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;

  margin-top: 0.75rem;
  padding: 0.75rem 0.8rem;

  border: 1px dashed var(--color-current);
  border-radius: 10px;

  background: color-mix(
    in srgb,
    var(--color-trench) 34%,
    transparent
  );
}

.draw-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.draw-select {
  display: flex;
  align-items: center;
  gap: 0.4rem;

  color: var(--color-pearl-dim);
  font-size: 0.67rem;
}

.draw-select select {
  min-width: 52px;
  padding: 0.34rem 0.45rem;

  border: 1px solid var(--color-current);
  border-radius: 7px;

  background: var(--color-abyss);
  color: var(--color-pearl);

  font-family: var(--font-mono);
}

.payment-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;

  margin-bottom: 0.65rem;
}

.notice {
  margin: 0 0 0.65rem;
  padding: 0.42rem 0.58rem;

  border: 1px solid;
  border-radius: 7px;

  font-size: 0.7rem;
  line-height: 1.7;
}

.notice.amber {
  border-color: color-mix(
    in srgb,
    var(--color-amber) 32%,
    transparent
  );

  background: color-mix(
    in srgb,
    var(--color-amber) 6%,
    transparent
  );

  color: var(--color-amber);
}

.notice.teal {
  border-color: color-mix(
    in srgb,
    var(--color-teal) 32%,
    transparent
  );

  background: color-mix(
    in srgb,
    var(--color-teal) 6%,
    transparent
  );

  color: var(--color-teal);
}

.lord-row {
  min-width: 0;
  overflow-x: auto;
  overflow-y: hidden;

  display: flex;
  justify-content: flex-start;
  gap: 0.5rem;

  padding: 0.35rem 0.25rem 0.55rem;

  scrollbar-width: thin;
  scrollbar-color: var(--color-current) transparent;
}

.lord-row::-webkit-scrollbar {
  height: 5px;
}

.lord-row::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.lord-card-wrap {
  position: relative;
  flex: 0 0 88px;

  width: 88px;
  aspect-ratio: 108 / 150;

  padding: 3px;

  border: 1px solid transparent;
  border-radius: 10px;

  background: transparent;
}

.lord-card-wrap :deep(.lord-card) {
  width: 100% !important;
  height: 100% !important;
}

.lord-card-wrap.forced {
  opacity: 0.62;
  filter: grayscale(0.2);
}

.lord-card-wrap.pickable {
  cursor: pointer;

  transition:
    transform 150ms ease,
    border-color 150ms ease,
    box-shadow 150ms ease,
    filter 150ms ease;
}

.lord-card-wrap.pickable:hover {
  border-color: var(--color-teal);
  transform: translateY(-3px);
  filter: brightness(1.06);
}

.lord-card-wrap.pickable.selected {
  border-color: var(--color-teal);
  transform: translateY(-4px);

  box-shadow:
    0 0 0 2px color-mix(
      in srgb,
      var(--color-teal) 35%,
      transparent
    ),
    0 8px 18px rgba(0, 0, 0, 0.3);
}

.lord-card-wrap.pickable.selected::after {
  content: "✓";

  position: absolute;
  top: -7px;
  right: -7px;

  width: 22px;
  height: 22px;

  display: grid;
  place-items: center;

  border: 2px solid var(--color-trench);
  border-radius: 50%;

  background: var(--color-teal);
  color: var(--color-abyss);

  font-family: var(--font-mono);
  font-size: 0.7rem;
  font-weight: 900;
}

.lord-key-count {
  position: absolute;
  right: 5px;
  bottom: 5px;

  min-width: 20px;
  height: 20px;

  display: grid;
  place-items: center;

  border: 1px solid var(--color-teal);
  border-radius: 999px;

  background: rgba(5, 10, 15, 0.88);
  color: var(--color-teal);

  font-family: var(--font-mono);
  font-size: 0.65rem;
}

.warning-note {
  margin: 0.45rem 0 0;

  color: var(--color-amber);
  font-size: 0.68rem;
}

.overlay-footer {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.7rem;

  margin-top: 0.8rem;
}

.btn-amber,
.btn-outline {
  min-height: 36px;
  padding: 0.42rem 0.9rem;

  border-radius: 8px;

  font-family: var(--font-fa);
  font-size: 0.74rem;
  font-weight: 600;

  cursor: pointer;

  transition:
    transform 150ms ease,
    filter 150ms ease,
    background 150ms ease,
    box-shadow 150ms ease;
}

.btn-amber {
  border: 1px solid var(--color-amber);

  background: var(--color-amber);
  color: var(--color-abyss);
}

.btn-outline {
  border: 1px solid var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 3%,
    transparent
  );

  color: var(--color-teal);
}

.btn-amber:hover:not(:disabled),
.btn-outline:hover:not(:disabled) {
  transform: translateY(-1px);
  filter: brightness(1.07);
}

.btn-outline:hover:not(:disabled) {
  background: color-mix(
    in srgb,
    var(--color-teal) 11%,
    transparent
  );
}

.btn-amber:disabled,
.btn-outline:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}

.overlay-error {
  margin: 0;
  margin-inline-end: auto;

  color: var(--color-amber);
  font-size: 0.7rem;
}

.empty-note {
  grid-column: 1 / -1;

  margin: 0.5rem auto;

  color: var(--color-pearl-dim);
  font-size: 0.72rem;
}

@media (max-width: 620px) {
  .overlay-backdrop {
    align-items: end;
    padding: 0;
  }

  .overlay-panel {
    width: 100%;
    max-height: 95dvh;

    padding: 0.9rem;

    border-right: none;
    border-bottom: none;
    border-left: none;
    border-radius: 16px 16px 0 0;
  }

  .draw-block,
  .payment-heading {
    align-items: stretch;
    flex-direction: column;
  }

  .draw-row {
    justify-content: space-between;
  }

  .key-progress {
    flex-direction: row;
    justify-content: space-between;

    width: 100%;
  }

  .overlay-footer {
    align-items: stretch;
    flex-direction: column;
  }

  .btn-amber {
    width: 100%;
  }

  .overlay-error {
    margin-inline-end: 0;
    text-align: center;
  }
}
</style>