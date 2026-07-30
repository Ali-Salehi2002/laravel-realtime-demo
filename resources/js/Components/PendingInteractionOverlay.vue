<script setup>
import { computed, ref } from 'vue';
import { sendAction } from '../gameActions';
import GameCard from './GameCard.vue';

const props = defineProps({
  pending: { type: Object, required: true },
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  lordDefs: { type: Object, required: true },
  roomCode: { type: String, required: true },
  hand: { type: Array, default: () => [] },
});

const error = ref('');
const busy = ref(false);
const discardIds = ref([]);
const priestOwn = ref(null);
const priestAvailable = ref(null);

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
function findLord(seatIndex, instanceId) {
  const sp = props.state.seats_public.find((s) => s.seat_index === seatIndex);
  return sp?.recruited_lords.find((rl) => rl.instance_id === instanceId);
}

// ally_buy_offer
const isMyBuyTurn = computed(() =>
  props.pending.type === 'ally_buy_offer' && props.mySeat && props.pending.payload.current_seat === props.mySeat.seatIndex
);

// monster_reward_choice
const isMyRewardChoice = computed(() =>
  props.pending.type === 'monster_reward_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);
const tokenSplit = ref(0);

// location_swap_choice
const isMySwapChoice = computed(() =>
  props.pending.type === 'location_swap_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);

// ability_target_choice
const isMyAbilityChoice = computed(() =>
  props.pending.type === 'ability_target_choice' && props.mySeat && props.pending.payload.actor_seat === props.mySeat.seatIndex
);
const abilityCode = computed(() => props.pending.payload?.ability_code);

const assassinSelections = ref({});
const assassinReady = computed(() =>
  abilityCode.value === 'disable_one_lord_per_opponent' &&
  props.pending.payload.needed.every((n) => assassinSelections.value[n.opponent_seat])
);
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
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <template v-if="pending.type === 'ally_buy_offer'">
        <p class="overlay-title">پیشنهاد خرید هم‌پیمان</p>
        <p class="overlay-sub">قیمت: {{ pending.payload.price }} مروارید</p>
        <template v-if="isMyBuyTurn">
          <div class="overlay-actions">
            <button class="btn-amber" :disabled="busy" @click="run('explore_buy')">خرید</button>
            <button class="btn-outline" :disabled="busy" @click="run('explore_pass')">رد کردن</button>
          </div>
        </template>
        <p v-else class="waiting">در انتظار تصمیم بازیکن {{ pending.payload.current_seat + 1 }}...</p>
      </template>

      <template v-else-if="pending.type === 'multi_seat_discard'">
        <p class="overlay-title">زندانبان</p>
        <template v-if="mySeat && pending.payload.current_seat === mySeat.seatIndex">
          <p class="overlay-sub">باید {{ pending.payload.discard_count }} کارت دور بریزید</p>
          <div class="hand-row">
            <div v-for="card in hand" :key="card.id" class="pickable" :class="{ selected: discardIds.includes(card.id) }" @click="toggleDiscard(card.id)">
              <GameCard :race="card.race" :value="card.value" type="ally" />
            </div>
          </div>
          <button class="btn-amber" :disabled="busy || discardIds.length !== pending.payload.discard_count"
            @click="run('resolve_seat_discard', { card_ids: discardIds })">تأیید</button>
        </template>
        <p v-else class="waiting">در انتظار بازیکن {{ pending.payload.current_seat + 1 }}...</p>
      </template>

      <template v-else-if="pending.type === 'monster_reward_choice'">
        <p class="overlay-title">غنیمت هیولا</p>
        <template v-if="isMyRewardChoice">
          <p class="overlay-sub">{{ pending.payload.icons }} نماد — هرکدام مروارید یا نشان هیولا</p>
          <input type="range" min="0" :max="pending.payload.icons" v-model.number="tokenSplit" />
          <p class="split-readout">{{ tokenSplit }} نشان هیولا — {{ pending.payload.icons - tokenSplit }} مروارید</p>
          <button class="btn-amber" :disabled="busy" @click="run('explore_monster_reward_choice', { num_tokens: tokenSplit })">تأیید</button>
        </template>
        <p v-else class="waiting">در انتظار انتخاب بازیکن {{ pending.payload.actor_seat + 1 }}...</p>
      </template>

      <template v-else-if="pending.type === 'location_swap_choice'">
        <p class="overlay-title">دودکش سیاه</p>
        <template v-if="isMySwapChoice">
          <p class="overlay-sub">این تایل را نگه دارید یا با تایلی روی‌نشده تعویض کنید</p>
          <div class="overlay-actions">
            <button class="btn-outline" :disabled="busy" @click="run('resolve_location_swap', { swap: false })">نگه‌داشتن</button>
            <button class="btn-amber" :disabled="busy" @click="run('resolve_location_swap', { swap: true })">تعویض</button>
          </div>
        </template>
        <p v-else class="waiting">در انتظار تصمیم بازیکن {{ pending.payload.actor_seat + 1 }}...</p>
      </template>

      <template v-else-if="pending.type === 'ability_target_choice'">
        <template v-if="isMyAbilityChoice">
          <template v-if="abilityCode === 'disable_one_lord_per_opponent'">
            <p class="overlay-title">قاتل — انتخاب هدف</p>
            <div v-for="need in pending.payload.needed" :key="need.opponent_seat" class="target-group-wrap">
              <p class="mini-label">بازیکن {{ need.opponent_seat + 1 }}:</p>
              <div class="target-group">
                <button
                  v-for="id in need.eligible_lord_instance_ids" :key="id"
                  class="target-btn" :class="{ selected: assassinSelections[need.opponent_seat] === id }"
                  @click="assassinSelections[need.opponent_seat] = id"
                >
                  {{ lordName(findLord(need.opponent_seat, id)?.lord_slug) }}
                </button>
              </div>
            </div>
            <button class="btn-amber" :disabled="busy || !assassinReady" @click="confirmAssassin">تأیید</button>
          </template>

          <template v-else-if="abilityCode === 'steal_monster_token'">
            <p class="overlay-title">شکارچی — سرقت</p>
            <div class="target-group">
              <button v-for="s in pending.payload.eligible_opponent_seats" :key="s" class="target-btn"
                @click="run('resolve_ability_target', { opponent_seat: s })">
                بازیکن {{ s + 1 }}
              </button>
            </div>
            <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
          </template>

          <template v-else-if="abilityCode === 'swap_own_location_with_available'">
            <p class="overlay-title">کاهن — تعویض منطقه</p>
            <p class="mini-label">منطقه شما:</p>
            <div class="target-group">
              <button v-for="slug in pending.payload.eligible_own_locations" :key="slug" class="target-btn"
                :class="{ selected: priestOwn === slug }" @click="priestOwn = slug">{{ slug }}</button>
            </div>
            <p class="mini-label">منطقه در دسترس:</p>
            <div class="target-group">
              <button v-for="slug in pending.payload.eligible_available_locations" :key="slug" class="target-btn"
                :class="{ selected: priestAvailable === slug }" @click="priestAvailable = slug">{{ slug }}</button>
            </div>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy || !priestOwn || !priestAvailable"
                @click="run('resolve_ability_target', { own_location_slug: priestOwn, available_location_slug: priestAvailable })">تأیید</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
            </div>
          </template>

          <template v-else-if="abilityCode === 'take_council_stack_to_hand'">
            <p class="overlay-title">کارآموز — برداشتن از شورا</p>
            <div class="target-group">
              <button v-for="race in pending.payload.eligible_races" :key="race" class="target-btn"
                @click="run('resolve_ability_target', { race })">{{ race }}</button>
            </div>
            <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
          </template>

          <template v-else-if="abilityCode === 'discount_recruit_second_court_slot'">
            <p class="overlay-title">مفسد</p>
            <p class="overlay-sub">استخدام {{ lordName(pending.payload.target_lord_slug) }} با ۵ مروارید؟</p>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy" @click="run('resolve_ability_target', { accept: true })">بله</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', { accept: false })">خیر</button>
            </div>
          </template>

          <template v-else-if="abilityCode === 'replace_own_lord_with_deck_top'">
            <p class="overlay-title">دسیسه‌گر — جایگزینی</p>
            <p class="overlay-sub">یکی از لردهای آزاد خود را با کارت روی پشته جایگزین کنید (اختیاری)</p>
            <div class="target-group">
              <button
                v-for="id in pending.payload.eligible_lord_instance_ids" :key="id"
                class="target-btn" :class="{ selected: schemerChoice === id }"
                @click="schemerChoice = id"
              >
                {{ lordName(findLord(pending.payload.actor_seat, id)?.lord_slug) }}
              </button>
            </div>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy || !schemerChoice" @click="run('resolve_ability_target', { lord_instance_id: schemerChoice })">تأیید</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
            </div>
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
            <p v-else class="waiting">در انتظار بازیکن {{ pending.payload.actor_seat + 1 }}...</p>
          </template>

          <template v-else-if="abilityCode === 'replace_own_lord_with_court_choice'">
            <p class="overlay-title">خائن — جایگزینی</p>
            <p class="mini-label">لرد خود برای کنار گذاشتن:</p>
            <div class="target-group">
              <button
                v-for="id in pending.payload.eligible_own_lord_instance_ids" :key="id"
                class="target-btn" :class="{ selected: traitorOwnChoice === id }"
                @click="traitorOwnChoice = id"
              >
                {{ lordName(findLord(pending.payload.actor_seat, id)?.lord_slug) }}
              </button>
            </div>
            <p class="mini-label">لرد جدید از دربار:</p>
            <div class="target-group">
              <button
                v-for="slug in pending.payload.eligible_court_slugs" :key="slug"
                class="target-btn" :class="{ selected: traitorCourtChoice === slug }"
                @click="traitorCourtChoice = slug"
              >
                {{ lordName(slug) }}
              </button>
            </div>
            <div class="overlay-actions">
              <button class="btn-amber" :disabled="busy || !traitorOwnChoice || !traitorCourtChoice"
                @click="run('resolve_ability_target', { own_lord_instance_id: traitorOwnChoice, court_lord_slug: traitorCourtChoice })">تأیید</button>
              <button class="btn-outline" :disabled="busy" @click="run('resolve_ability_target', {})">صرف‌نظر</button>
            </div>
          </template>
        </template>
        <p v-else class="waiting">در انتظار تصمیم بازیکن {{ pending.payload.actor_seat + 1 }}...</p>
      </template>

      <p v-if="error" class="overlay-error">{{ error }}</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.75); display: flex; align-items: center; justify-content: center; z-index: 50; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2rem; width: min(90vw, 420px); font-family: var(--font-fa); text-align: center; }
