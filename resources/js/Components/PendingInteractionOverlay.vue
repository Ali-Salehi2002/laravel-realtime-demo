<!-- resources/js/Components/PendingInteractionOverlay.vue -->
<script setup>
import { computed, ref, watch } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';
import LordCard from './LordCard.vue';
import LocationChoiceGrid from './LocationChoiceGrid.vue';
import LordChoiceGrid from './LordChoiceGrid.vue';

const props = defineProps({
  pending: { type: Object, required: true },
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
  roomCode: { type: String, required: true },
  hand: { type: Array, default: () => [] },
  seatNames: { type: Object, default: () => ({}) },
});
defineEmits(['zoom-lord', 'zoom-location']);
const error = ref('');
const busy = ref(false);
const discardIds = ref([]);
const RACE_NAMES_FA = {
  octopus: 'اختاپوس',
  crab: 'خرچنگ',
  seahorse: 'اسب دریایی',
  jellyfish: 'عروس دریایی',
  nautilus: 'صدف پوش',
};

async function run(action, input) {
  error.value = '';
  busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, action, input); }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}

function toggleDiscard(id) {
  const i = discardIds.value.indexOf(id);
  if (i === -1) discardIds.value.push(id);
  else discardIds.value.splice(i, 1);
}

function lordName(slug) { return props.lordDefs[slug]?.name_fa || slug; }
function locationName(slug) { return props.locationDefs[slug]?.name_fa || slug; }
function seatName(seatIndex) { return props.seatNames?.[seatIndex] || `بازیکن ${formatNumber(seatIndex + 1)}`; }
function raceName(race) { return RACE_NAMES_FA[race] || race; }
function findLord(seatIndex, instanceId) {
  const sp = props.state.seats_public.find((s) => s.seat_index === seatIndex);
  return sp?.recruited_lords.find((rl) => rl.instance_id === instanceId);
}

