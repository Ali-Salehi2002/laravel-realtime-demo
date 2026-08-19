<!-- resources/js/Components/RecruitLordPanel.vue -->
<script setup>
import { computed, ref } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';
import { sortHand, isGroupStart } from '../cardSort';

const props = defineProps({
  lordSlug: { type: String, required: true },
  lordDef: { type: Object, required: true },
  hand: { type: Array, required: true },
  myPearls: { type: Number, required: true },
  armedDiscount: { type: Number, default: 0 },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
  hasMasterOfMagic: { type: Boolean, default: false },
  canChooseAnyRace: { type: Boolean, default: false },
  trustedAlliesCount: { type: Number, default: 0 },
});
const emit = defineEmits(['close', 'show-allies']);

const selectedIds = ref([]);
const affiliateChoice = ref(null);
const error = ref('');
const busy = ref(false);
const sortedHand = computed(() => sortHand(props.hand));

function toggle(cardId) {
  const i = selectedIds.value.indexOf(cardId);
  if (i !== -1) {
    selectedIds.value.splice(i, 1);
    return;
  }

  const card = props.hand.find((candidate) => candidate.id === cardId);
  if (!card || (distinctRaces.value.size >= props.lordDef.required_race_count && !distinctRaces.value.has(card.race))) {
    return;
  }

  selectedIds.value.push(cardId);
}

function formatNumber(value) {
  return Number(value).toLocaleString('en-US');
}

const selectedCards = computed(() => props.hand.filter((c) => selectedIds.value.includes(c.id)));
const distinctRaces = computed(() => new Set(selectedCards.value.map((c) => c.race)));
const totalValue = computed(() => selectedCards.value.reduce((sum, c) => sum + c.value, 0));

const raceCountOk = computed(() => distinctRaces.value.size === props.lordDef.required_race_count);
const isCardDisabled = (card) => (
  !selectedIds.value.includes(card.id)
  && distinctRaces.value.size >= props.lordDef.required_race_count
  && !distinctRaces.value.has(card.race)
);
const mandatoryOk = computed(() => (
  props.canChooseAnyRace || !props.lordDef.mandatory_race || distinctRaces.value.has(props.lordDef.mandatory_race)
));

const effectiveCost = computed(() => Math.max(0, props.lordDef.min_total_value - props.armedDiscount));
const pearlsNeeded = computed(() => Math.max(0, effectiveCost.value - totalValue.value));
const pearlsOk = computed(() => props.myPearls >= pearlsNeeded.value);

// Master of Magic: choose ANY paid card. Otherwise: only matters if 2+ cards are tied for lowest value.
const tiedLowestCards = computed(() => {
  if (!selectedCards.value.length) return [];
  const minVal = Math.min(...selectedCards.value.map((c) => c.value));
  return selectedCards.value.filter((c) => c.value === minVal);
});

function uniqueByRaceValue(cards) {
  const seen = new Set();
  const out = [];
  for (const c of cards) {
    const key = `${c.race}:${c.value}`;
    if (!seen.has(key)) { seen.add(key); out.push(c); }
  }
  return out;
}

const affiliateCandidates = computed(() =>
  uniqueByRaceValue(props.hasMasterOfMagic ? selectedCards.value : tiedLowestCards.value)
);
const needsAffiliateChoice = computed(() => affiliateCandidates.value.length > 1);
const affiliateChoiceValid = computed(() =>
  !needsAffiliateChoice.value || affiliateCandidates.value.some((c) => c.id === affiliateChoice.value)
);

const canRecruit = computed(() => raceCountOk.value && mandatoryOk.value && pearlsOk.value && affiliateChoiceValid.value);