.overlay-title { font-family: var(--font-display); font-size: 1.2rem; color: var(--color-pearl); margin-bottom: 0.5rem; }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.85rem; margin-bottom: 1rem; }
.overlay-actions { display: flex; gap: 0.75rem; justify-content: center; }
.waiting { color: var(--color-pearl-dim); font-size: 0.9rem; }
.mini-label { color: var(--color-pearl-dim); font-size: 0.8rem; margin: 0.75rem 0 0.4rem; }
.target-group-wrap { margin-bottom: 0.5rem; }
.target-group { display: flex; flex-wrap: wrap; gap: 0.5rem; justify-content: center; margin-bottom: 0.5rem; }
.target-btn { background: transparent; border: 1px solid var(--color-current); color: var(--color-pearl); border-radius: 8px; padding: 0.4rem 0.8rem; cursor: pointer; font-family: var(--font-fa); }
.target-btn.selected { border-color: var(--color-teal); color: var(--color-teal); box-shadow: 0 0 8px rgba(53,216,196,0.3); }
.split-readout { font-family: var(--font-mono); color: var(--color-teal); margin-bottom: 0.75rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.55rem 1.2rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.55rem 1.2rem; cursor: pointer; font-family: var(--font-fa); }
.overlay-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.75rem; }
.hand-row { display: flex; gap: 0.5rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1rem; }
.pickable { cursor: pointer; border-radius: 10px; padding: 3px; }
.pickable.selected { box-shadow: 0 0 0 2px var(--color-amber); }
</style>