const isMyRewardChoice = computed(() =>
  props.pending.type === 'monster_reward_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);
const rewardOptions = computed(() => {
  const total = props.pending.type === 'monster_reward_choice'
    ? props.pending.payload.icons
    : 0;

  return Array.from({ length: total + 1 }, (_, numTokens) => ({
    numTokens,
    numPearls: total - numTokens,
  }));
});

function formatNumber(value) {
  return Number(value).toLocaleString('en-US');
}

function rewardOptionLabel(option) {
  const parts = [];
  if (option.numPearls) parts.push(`${formatNumber(option.numPearls)} مروارید`);
  if (option.numTokens) parts.push(`${formatNumber(option.numTokens)} نشان هیولا`);
  return parts.join(' + ');
}

const isMySwapChoice = computed(() =>
  props.pending.type === 'location_swap_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);

// Compatibility for games saved before Black Chimney became an immediate replacement.
// New actions never create this pending state, while an old one resolves without asking.
watch(isMySwapChoice, (shouldResolve) => {
  if (shouldResolve && !busy.value) run('resolve_location_swap', {});
}, { immediate: true });

const isMyAbilityChoice = computed(() =>
  props.pending.type === 'ability_target_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);
const abilityCode = computed(() => props.pending.payload?.ability_code);

const assassinSelections = ref({});
const assassinReady = computed(() =>
  abilityCode.value === 'disable_one_lord_per_opponent' &&
  props.pending.payload.needed.every((n) => assassinSelections.value[n.opponent_seat])
);

const assassinTargetSignature = computed(() => {
  if (abilityCode.value !== 'disable_one_lord_per_opponent') return '';

  return props.pending.payload.needed
    .map((need) => `${need.opponent_seat}:${need.eligible_lord_instance_ids.join(',')}`)
    .join('|');
});

watch(assassinTargetSignature, () => { assassinSelections.value = {}; });

function confirmAssassin() {
  const selections = props.pending.payload.needed.map((n) => ({
    opponent_seat: n.opponent_seat,
    lord_instance_id: assassinSelections.value[n.opponent_seat],
  }));
  run('resolve_ability_target', { selections });
}

const schemerChoice = ref(null);
const traitorOwnChoice = ref(null);
const traitorCourtChoice = ref(null);
const priestOwn = ref(null);
const priestAvailable = ref(null);
const drawnLocationChoice = ref(null);

const traitorOwnLordChoices = computed(() => (
  abilityCode.value === 'replace_own_lord_with_court_choice'
    ? props.pending.payload.eligible_own_lord_instance_ids.map((id) => ({
        id,
        slug: findLord(props.pending.payload.actor_seat, id)?.lord_slug,
      }))
    : []
));

const traitorCourtLordChoices = computed(() => (
  abilityCode.value === 'replace_own_lord_with_court_choice'
    ? props.pending.payload.eligible_court_slugs.map((slug) => ({ id: slug, slug }))
    : []
));

const traitorChoiceSignature = computed(() => (
  abilityCode.value === 'replace_own_lord_with_court_choice'
    ? [
        ...props.pending.payload.eligible_own_lord_instance_ids,
        '|',
        ...props.pending.payload.eligible_court_slugs,
      ].join('|')
    : ''
));

watch(traitorChoiceSignature, () => {
  traitorOwnChoice.value = null;
  traitorCourtChoice.value = null;
});

const priestLocationSignature = computed(() => (
  abilityCode.value === 'swap_own_location_with_available'
    ? [
        ...(props.pending.payload.eligible_own_locations || []),
        '|',
        ...(props.pending.payload.eligible_available_locations || []),
      ].join('|')
    : ''
));

watch(priestLocationSignature, () => {
  priestOwn.value = null;
  priestAvailable.value = null;
});

const drawnLocationSignature = computed(() => (
  abilityCode.value === 'draw_and_take_location'
    ? props.pending.payload.drawn.join('|')
    : ''
));

watch(drawnLocationSignature, () => { drawnLocationChoice.value = null; });

// multi_seat_discard — reset the local selection whenever the queue moves to a different seat.
// Placed LAST, after props/discardIds exist — this exact ordering was the bug.
watch(() => props.pending?.payload?.queue?.[0]?.seat_index, () => { discardIds.value = []; });
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel" :class="{
      'assassin-panel': abilityCode === 'disable_one_lord_per_opponent',
      'location-choice-panel': ['draw_and_take_location', 'swap_own_location_with_available'].includes(abilityCode),
      'lord-choice-panel': abilityCode === 'replace_own_lord_with_court_choice',
    }">
      <template v-if="pending.type === 'monster_reward_choice'">
        <p class="overlay-title">غنیمت هیولا</p>
        <template v-if="isMyRewardChoice">
          <p class="overlay-sub">غنیمت خود را انتخاب کنید</p>
          <div v-if="pending.payload.keys" class="reward-key-notice" role="status">
            <Icon icon="mdi:key-variant" aria-hidden="true" />
            <span>علاوه بر انتخاب زیر، <b>{{ formatNumber(pending.payload.keys) }} کلید</b> نیز دریافت کردید.</span>
          </div>
          <div class="reward-choice-grid">
            <button
              v-for="option in rewardOptions"
              :key="option.numTokens"
              class="reward-choice-btn"
              :disabled="busy"
              @click="run('explore_monster_reward_choice', { num_tokens: option.numTokens })"
            >
              <span class="reward-choice-icons">
                <span v-if="option.numPearls">
                  <i class="reward-choice-pearl" />
                  <b>{{ formatNumber(option.numPearls) }}</b>
                </span>
                <i v-if="option.numPearls && option.numTokens" class="reward-plus">+</i>
                <span v-if="option.numTokens">
                  <Icon class="reward-choice-token" icon="mdi:hexagon-slice-6" />
                  <b>{{ formatNumber(option.numTokens) }}</b>
                </span>
              </span>
              <small>{{ rewardOptionLabel(option) }}</small>
            </button>
          </div>
        </template>
        <p v-else class="waiting">در انتظار انتخاب {{ seatName(pending.payload.actor_seat) }}...</p>
      </template>

      <template v-else-if="pending.type === 'location_swap_choice'">
        <p class="overlay-title">دودکش سیاه</p>
        <p class="waiting">در حال جایگزینی خودکار با یک منطقهٔ روی‌نشده...</p>
      </template>

      <template v-else-if="pending.type === 'ability_target_choice'">
        <template v-if="isMyAbilityChoice">
          <template v-if="abilityCode === 'disable_one_lord_per_opponent'">
            <section class="assassin-picker" aria-labelledby="assassin-picker-title">
              <header class="assassin-heading">
                <span class="assassin-mark" aria-hidden="true"><Icon icon="mdi:knife" /></span>
                <div>
                  <p id="assassin-picker-title" class="overlay-title">قاتل — انتخاب هدف</p>
                  <p class="overlay-sub">از لردهای آزادِ دارای کلید هر رقیب، یک هدف انتخاب کنید. برای دیدن قدرت هر لرد روی «؟» بزنید.</p>
                </div>
              </header>

              <div class="assassin-opponents">
                <section v-for="need in pending.payload.needed" :key="need.opponent_seat" class="target-group-wrap assassin-opponent">
                  <header class="assassin-opponent-heading">
                    <span class="opponent-badge"><Icon icon="mdi:account-outline" /> {{ seatName(need.opponent_seat) }}</span>
                    <span class="selection-state" :class="{ complete: assassinSelections[need.opponent_seat] }">
                      <Icon :icon="assassinSelections[need.opponent_seat] ? 'mdi:check-circle' : 'mdi:circle-outline'" />
                      {{ assassinSelections[need.opponent_seat] ? 'هدف انتخاب شد' : 'یک هدف انتخاب کنید' }}
                    </span>
                  </header>

                  <div class="assassin-targets">
                    <article
                      v-for="id in need.eligible_lord_instance_ids"
                      :key="id"
                      class="assassin-target"
                      :class="{ selected: assassinSelections[need.opponent_seat] === id }"
                    >
                      <button
                        type="button"
                        class="assassin-select"
                        :aria-label="`انتخاب ${lordName(findLord(need.opponent_seat, id)?.lord_slug)} به‌عنوان هدف`"
                        :aria-pressed="assassinSelections[need.opponent_seat] === id"
                        :disabled="busy"
                        @click="assassinSelections[need.opponent_seat] = id"
                      >
                        <LordCard v-bind="lordDefs[findLord(need.opponent_seat, id)?.lord_slug] || {}" />
                        <span class="assassin-lord-name">{{ lordName(findLord(need.opponent_seat, id)?.lord_slug) }}</span>
                        <span v-if="assassinSelections[need.opponent_seat] === id" class="selected-mark" aria-hidden="true">
                          <Icon icon="mdi:check-bold" />
                        </span>
                      </button>
                      <button
                        type="button"
                        class="assassin-info"
                        :aria-label="`دیدن توضیحات ${lordName(findLord(need.opponent_seat, id)?.lord_slug)}`"
                        :title="`توضیحات ${lordName(findLord(need.opponent_seat, id)?.lord_slug)}`"
                        @click.stop="$emit('zoom-lord', findLord(need.opponent_seat, id)?.lord_slug)"
                      >؟</button>
                    </article>
                  </div>
                </section>
              </div>

              <div class="assassin-actions">
                <span>{{ formatNumber(Object.keys(assassinSelections).length) }} از {{ formatNumber(pending.payload.needed.length) }} هدف انتخاب شده</span>
                <button class="btn-amber" :disabled="busy || !assassinReady" @click="confirmAssassin">
                  <Icon icon="mdi:check" /> تأیید هدف‌ها
                </button>
              </div>
            </section>
          </template>

          <template v-else-if="abilityCode === 'replace_own_lord_with_deck_top'">
            <p class="overlay-title">دسیسه‌گر — جایگزینی</p>
            <p class="overlay-sub">یکی از لردهای آزاد یا کشته‌شدهٔ خود را کنار بگذارید تا با کارت روی دستهٔ لردها جایگزین شود.</p>
            <div class="lord-target-group">
              <div
                v-for="id in pending.payload.eligible_lord_instance_ids" :key="id"
                class="lord-target" :class="{ selected: schemerChoice === id }"
                @click="schemerChoice = id"
              >
                <LordCard v-bind="lordDefs[findLord(pending.payload.actor_seat, id)?.lord_slug] || {}" />
                <button class="info-btn" @click.stop="$emit('zoom-lord', findLord(pending.payload.actor_seat, id)?.lord_slug)">؟</button>
              </div>
            </div>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy || !schemerChoice"
                @click="run('resolve_ability_target', { lord_instance_id: schemerChoice })">تأیید</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
            </div>
          </template>

          <template v-else-if="abilityCode === 'replace_own_lord_with_court_choice'">
            <section class="location-picker" aria-labelledby="traitor-lord-picker-title">
              <header class="location-picker-heading">
                <span class="location-picker-mark" aria-hidden="true"><Icon icon="mdi:account-switch-outline" /></span>
                <div>
                  <p id="traitor-lord-picker-title" class="overlay-title">خائن — جایگزینی</p>
                  <p class="overlay-sub">یک لرد از نیروهای خود و یک لرد از دربار انتخاب کنید.</p>
                </div>
              </header>

              <div>
                <p class="mini-label">لرد خود برای کنار گذاشتن</p>
                <LordChoiceGrid
                  :choices="traitorOwnLordChoices"
                  :selectedId="traitorOwnChoice"
                  :lordDefs="lordDefs"
                  :busy="busy"
                  @select="traitorOwnChoice = $event"
                  @info="$emit('zoom-lord', $event)"
                />
              </div>

              <div>
                <p class="mini-label">لرد جدید از دربار</p>
                <LordChoiceGrid
                  :choices="traitorCourtLordChoices"
                  :selectedId="traitorCourtChoice"
                  :lordDefs="lordDefs"
                  :busy="busy"
                  @select="traitorCourtChoice = $event"
                  @info="$emit('zoom-lord', $event)"
                />
              </div>

              <footer class="location-picker-actions traitor-lord-actions">
                <span>
                  {{ traitorOwnChoice && traitorCourtChoice
                    ? `«${lordName(findLord(pending.payload.actor_seat, traitorOwnChoice)?.lord_slug)}» با «${lordName(traitorCourtChoice)}» جایگزین می‌شود`
                    : 'برای جایگزینی، از هر بخش یک لرد انتخاب کنید' }}
                </span>
                <div class="traitor-lord-buttons">
                  <button class="btn-amber" :disabled="busy || !traitorOwnChoice || !traitorCourtChoice"
                    @click="run('resolve_ability_target', { own_lord_instance_id: traitorOwnChoice, court_lord_slug: traitorCourtChoice })"><Icon icon="mdi:swap-horizontal" /> تأیید جایگزینی</button>
                  <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
                </div>
              </footer>
            </section>
          </template>

          <template v-else-if="abilityCode === 'steal_monster_token'">
            <p class="overlay-title">شکارچی — سرقت</p>
            <div class="target-group">
              <button v-for="s in pending.payload.eligible_opponent_seats" :key="s" class="target-btn"
                @click="run('resolve_ability_target', { opponent_seat: s })">
                {{ seatName(s) }}
              </button>
            </div>
            <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
          </template>

          <template v-else-if="abilityCode === 'swap_own_location_with_available'">
            <section class="location-picker" aria-labelledby="priest-location-picker-title">
              <header class="location-picker-heading">
                <span class="location-picker-mark" aria-hidden="true"><Icon icon="mdi:swap-horizontal-bold" /></span>
                <div>
                  <p id="priest-location-picker-title" class="overlay-title">کاهن — تعویض منطقه</p>
                  <p class="overlay-sub">یک منطقه از مناطق خود و یک منطقه از مناطق آشکار انتخاب کنید.</p>
                </div>
              </header>

              <div>
                <p class="mini-label">منطقهٔ شما</p>
                <LocationChoiceGrid
                  :slugs="pending.payload.eligible_own_locations"
                  :selectedSlug="priestOwn"
                  :locationDefs="locationDefs"
                  :busy="busy"
                  @select="priestOwn = $event"
                  @info="$emit('zoom-location', $event)"
                />
              </div>

              <div>
                <p class="mini-label">منطقهٔ آشکار روی میز</p>
                <LocationChoiceGrid
                  :slugs="pending.payload.eligible_available_locations"
                  :selectedSlug="priestAvailable"
                  :locationDefs="locationDefs"
                  :busy="busy"
                  @select="priestAvailable = $event"
                  @info="$emit('zoom-location', $event)"
                />
              </div>

              <footer class="location-picker-actions priest-location-actions">
                <span>
                  {{ priestOwn && priestAvailable
                    ? `«${locationName(priestOwn)}» با «${locationName(priestAvailable)}» تعویض می‌شود`
                    : 'برای تعویض، از هر بخش یک منطقه انتخاب کنید' }}
                </span>
                <div class="priest-location-buttons">
                  <button class="btn-amber" :disabled="busy || !priestOwn || !priestAvailable"
                    @click="run('resolve_ability_target', { own_location_slug: priestOwn, available_location_slug: priestAvailable })"><Icon icon="mdi:swap-horizontal" /> تأیید تعویض</button>
                  <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
                </div>
              </footer>
            </section>
          </template>

          <template v-else-if="abilityCode === 'take_council_stack_to_hand'">
            <p class="overlay-title">کارآموز — برداشتن از شورا</p>
            <div class="target-group">
              <button
                v-for="race in pending.payload.eligible_races"
                :key="race"
                class="target-btn council-stack-target"
                :aria-label="`${raceName(race)}: ${formatNumber(state.board.council?.[race] ?? 0)}`"
                @click="run('resolve_ability_target', { race })"
              >
                <span>{{ raceName(race) }}</span>
                <b class="council-stack-count">{{ formatNumber(state.board.council?.[race] ?? 0) }}</b>
              </button>
            </div>
            <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
          </template>

          <template v-else-if="abilityCode === 'discount_recruit_second_court_slot'">
            <p class="overlay-title">مفسد</p>
            <p class="overlay-sub">استخدام {{ lordName(pending.payload.target_lord_slug) }} با 5 مروارید؟</p>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy" @click="run('resolve_ability_target', { accept: true })">بله</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', { accept: false })">خیر</button>
            </div>
          </template>

          <template v-else-if="abilityCode === 'draw_and_take_location'">
            <section class="location-picker" aria-labelledby="location-picker-title">
              <header class="location-picker-heading">
                <span class="location-picker-mark" aria-hidden="true"><Icon icon="mdi:map-marker-radius-outline" /></span>
                <div>
                  <p id="location-picker-title" class="overlay-title">انتخاب منطقه</p>
                  <p v-if="pending.payload.draw_source === 'revealed'" class="overlay-sub">این گزینه‌ها به‌صورت تصادفی از مناطق آشکار انتخاب شده‌اند. یک منطقه را انتخاب کنید.</p>
                  <p v-else class="overlay-sub">توضیحات هر منطقه را بخوانید، یک منطقه را انتخاب و سپس تأیید کنید.</p>
                </div>
              </header>

              <LocationChoiceGrid
                :slugs="pending.payload.drawn"
                :selectedSlug="drawnLocationChoice"
                :locationDefs="locationDefs"
                :busy="busy"
                @select="drawnLocationChoice = $event"
                @info="$emit('zoom-location', $event)"
              />

              <footer class="location-picker-actions">
                <span>{{ drawnLocationChoice ? `منطقه «${locationName(drawnLocationChoice)}» انتخاب شده` : 'هنوز منطقه‌ای انتخاب نشده است' }}</span>
                <button
                  type="button"
                  class="btn-amber"
                  :disabled="busy || !drawnLocationChoice"
                  @click="run('resolve_ability_target', { chosen_location_slug: drawnLocationChoice })"
                ><Icon icon="mdi:check" /> تأیید منطقه</button>
              </footer>
            </section>
          </template>
        </template>
        <p v-else class="waiting">در انتظار تصمیم {{ seatName(pending.payload.actor_seat) }}...</p>
      </template>

      <template v-else-if="pending.type === 'hand_discard_choice'">
        <p class="overlay-title">محدودیت فرمانده</p>
        <template v-if="mySeat && pending.payload.actor_seat === mySeat.seatIndex">
          <p class="overlay-sub">باید {{ pending.payload.discard_count }} کارت دور بریزید</p>
          <div class="hand-row">
            <div
              v-for="card in hand" :key="card.id"
              class="pickable" :class="{ selected: discardIds.includes(card.id) }"
              @click="toggleDiscard(card.id)"
            >
              <GameCard :race="card.race" :value="card.value" type="ally" />
            </div>
          </div>
          <button class="btn-amber" :disabled="busy || discardIds.length !== pending.payload.discard_count"
            @click="run('resolve_hand_discard', { card_ids: discardIds })">تأیید</button>
        </template>
        <p v-else class="waiting">در انتظار {{ seatName(pending.payload.actor_seat) }}...</p>
      </template>

      <template v-else-if="pending.type === 'multi_seat_discard'">
        <p class="overlay-title">{{ pending.payload.ability_code === 'opponents_hand_limit_immediate' ? 'فرمانده' : 'زندانبان' }}</p>
        <template v-if="mySeat && pending.payload.queue[0].seat_index === mySeat.seatIndex">
          <p class="overlay-sub">باید {{ pending.payload.queue[0].discard_count }} کارت دور بریزید</p>
          <div class="hand-row">
            <div v-for="card in hand" :key="card.id" class="pickable" :class="{ selected: discardIds.includes(card.id) }" @click="toggleDiscard(card.id)">
              <GameCard :race="card.race" :value="card.value" type="ally" />
            </div>
          </div>
          <button class="btn-amber" :disabled="busy || discardIds.length !== pending.payload.queue[0].discard_count"
            @click="run('resolve_seat_discard', { card_ids: discardIds })">تأیید</button>
        </template>
        <p v-else class="waiting">در انتظار {{ seatName(pending.payload.queue[0].seat_index) }}...</p>
      </template>

      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop {
  position: fixed;
  inset: 0;
  z-index: 50;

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
      transparent 44%
    ),
    rgba(3, 8, 13, 0.86);

  backdrop-filter: blur(6px);
}

.overlay-panel {
  width: min(94vw, 680px);
  max-height: min(92vh, 780px);
  max-height: min(92dvh, 780px);
  min-width: 0;
  overflow-y: auto;

  padding: clamp(1rem, 2.5vw, 1.6rem);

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
    0 25px 70px rgba(0, 0, 0, 0.55),
    0 0 30px color-mix(
      in srgb,
      var(--color-teal) 7%,
      transparent
    );

  font-family: var(--font-fa);
  text-align: center;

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

.overlay-title {
  margin: 0 0 0.5rem;

  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: clamp(1.05rem, 2.4vw, 1.3rem);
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

.overlay-sub {
  margin: 0 0 0.85rem;

  color: var(--color-pearl-dim);
  font-size: clamp(0.72rem, 1.4vw, 0.82rem);
  line-height: 1.8;
}

.overlay-actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;

  margin-top: 0.8rem;
}

.waiting {
  margin: 1rem 0 0;
  padding: 0.75rem;

  border: 1px solid var(--color-current);
  border-radius: 9px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 65%,
    transparent
  );

  color: var(--color-pearl-dim);
  font-size: 0.8rem;
}

.waiting::before {
  content: "";

  display: inline-block;

  width: 7px;
  height: 7px;

  margin-inline-end: 0.45rem;

  border-radius: 50%;

  background: var(--color-amber);
  box-shadow: 0 0 7px var(--color-amber);

  animation: waiting-pulse 1.2s ease-in-out infinite;
}

@keyframes waiting-pulse {
  0%,
  100% {
    opacity: 0.35;
  }

  50% {
    opacity: 1;
  }
}

.mini-label {
  margin: 0.75rem 0 0.4rem;

  color: var(--color-pearl-dim);
  font-size: 0.74rem;
  line-height: 1.7;
}

.target-group-wrap {
  margin-bottom: 0.65rem;
  padding: 0.65rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 78%,
    transparent
  );
  border-radius: 10px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 48%,
    transparent
  );
}