async function confirm() {
  error.value = '';
  busy.value = true;
  try {
    await sendAction(props.roomCode, props.mySeat, 'recruit_lord', {
      lord_slug: props.lordSlug,
      ally_card_ids: selectedIds.value,
      affiliate_card_id: affiliateChoice.value,
    });
    emit('close');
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
      <header class="hiring-header">
        <p class="overlay-title">استخدام {{ lordDef.name_fa }}</p>
        <button
          type="button"
          class="trusted-allies-btn"
          :disabled="busy"
          aria-label="دیدن هم‌پیمانان معتمد من"
          @click="emit('show-allies')"
        >
          <Icon icon="mdi:account-group-outline" />
          <span>هم‌پیمانان معتمد من</span>
          <b>{{ formatNumber(trustedAlliesCount) }}</b>
        </button>
      </header>
      <p class="overlay-sub">
        نیاز: {{ lordDef.required_race_count }} نژاد متفاوت
        <span v-if="lordDef.mandatory_race && !canChooseAnyRace">(شامل {{ lordDef.mandatory_race }})</span>
        <span v-else-if="lordDef.mandatory_race">(دیپلمات: هر نژاد مجاز است)</span>
        — حداقل ارزش {{ effectiveCost }}
        <span v-if="armedDiscount > 0">(شامل {{ armedDiscount }} تخفیف)</span>
      </p>

      <div class="hand-row">
        <div
          v-for="(card, i) in sortedHand" :key="card.id"
          class="pickable"
          :class="{ selected: selectedIds.includes(card.id), disabled: isCardDisabled(card), 'group-start': isGroupStart(sortedHand, i) }"
          :aria-disabled="isCardDisabled(card)"
          @click="toggle(card.id)"
        >
          <GameCard :race="card.race" :value="card.value" type="ally" />
        </div>
      </div>

      <div v-if="needsAffiliateChoice" class="affiliate-picker">
        <p class="mini-label">
          {{ hasMasterOfMagic ? 'ارباب سحر و جادو — کدام کارت هم پیمان معتمد شود؟' : 'چند کارت هم‌ارزش انتخاب شده — کدام را نگه می‌دارید؟' }}
        </p>
        <div class="hand-row">
          <div
            v-for="card in affiliateCandidates" :key="card.id"
            class="pickable" :class="{ selected: affiliateChoice === card.id }"
            @click="affiliateChoice = card.id"
          >
            <GameCard :race="card.race" :value="card.value" type="ally" />
          </div>
        </div>
      </div>

      <div class="status-row">
        <span class="selected-value">مجموع ارزش انتخاب‌شده: <b>{{ formatNumber(totalValue) }}</b></span>
        <span :class="{ ok: raceCountOk }">نژادها: {{ distinctRaces.size }}/{{ lordDef.required_race_count }}</span>
        <span :class="{ ok: mandatoryOk }" v-if="lordDef.mandatory_race">
          {{ canChooseAnyRace ? 'دیپلمات: نژاد آزاد ✓' : `نژاد الزامی: ${mandatoryOk ? '✓' : '✗'}` }}
        </span>
        <span :class="{ ok: pearlsOk }">مروارید لازم: {{ pearlsNeeded }} (دارید: {{ myPearls }})</span>
      </div>

      <div class="overlay-actions">
        <button class="btn-amber" :disabled="busy || !canRecruit" @click="confirm">استخدام</button>
        <button class="btn-outline" :disabled="busy" @click="emit('close')">انصراف</button>
      </div>
      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
/* =========================================================
   OVERLAY
   ========================================================= */

.overlay-backdrop {
  position: fixed;
  inset: 0;
  z-index: 60;

  display: grid;
  place-items: center;

  padding: clamp(0.65rem, 2vw, 1.5rem);

  background:
    radial-gradient(
      circle at 50% 35%,
      color-mix(in srgb, var(--color-teal) 7%, transparent),
      transparent 40%
    ),
    rgba(3, 8, 13, 0.86);

  backdrop-filter: blur(6px);
}

.overlay-panel {
  position: relative;
  width: min(94vw, 760px);
  max-height: min(90vh, 760px);
  max-height: min(90dvh, 760px);
  min-width: 0;
  overflow: hidden;

  display: grid;
  grid-template-rows: auto auto minmax(0, 1fr) auto auto auto;
  gap: 0.75rem;

  padding: clamp(1rem, 2.3vw, 1.6rem);

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 72%,
    var(--color-teal) 28%
  );
  border-radius: 16px;

  background:
    linear-gradient(
      145deg,
      color-mix(in srgb, var(--color-trench) 94%, var(--color-teal) 6%),
      color-mix(in srgb, var(--color-abyss) 88%, var(--color-trench))
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.04),
    0 24px 70px rgba(0, 0, 0, 0.52),
    0 0 30px color-mix(
      in srgb,
      var(--color-teal) 8%,
      transparent
    );

  font-family: var(--font-fa);
  text-align: center;
}

/* =========================================================
   HEADER
   ========================================================= */

.hiring-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.overlay-title {
  margin: 0;

  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: clamp(1rem, 2vw, 1.25rem);
  font-weight: 700;
}

.overlay-title::after {
  content: "";
  display: block;

  width: 42px;
  height: 2px;

  margin: 0.45rem auto 0;

  border-radius: 999px;

  background: linear-gradient(
    90deg,
    transparent,
    var(--color-teal),
    transparent
  );
}

.trusted-allies-btn {
  min-height: 34px;
  flex: 0 0 auto;

  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.38rem;

  padding: 0.35rem 0.55rem;

  border: 1px solid color-mix(in srgb, var(--color-teal) 48%, var(--color-current));
  border-radius: 8px;

  background: color-mix(in srgb, var(--color-teal) 7%, transparent);
  color: var(--color-teal);
  font-family: var(--font-fa);
  font-size: 0.7rem;

  cursor: pointer;

  transition: transform 150ms ease, border-color 150ms ease, background 150ms ease, box-shadow 150ms ease;
}

.trusted-allies-btn svg {
  width: 16px;
  height: 16px;
}

.trusted-allies-btn b {
  min-width: 20px;
  height: 20px;
  display: grid;
  place-items: center;

  border-radius: 999px;
  background: color-mix(in srgb, var(--color-teal) 16%, transparent);
  color: var(--color-pearl);
  font: 700 0.63rem var(--font-mono);
}

.trusted-allies-btn:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--color-teal);
  background: color-mix(in srgb, var(--color-teal) 13%, transparent);
  box-shadow: 0 6px 15px color-mix(in srgb, var(--color-teal) 12%, transparent);
}

