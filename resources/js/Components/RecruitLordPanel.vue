<!-- resources/js/Components/RecruitLordPanel.vue -->
<script setup>
import { computed, ref } from 'vue';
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
});
const emit = defineEmits(['close']);

const selectedIds = ref([]);
const affiliateChoice = ref(null);
const error = ref('');
const busy = ref(false);
const sortedHand = computed(() => sortHand(props.hand));

function toggle(cardId) {
  const i = selectedIds.value.indexOf(cardId);
  if (i === -1) selectedIds.value.push(cardId);
  else selectedIds.value.splice(i, 1);
}

const selectedCards = computed(() => props.hand.filter((c) => selectedIds.value.includes(c.id)));
const distinctRaces = computed(() => new Set(selectedCards.value.map((c) => c.race)));
const totalValue = computed(() => selectedCards.value.reduce((sum, c) => sum + c.value, 0));

const raceCountOk = computed(() => distinctRaces.value.size >= props.lordDef.required_race_count);
const mandatoryOk = computed(() => !props.lordDef.mandatory_race || distinctRaces.value.has(props.lordDef.mandatory_race));

const effectiveCost = computed(() => Math.max(0, props.lordDef.min_total_value - props.armedDiscount));
const pearlsNeeded = computed(() => Math.max(0, effectiveCost.value - totalValue.value));
const pearlsOk = computed(() => props.myPearls >= pearlsNeeded.value);

// Master of Magic: choose ANY paid card. Otherwise: only matters if 2+ cards are tied for lowest value.
const tiedLowestCards = computed(() => {
  if (!selectedCards.value.length) return [];
  const minVal = Math.min(...selectedCards.value.map((c) => c.value));
  return selectedCards.value.filter((c) => c.value === minVal);
});
const needsAffiliateChoice = computed(() =>
  props.hasMasterOfMagic ? selectedCards.value.length > 1 : tiedLowestCards.value.length > 1
);
const affiliateCandidates = computed(() => (props.hasMasterOfMagic ? selectedCards.value : tiedLowestCards.value));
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
      <p class="overlay-title">استخدام {{ lordDef.name_fa }}</p>
      <p class="overlay-sub">
        نیاز: {{ lordDef.required_race_count }} نژاد متفاوت
        <span v-if="lordDef.mandatory_race">(شامل {{ lordDef.mandatory_race }})</span>
        — حداقل ارزش {{ effectiveCost }}
        <span v-if="armedDiscount > 0">(شامل {{ armedDiscount }} تخفیف)</span>
      </p>

      <div class="hand-row">
        <div
          v-for="(card, i) in sortedHand" :key="card.id"
          class="pickable" :class="{ selected: selectedIds.includes(card.id), 'group-start': isGroupStart(sortedHand, i) }"
          @click="toggle(card.id)"
        >
          <GameCard :race="card.race" :value="card.value" type="ally" />
        </div>
      </div>

      <div v-if="needsAffiliateChoice" class="affiliate-picker">
        <p class="mini-label">
          {{ hasMasterOfMagic ? 'ارباب سحر و جادو — کدام کارت وابسته شود؟' : 'چند کارت هم‌ارزش انتخاب شده — کدام را نگه می‌دارید؟' }}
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
        <span :class="{ ok: raceCountOk }">نژادها: {{ distinctRaces.size }}/{{ lordDef.required_race_count }}</span>
        <span :class="{ ok: mandatoryOk }" v-if="lordDef.mandatory_race">نژاد الزامی: {{ mandatoryOk ? '✓' : '✗' }}</span>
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
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5,10,15,0.8); display: flex; align-items: center; justify-content: center; z-index: 60; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2rem; width: min(92vw, 640px); font-family: var(--font-fa); text-align: center; max-height: 85vh; overflow-y: auto; }
.overlay-title { font-family: var(--font-display); font-size: 1.2rem; color: var(--color-pearl); margin-bottom: 0.4rem; }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.82rem; margin-bottom: 1rem; }
.hand-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1rem; }
.pickable { cursor: pointer; border-radius: 10px; padding: 3px; transition: box-shadow 0.15s ease; }
.pickable.selected { box-shadow: 0 0 0 2px var(--color-teal); }
.affiliate-picker { border-top: 1px dashed var(--color-current); padding-top: 0.75rem; margin-bottom: 1rem; }
.mini-label { font-size: 0.8rem; color: var(--color-amber); margin-bottom: 0.5rem; }
.status-row { display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; font-size: 0.78rem; color: var(--color-amber); margin-bottom: 1rem; }
.status-row .ok { color: var(--color-teal); }
.overlay-actions { display: flex; gap: 0.75rem; justify-content: center; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.55rem 1.2rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.55rem 1.2rem; cursor: pointer; font-family: var(--font-fa); }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
.pickable.group-start { margin-inline-start: 10px; }
</style>