.target-group-wrap .mini-label {
  margin-top: 0;
}

.overlay-panel.assassin-panel {
  width: min(96vw, 840px);
}

.assassin-picker {
  display: grid;
  gap: 1rem;
}

.assassin-heading {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.85rem;
}

.assassin-heading .overlay-title,
.assassin-heading .overlay-sub {
  text-align: right;
}

.assassin-heading .overlay-title::after {
  margin-inline: 0;
}

.assassin-heading .overlay-sub {
  max-width: 560px;
  margin-bottom: 0;
}

.assassin-mark {
  width: 44px;
  height: 44px;
  flex: 0 0 44px;

  display: grid;
  place-items: center;

  border: 1px solid color-mix(in srgb, var(--color-amber) 45%, transparent);
  border-radius: 12px;

  background: linear-gradient(145deg, rgba(217, 168, 78, 0.16), rgba(1, 10, 14, 0.65));
  color: var(--color-amber);
  font-size: 1.35rem;

  box-shadow: inset 0 1px rgba(255, 255, 255, 0.05), 0 8px 20px rgba(0, 0, 0, 0.22);
}

.assassin-opponents {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 310px), 1fr));
  align-items: start;
  gap: 0.75rem;
}

.target-group-wrap.assassin-opponent {
  min-width: 0;
  margin: 0;
  padding: 0.75rem;

  border-color: rgba(70, 128, 132, 0.3);
  border-radius: 12px;

  background:
    linear-gradient(145deg, rgba(255, 255, 255, 0.025), transparent 45%),
    rgba(1, 10, 14, 0.48);
}