.trusted-allies-btn:disabled {
  opacity: 0.45;
  cursor: wait;
}

.overlay-sub {
  margin: 0;

  color: var(--color-pearl-dim);
  font-size: clamp(0.7rem, 1.25vw, 0.82rem);
  line-height: 1.8;
}

/* =========================================================
   CARD SELECTION AREA
   ========================================================= */

.hand-row {
  min-width: 0;
  min-height: 0;
  overflow-x: auto;
  overflow-y: hidden;

  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.5rem;

  padding: 0.55rem 0.4rem 0.75rem;
  margin: 0;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 76%,
    transparent
  );
  border-radius: 11px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 60%,
    transparent
  );

  scrollbar-width: thin;
  scrollbar-color:
    var(--color-current)
    transparent;
}

.hand-row::-webkit-scrollbar {
  height: 6px;
}

.hand-row::-webkit-scrollbar-track {
  background: transparent;
}

.hand-row::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.pickable {
  position: relative;
  flex: 0 0 clamp(68px, 10vw, 92px);

  width: clamp(68px, 10vw, 92px);
  aspect-ratio: 92 / 128;

  padding: 3px;

  border: 1px solid transparent;
  border-radius: 11px;

  cursor: pointer;

  transition:
    transform 150ms ease,
    border-color 150ms ease,
    box-shadow 150ms ease,
    filter 150ms ease,
    background 150ms ease;
}

.pickable :deep(.game-card) {
  width: 100% !important;
  height: 100% !important;
  max-width: 100%;
  max-height: 100%;
}

