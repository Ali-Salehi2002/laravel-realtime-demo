<script setup>
import { computed, ref } from 'vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  roomCode: { type: String, required: true },
  seatLabel: { type: Function, required: true },
});

const busy = ref(false);
const error = ref('');

const payload = computed(() => props.state.pending.payload);
const offeredCard = computed(() => props.state.board.exploration_track[payload.value.card_index]?.card);

// The full intended order for THIS offer is reconstructable — it's the same buyerQueue()
// the server computes, and it's deterministic from data we already have. `queue` from the
// server always includes current_seat as its own first element, and only ever shrinks from
// the front, so anyone in the full order but no longer in `queue` has already passed.
const fullOrder = computed(() => {
  const n = props.state.seats_public.length;
  const active = props.state.turn.active_seat;
  const purchased = props.state.turn.purchases_this_turn;
  const order = [];
  for (let i = 1; i < n; i++) {
    const seat = (active + i) % n;
    if (!purchased.includes(seat)) order.push(seat);
  }
  return order;
});

const passedSeats = computed(() => fullOrder.value.filter((s) => !payload.value.queue.includes(s)));
const waitingSeats = computed(() => payload.value.queue.slice(1));
const isMyDecision = computed(() => props.mySeat && payload.value.current_seat === props.mySeat.seatIndex);

async function act(action) {
  error.value = '';
  busy.value = true;
  try { await sendAction(props.roomCode, props.mySeat, action); }
  catch (e) { error.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <div class="offer-strip">
    <div class="offer-card">
      <GameCard v-if="offeredCard" :race="offeredCard.race" :value="offeredCard.value" type="ally" />
      <span class="price">{{ payload.price }} مروارید</span>
    </div>

    <div class="decision-queue">
      <span v-for="seat in passedSeats" :key="'p' + seat" class="pill passed">{{ seatLabel(seat) }} — رد کرد</span>
      <span class="pill deciding">{{ seatLabel(payload.current_seat) }} — در حال تصمیم‌گیری...</span>
      <span v-for="seat in waitingSeats" :key="'w' + seat" class="pill waiting">{{ seatLabel(seat) }}</span>
    </div>

    <div v-if="isMyDecision" class="my-decision">
      <button class="btn-amber" :disabled="busy" @click="act('explore_buy')">خرید</button>
      <button class="btn-outline" :disabled="busy" @click="act('explore_pass')">رد کردن</button>
    </div>
    <p v-if="error" class="offer-error">{{ error }}</p>
  </div>
</template>

<style scoped>
.offer-strip {
  display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap;
  background: var(--color-trench);
  border: 1px solid var(--color-amber);
  border-radius: 10px;
  padding: 0.75rem 1rem;
  margin-top: 0.75rem;
  font-family: var(--font-fa);
}
.offer-card { display: flex; flex-direction: column; align-items: center; gap: 0.3rem; flex-shrink: 0; }
.price { font-family: var(--font-mono); font-size: 0.75rem; color: var(--color-amber); }

.decision-queue { display: flex; gap: 0.5rem; flex-wrap: wrap; flex: 1; }
.pill { border-radius: 999px; padding: 0.3rem 0.75rem; font-size: 0.78rem; white-space: nowrap; }
.pill.passed { color: var(--color-pearl-dim); border: 1px solid var(--color-current); text-decoration: line-through; }
.pill.deciding { color: var(--color-amber); border: 1px solid var(--color-amber); box-shadow: 0 0 8px rgba(255,155,74,0.4); }
.pill.waiting { color: var(--color-pearl-dim); border: 1px dashed var(--color-current); }

.my-decision { display: flex; gap: 0.5rem; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.45rem 1rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.45rem 1rem; cursor: pointer; font-family: var(--font-fa); }
.btn-amber:disabled, .btn-outline:disabled { opacity: 0.35; cursor: not-allowed; }
.offer-error { color: var(--color-amber); font-size: 0.78rem; width: 100%; }
</style>