.assassin-opponent-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.55rem;

  margin-bottom: 0.7rem;
  padding-bottom: 0.55rem;

  border-bottom: 1px solid rgba(70, 128, 132, 0.22);
}

.opponent-badge,
.selection-state {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
}

.opponent-badge {
  color: var(--color-pearl);
  font-size: 0.76rem;
  font-weight: 700;
}

.selection-state {
  color: var(--color-pearl-dim);
  font-size: 0.65rem;
}

.selection-state.complete {
  color: var(--color-teal);
}

.assassin-targets {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(112px, 136px));
  justify-content: center;
  gap: 0.6rem;
}

.assassin-target {
  position: relative;
  min-width: 0;

  border: 1px solid rgba(70, 128, 132, 0.25);
  border-radius: 11px;

  background: rgba(2, 12, 17, 0.62);

  transition: border-color 150ms ease, box-shadow 150ms ease, background 150ms ease;
}

.assassin-target:hover {
  border-color: rgba(77, 229, 208, 0.56);
  box-shadow: 0 0 8px rgba(77, 229, 208, 0.22), 0 0 20px rgba(77, 229, 208, 0.12);
}

.assassin-target.selected {
  border-color: var(--color-amber);
  background: rgba(217, 168, 78, 0.08);
  box-shadow: 0 0 0 2px rgba(217, 168, 78, 0.12), 0 9px 22px rgba(0, 0, 0, 0.28);
}