.pickable:hover:not(.selected) {
  z-index: 3;
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--color-amber) 68%, transparent);
  background: rgba(217, 168, 78, 0.035);
  box-shadow: 0 0 0 1px rgba(217, 168, 78, 0.16), 0 7px 16px rgba(0, 0, 0, 0.3);
}

.pickable.disabled {
  opacity: 0.35;
  cursor: not-allowed;
  filter: grayscale(0.55);
}

.pickable.disabled:hover {
  z-index: auto;
  transform: none;
  border-color: transparent;
  background: transparent;
  box-shadow: none;
}

.pickable.selected {
  transform: none;
  border-color: var(--color-amber);
  background: rgba(217, 168, 78, 0.07);
  box-shadow: 0 0 0 2px rgba(217, 168, 78, 0.24), 0 7px 16px rgba(0, 0, 0, 0.3);
}

.pickable.selected::after {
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

  background: var(--color-amber);
  color: var(--color-abyss);

  font-family: var(--font-mono);
  font-size: 0.75rem;
  font-weight: 900;
}

.pickable.group-start {
  margin-inline-start: 0.65rem;
}

.pickable.group-start::before {
  content: "";

  position: absolute;
  top: 10%;
  bottom: 10%;
  inset-inline-start: -0.62rem;

  width: 1px;

  background: linear-gradient(
    transparent,
    var(--color-current),
    transparent
  );
}

/* =========================================================
   AFFILIATE SELECTION
   ========================================================= */

.affiliate-picker {
  min-width: 0;
  overflow: hidden;

  padding: 0.7rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 28%,
    var(--color-current)
  );
  border-radius: 11px;

  background: color-mix(
    in srgb,
    var(--color-amber) 5%,
    transparent
  );
}

.affiliate-picker .hand-row {
  max-height: 150px;

  border-color: color-mix(
    in srgb,
    var(--color-amber) 20%,
    var(--color-current)
  );
}

.mini-label {
  margin: 0 0 0.5rem;

  color: var(--color-amber);
  font-size: 0.76rem;
  line-height: 1.7;
}

/* =========================================================
   REQUIREMENT STATUS
   ========================================================= */

.status-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  flex-wrap: wrap;

  margin: 0;
}

.status-row span {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;

  padding: 0.27rem 0.55rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 35%,
    var(--color-current)
  );
  border-radius: 999px;

  background: color-mix(
    in srgb,
    var(--color-amber) 6%,
    transparent
  );

  color: var(--color-amber);
  font-size: clamp(0.64rem, 1.1vw, 0.74rem);
  white-space: nowrap;
}

.status-row span::before {
  content: "×";

  width: 15px;
  height: 15px;

  display: grid;
  place-items: center;

  border-radius: 50%;

  background: color-mix(
    in srgb,
    var(--color-amber) 17%,
    transparent
  );

  font-family: var(--font-mono);
  font-size: 0.65rem;
}

.status-row .selected-value {
  border-color: color-mix(in srgb, var(--color-pearl-dim) 38%, var(--color-current));
  background: color-mix(in srgb, var(--color-pearl) 5%, transparent);
  color: var(--color-pearl-dim);
}

.status-row .selected-value::before {
  content: "∑";
  background: color-mix(in srgb, var(--color-amber) 15%, transparent);
  color: var(--color-amber);
}

.status-row .selected-value b {
  color: var(--color-pearl);
  font: 700 0.72rem var(--font-mono);
}

.status-row .ok {
  border-color: color-mix(
    in srgb,
    var(--color-teal) 40%,
    var(--color-current)
  );

  background: color-mix(
    in srgb,
    var(--color-teal) 7%,
    transparent
  );

  color: var(--color-teal);
}

.status-row .ok::before {
  content: "✓";

  background: color-mix(
    in srgb,
    var(--color-teal) 17%,
    transparent
  );
}

/* =========================================================
   ACTIONS
   ========================================================= */

.overlay-actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
}