.assassin-select {
  width: 100%;
  min-width: 0;
  display: grid;
  justify-items: center;
  gap: 0.4rem;

  padding: 0.45rem 0.35rem 0.5rem;

  border: 0;
  border-radius: inherit;
  background: transparent;
  color: var(--color-pearl);
  font-family: var(--font-fa);

  cursor: pointer;
}

.assassin-select:focus-visible,
.assassin-info:focus-visible {
  outline: 2px solid var(--color-teal);
  outline-offset: 2px;
}

.assassin-select:disabled {
  cursor: wait;
  opacity: 0.65;
}

.assassin-select :deep(.lord-card) {
  width: min(100%, 120px) !important;
  min-height: 167px;
}

.assassin-lord-name {
  width: 100%;
  overflow: hidden;

  color: var(--color-pearl);
  font-size: 0.68rem;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.assassin-target.selected .assassin-lord-name {
  color: var(--color-amber);
}

.assassin-info,
.selected-mark {
  position: absolute;
  z-index: 2;
  top: 0.25rem;

  width: 25px;
  height: 25px;
  display: grid;
  place-items: center;

  border-radius: 50%;
}

.assassin-info {
  left: 0.25rem;

  border: 1px solid rgba(232, 241, 237, 0.5);
  background: rgba(2, 11, 16, 0.94);
  color: var(--color-pearl);
  font: 800 0.78rem var(--font-fa);

  cursor: help;

  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.42);
  transition: border-color 150ms ease, color 150ms ease, transform 150ms ease;
}

.assassin-info:hover {
  border-color: var(--color-teal);
  color: var(--color-teal);
  transform: scale(1.08);
}

.selected-mark {
  right: 0.25rem;

  border: 2px solid #07161c;
  background: var(--color-amber);
  color: var(--color-abyss);
  font-size: 0.75rem;

  box-shadow: 0 3px 10px rgba(0, 0, 0, 0.4);
}

.assassin-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.8rem;

  padding-top: 0.85rem;

  border-top: 1px solid rgba(70, 128, 132, 0.24);
}

.assassin-actions > span {
  color: var(--color-pearl-dim);
  font-size: 0.7rem;
}

.assassin-actions .btn-amber {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
}

.overlay-panel.location-choice-panel,
.overlay-panel.lord-choice-panel {
  width: min(95vw, 780px);
}

.location-picker {
  display: grid;
  gap: 1rem;
}

.location-picker-heading {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.85rem;
}

.location-picker-heading .overlay-title,
.location-picker-heading .overlay-sub {
  text-align: right;
}

.location-picker-heading .overlay-title::after {
  margin-inline: 0;
}

.location-picker-heading .overlay-sub {
  max-width: 570px;
  margin-bottom: 0;
}

.location-picker-mark {
  width: 46px;
  height: 46px;
  flex: 0 0 46px;

  display: grid;
  place-items: center;

  border: 1px solid rgba(217, 168, 78, 0.42);
  border-radius: 12px;

  background: linear-gradient(145deg, rgba(217, 168, 78, 0.14), rgba(1, 10, 14, 0.65));
  color: var(--color-amber);
  font-size: 1.35rem;

  box-shadow: inset 0 1px rgba(255, 255, 255, 0.05), 0 8px 20px rgba(0, 0, 0, 0.24);
}

.location-options {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
  gap: 0.7rem;
  direction: rtl;
}

.location-option {
  position: relative;
  min-width: 0;
  overflow: hidden;

  border: 1px solid rgba(70, 128, 132, 0.32);
  border-radius: 12px;

  background:
    radial-gradient(circle at 50% 0%, rgba(77, 229, 208, 0.07), transparent 42%),
    linear-gradient(155deg, rgba(11, 37, 46, 0.86), rgba(1, 10, 14, 0.86));

  transition: transform 150ms ease, border-color 150ms ease, background 150ms ease, box-shadow 150ms ease;
}

.location-option:hover {
  border-color: rgba(77, 229, 208, 0.62);
  transform: translateY(-2px);
}

.location-option.selected {
  border-color: var(--color-amber);
  background:
    radial-gradient(circle at 50% 0%, rgba(217, 168, 78, 0.12), transparent 48%),
    linear-gradient(155deg, rgba(35, 34, 24, 0.86), rgba(1, 10, 14, 0.9));
  box-shadow: 0 0 0 2px rgba(217, 168, 78, 0.12), 0 10px 24px rgba(0, 0, 0, 0.3);
}

.location-select {
  width: 100%;
  min-height: 178px;

  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.65rem;

  padding: 1rem 0.85rem 0.85rem;

  border: 0;
  border-radius: inherit;
  background: transparent;
  color: var(--color-pearl);
  font-family: var(--font-fa);

  cursor: pointer;
}

.location-select:disabled {
  opacity: 0.6;
  cursor: wait;
}

.location-select:focus-visible {
  outline: 2px solid var(--color-teal);
  outline-offset: -3px;
}

.location-icon {
  width: 46px;
  height: 46px;

  display: grid;
  place-items: center;

  border: 1px solid rgba(77, 229, 208, 0.28);
  border-radius: 11px;

  background: rgba(77, 229, 208, 0.055);
  color: var(--color-teal);
  font-size: 1.5rem;
}

.location-option.selected .location-icon {
  border-color: rgba(217, 168, 78, 0.5);
  background: rgba(217, 168, 78, 0.08);
  color: var(--color-amber);
}

.location-select b {
  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: 0.88rem;
}

.location-select small {
  min-height: 3.9em;

  color: var(--color-pearl-dim);
  font-size: 0.65rem;
  line-height: 1.65;
  text-align: right;
}

.location-picker-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.8rem;

  padding-top: 0.85rem;

  border-top: 1px solid rgba(70, 128, 132, 0.24);
}

.location-picker-actions > span {
  color: var(--color-pearl-dim);
  font-size: 0.7rem;
}

.location-picker-actions .btn-amber {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
}

.priest-location-buttons,
.traitor-lord-buttons {
  display: flex;
  align-items: center;
  gap: 0.55rem;
}

.priest-location-buttons button,
.traitor-lord-buttons button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.35rem;
}