.btn-amber,
.btn-outline {
  min-width: 105px;
  min-height: 38px;

  display: inline-flex;
  align-items: center;
  justify-content: center;

  padding: 0.45rem 1rem;

  border-radius: 8px;

  font-family: var(--font-fa);
  font-size: 0.78rem;
  font-weight: 600;

  cursor: pointer;

  transition:
    transform 150ms ease,
    filter 150ms ease,
    background 150ms ease,
    border-color 150ms ease,
    box-shadow 150ms ease;
}

.btn-amber {
  border: 1px solid var(--color-amber);

  background: var(--color-amber);
  color: var(--color-abyss);

  box-shadow: 0 5px 14px color-mix(
    in srgb,
    var(--color-amber) 18%,
    transparent
  );
}

.btn-amber:hover:not(:disabled) {
  transform: translateY(-2px);
  filter: brightness(1.08);

  box-shadow: 0 8px 20px color-mix(
    in srgb,
    var(--color-amber) 25%,
    transparent
  );
}

.btn-amber:disabled {
  opacity: 0.32;
  cursor: not-allowed;
  box-shadow: none;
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

.btn-outline:hover:not(:disabled) {
  transform: translateY(-2px);

  background: color-mix(
    in srgb,
    var(--color-teal) 11%,
    transparent
  );

  box-shadow: 0 7px 16px color-mix(
    in srgb,
    var(--color-teal) 13%,
    transparent
  );
}

.btn-outline:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}

/* =========================================================
   ERROR
   ========================================================= */

.overlay-error {
  margin: 0;

  padding: 0.42rem 0.7rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 35%,
    transparent
  );
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-amber) 6%,
    transparent
  );

  color: var(--color-amber);
  font-size: 0.74rem;
}

/* =========================================================
   RESPONSIVE
   ========================================================= */

@media (max-width: 640px) {
  .overlay-backdrop {
    align-items: end;
    padding: 0;
  }

  .overlay-panel {
    width: 100%;
    max-height: 94dvh;

    gap: 0.6rem;
    padding: 0.9rem;

    border-right: none;
    border-bottom: none;
    border-left: none;
    border-radius: 16px 16px 0 0;
  }

  .pickable {
    flex-basis: 70px;
    width: 70px;
  }

  .hiring-header {
    align-items: stretch;
    flex-direction: column;
  }

  .trusted-allies-btn {
    width: 100%;
  }

  .status-row {
    justify-content: flex-start;
  }

  .overlay-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }

  .btn-amber,
  .btn-outline {
    width: 100%;
    min-width: 0;
  }
}

@media (max-height: 700px) {
  .overlay-panel {
    max-height: 96dvh;
    gap: 0.5rem;
    padding: 0.8rem 1rem;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
  }

  .overlay-title::after {
    margin-top: 0.25rem;
  }

  .overlay-sub {
    line-height: 1.5;
  }

  .hand-row {
    min-height: 92px;
    padding-block: 0.35rem 0.55rem;
  }

  .pickable {
    flex-basis: 72px;
    width: 72px;
  }

  .affiliate-picker {
    padding: 0.5rem;
  }

  .btn-amber,
  .btn-outline {
    min-height: 34px;
  }
}

/* Board 2.0 */
.overlay-backdrop { background:rgba(0,7,11,.84); backdrop-filter:blur(12px); }
.overlay-panel { border-color:rgba(77,229,208,.5); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),radial-gradient(circle at 50% 0%,rgba(77,229,208,.07),transparent 38%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.68),inset 0 1px rgba(255,255,255,.04); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.affiliate-picker,.status-row { border-color:rgba(70,128,132,.3); background:rgba(1,10,14,.46); }
.pickable.selected { border-color:var(--color-amber); background:rgba(217,168,78,.07); box-shadow:0 0 14px rgba(217,168,78,.14); }
.btn-amber { background:linear-gradient(135deg,#edc96f,#b97b2f); box-shadow:0 8px 20px rgba(185,123,47,.18); }
.btn-outline { background:rgba(77,229,208,.045); }
</style>