.target-group {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  flex-wrap: wrap;

  margin-bottom: 0.55rem;
}

.target-btn {
  min-height: 34px;
  max-width: 100%;

  padding: 0.35rem 0.7rem;

  border: 1px solid var(--color-current);
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 72%,
    transparent
  );

  color: var(--color-pearl);
  font-family: var(--font-fa);
  font-size: 0.7rem;

  cursor: pointer;

  transition:
    border-color 150ms ease,
    background 150ms ease,
    color 150ms ease,
    transform 150ms ease,
    box-shadow 150ms ease;
}

.council-stack-target {
  display: inline-flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.55rem;
}

.council-stack-count {
  min-width: 1.35rem;
  height: 1.35rem;
  display: inline-grid;
  place-items: center;
  padding-inline: 0.25rem;
  border: 1px solid color-mix(in srgb, var(--color-teal) 34%, transparent);
  border-radius: 999px;
  background: color-mix(in srgb, var(--color-teal) 10%, transparent);
  color: var(--color-teal);
  font: 700 0.67rem/1 var(--font-mono);
}

.target-btn:hover:not(:disabled) {
  border-color: color-mix(
    in srgb,
    var(--color-teal) 60%,
    var(--color-current)
  );

  background: color-mix(
    in srgb,
    var(--color-teal) 8%,
    var(--color-abyss)
  );

  transform: translateY(-1px);
}

.target-btn.selected {
  border-color: var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 11%,
    var(--color-abyss)
  );

  color: var(--color-teal);

  box-shadow:
    0 0 0 2px color-mix(
      in srgb,
      var(--color-teal) 22%,
      transparent
    ),
    0 6px 14px rgba(0, 0, 0, 0.23);
}

.target-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.reward-choice-grid {
  width: min(100%, 560px);
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
  gap: 0.65rem;
  margin: 0.9rem auto 0;
}

.reward-key-notice {
  width: min(100%, 560px);
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  margin: 0 auto;
  padding: 0.65rem 0.8rem;
  border: 1px solid rgba(217, 168, 78, 0.48);
  border-radius: 10px;
  background: rgba(217, 168, 78, 0.1);
  color: var(--color-pearl);
  font-size: 0.78rem;
  line-height: 1.7;
}

.reward-key-notice svg {
  width: 22px;
  height: 22px;
  flex: 0 0 auto;
  color: var(--color-amber-bright);
}

.reward-key-notice b {
  color: var(--color-amber-bright);
}

.reward-choice-btn {
  min-height: 92px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.55rem;
  padding: 0.75rem 0.6rem;
  border: 1px solid rgba(217, 168, 78, 0.42);
  border-radius: 10px;
  background: linear-gradient(155deg, rgba(217, 168, 78, 0.1), rgba(2, 13, 18, 0.72));
  color: var(--color-pearl);
  font-family: var(--font-fa);
  cursor: pointer;
  transition: transform 150ms ease, border-color 150ms ease, background 150ms ease, box-shadow 150ms ease;
}

.reward-choice-btn:hover:not(:disabled) {
  transform: translateY(-2px);
  border-color: var(--color-amber);
  background: linear-gradient(155deg, rgba(217, 168, 78, 0.17), rgba(2, 13, 18, 0.78));
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
}

.reward-choice-btn:disabled {
  opacity: 0.45;
  cursor: wait;
}

.reward-choice-icons {
  min-height: 27px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  direction: rtl;
}

.reward-choice-icons > span {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
}

.reward-choice-icons b {
  color: var(--color-pearl);
  font: 700 0.85rem var(--font-mono);
}

.reward-choice-pearl {
  width: 20px;
  height: 20px;
  display: inline-block;
  border: 1px solid #d9d9cf;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, #fff, #7f9ca1 70%);
  box-shadow: 0 0 7px rgba(230, 244, 241, 0.22);
}

.reward-choice-token {
  width: 24px;
  height: 24px;
  color: #c08270;
  filter: drop-shadow(0 0 4px rgba(192, 130, 112, 0.32));
}

.reward-plus {
  color: #789497;
  font: normal 1rem var(--font-mono);
}

.reward-choice-btn small {
  color: #b7c9c7;
  font-size: 0.72rem;
  white-space: nowrap;
}

.hand-row {
  min-width: 0;
  overflow-x: auto;
  overflow-y: hidden;

  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.5rem;

  padding: 0.55rem 0.35rem 0.75rem;
  margin-bottom: 0.8rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 76%,
    transparent
  );
  border-radius: 11px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 58%,
    transparent
  );

  scrollbar-width: thin;
  scrollbar-color: var(--color-current) transparent;
}

.hand-row::-webkit-scrollbar {
  height: 6px;
}

.hand-row::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.pickable {
  position: relative;
  flex: 0 0 clamp(70px, 10vw, 90px);

  width: clamp(70px, 10vw, 90px);
  aspect-ratio: 92 / 128;

  padding: 3px;

  border: 1px solid transparent;
  border-radius: 10px;

  cursor: pointer;

  transition:
    transform 150ms ease,
    border-color 150ms ease,
    box-shadow 150ms ease,
    filter 150ms ease;
}

.pickable :deep(.game-card) {
  width: 100% !important;
  height: 100% !important;
}

.pickable:hover {
  border-color: color-mix(
    in srgb,
    var(--color-amber) 60%,
    transparent
  );

  transform: translateY(-3px);
  filter: brightness(1.06);
}

.pickable.selected {
  border-color: var(--color-amber);
  transform: translateY(-4px);

  box-shadow:
    0 0 0 2px color-mix(
      in srgb,
      var(--color-amber) 35%,
      transparent
    ),
    0 8px 18px rgba(0, 0, 0, 0.28),
    0 0 14px color-mix(
      in srgb,
      var(--color-amber) 18%,
      transparent
    );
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
  font-size: 0.7rem;
  font-weight: 900;
}

.btn-amber,
.btn-outline {
  min-width: 105px;
  min-height: 38px;

  padding: 0.44rem 1rem;

  border-radius: 8px;

  font-family: var(--font-fa);
  font-size: 0.76rem;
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

  box-shadow: 0 5px 14px color-mix(
    in srgb,
    var(--color-amber) 17%,
    transparent
  );
}

.btn-outline {
  border: 1px solid var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
}

.btn-amber:hover:not(:disabled),
.btn-outline:hover:not(:disabled) {
  transform: translateY(-2px);
  filter: brightness(1.07);
}

.btn-outline:hover:not(:disabled) {
  background: color-mix(
    in srgb,
    var(--color-teal) 12%,
    transparent
  );
}

.btn-amber:disabled,
.btn-outline:disabled {
  opacity: 0.35;
  cursor: not-allowed;
  box-shadow: none;
}

.overlay-error {
  margin: 0.75rem 0 0;
  padding: 0.42rem 0.65rem;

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

  .target-group {
    justify-content: stretch;
  }

  .target-btn {
    flex: 1 1 125px;
  }

  .assassin-heading {
    align-items: flex-start;
  }

  .assassin-heading .overlay-title {
    font-size: 1.05rem;
  }

  .assassin-mark {
    width: 38px;
    height: 38px;
    flex-basis: 38px;
  }

  .assassin-opponents {
    grid-template-columns: 1fr;
  }

  .assassin-targets {
    grid-template-columns: repeat(auto-fit, minmax(82px, 104px));
  }

  .assassin-actions {
    position: sticky;
    bottom: -0.9rem;
    z-index: 4;
    margin: 0 -0.9rem;
    padding: 0.7rem 0.9rem 0.9rem;
    background: linear-gradient(0deg, rgba(2, 11, 16, 1) 78%, rgba(2, 11, 16, 0));
  }

  .location-picker-heading {
    align-items: flex-start;
  }

  .location-picker-mark {
    width: 38px;
    height: 38px;
    flex-basis: 38px;
  }

  .location-options {
    grid-template-columns: 1fr;
  }

  .location-select {
    min-height: 132px;
    display: grid;
    grid-template-columns: 42px minmax(0, 1fr);
    grid-template-rows: auto auto;
    column-gap: 0.75rem;
    text-align: right;
  }

  .location-icon {
    width: 42px;
    height: 42px;
    grid-row: 1 / 3;
  }

  .location-select b {
    justify-self: start;
  }

  .location-select small {
    min-height: 0;
    justify-self: stretch;
  }

  .location-picker-actions {
    position: sticky;
    bottom: -0.9rem;
    z-index: 4;
    margin: 0 -0.9rem;
    padding: 0.7rem 0.9rem 0.9rem;
    background: linear-gradient(0deg, rgba(2, 11, 16, 1) 78%, rgba(2, 11, 16, 0));
  }

  .location-picker-actions > span {
    display: none;
  }

  .location-picker-actions .btn-amber {
    width: 100%;
  }

  .priest-location-buttons,
  .traitor-lord-buttons {
    width: 100%;
    display: grid;
    grid-template-columns: 1fr 1fr;
  }

  .overlay-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }

  .overlay-actions .btn-outline:only-child,
  .overlay-actions .btn-amber:only-child {
    grid-column: 1 / -1;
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
    padding: 0.85rem 1rem;
  }

  .overlay-title {
    margin-bottom: 0.35rem;
  }

  .overlay-title::after {
    margin-top: 0.3rem;
  }

  .overlay-sub {
    margin-bottom: 0.55rem;
    line-height: 1.55;
  }

  .hand-row {
    padding-block: 0.35rem 0.5rem;
  }

  .pickable {
    flex-basis: 72px;
    width: 72px;
  }
}
.lord-target-group { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 0.75rem; }
.lord-target { position: relative; cursor: pointer; border-radius: 10px; padding: 3px; transition: box-shadow 0.15s ease; }
.lord-target.selected { box-shadow: 0 0 0 2px var(--color-teal); }
.lord-target .info-btn {
  position: absolute; top: 2px; left: 2px;
  background: rgba(5, 10, 15, 0.85); border: 1px solid var(--color-pearl-dim); color: var(--color-pearl-dim);
  border-radius: 50%; width: 18px; height: 18px; font-size: 0.7rem; cursor: pointer; line-height: 1;
}

/* Board 2.0 */
.overlay-backdrop { padding:clamp(14px,3vw,36px); background:rgba(0,7,11,.84); backdrop-filter:blur(12px); }
.overlay-panel { border-color:rgba(77,229,208,.48); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),radial-gradient(circle at 50% 0%,rgba(77,229,208,.07),transparent 38%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.68),inset 0 1px rgba(255,255,255,.04); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.target-btn,.lord-target { border-color:rgba(70,128,132,.32); background:rgba(1,10,14,.5); }
.target-btn.selected,.lord-target.selected,.pickable.selected { border-color:var(--color-amber); background:rgba(217,168,78,.08); box-shadow:0 0 14px rgba(217,168,78,.15); }
.btn-amber { background:linear-gradient(135deg,#edc96f,#b97b2f); box-shadow:0 8px 20px rgba(185,123,47,.18); }
.btn-outline { background:rgba(77,229,208,.045); }
</style>
