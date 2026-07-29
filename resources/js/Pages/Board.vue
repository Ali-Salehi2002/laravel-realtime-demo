<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import GameCard from '../Components/GameCard.vue';
import LordCard from '../Components/LordCard.vue';
import ThreatGauge from '../Components/ThreatGauge.vue';
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';

const props = defineProps({ roomCode: String });

const state = ref(null);
const hand = ref([]);
const lordDefs = ref({});
const mySeat = ref(findMySeat(props.roomCode));
let echo;

async function loadState() {
  const res = await fetch(`/rooms/${props.roomCode}/state`);
  const data = await res.json();
  state.value = data.state;
}

async function loadHand() {
  if (!mySeat.value) return;
  const res = await fetch(`/rooms/${props.roomCode}/hand`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
    },
    body: JSON.stringify({ seat_index: mySeat.value.seatIndex, rejoin_token: mySeat.value.token }),
  });
  const data = await res.json();
  hand.value = data.hand;
}

async function loadLordDefs() {
  const res = await fetch('/lords');
  lordDefs.value = await res.json();
}

onMounted(async () => {
  await Promise.all([loadState(), loadHand(), loadLordDefs()]);

  echo = makeEcho(mySeat.value?.token ?? null);
  echo.channel(`games.${props.roomCode}`).listen('.state.updated', (e) => { state.value = e.state; });

  if (mySeat.value) {
    echo.private(`games.${props.roomCode}.seat.${mySeat.value.seatIndex}`)
      .listen('.hand.updated', (e) => { hand.value = e.hand; });
  }
});
onUnmounted(() => echo?.disconnect());

const activeSeatIndex = computed(() => state.value?.turn?.active_seat);
const isMyTurn = computed(() => mySeat.value && activeSeatIndex.value === mySeat.value.seatIndex);
</script>

<template>
  <div v-if="state" class="board">
    <header class="topbar">
      <span class="room-tag">{{ roomCode }}</span>
      <span class="turn-indicator" :class="{ mine: isMyTurn }">
        نوبت: بازیکن {{ activeSeatIndex + 1 }} — {{ state.turn.phase }}
      </span>
      <ThreatGauge :position="state.board.threat_track_position" />
    </header>

    <section class="court">
      <h2 class="section-label">دربار</h2>
      <div class="row">
        <LordCard v-for="slug in state.board.court" :key="slug" v-bind="lordDefs[slug] || { name_fa: slug }" />
      </div>
    </section>

    <section v-if="state.board.exploration_track?.length" class="track">
      <h2 class="section-label">مسیر اکتشاف</h2>
      <div class="row">
        <GameCard
          v-for="(entry, i) in state.board.exploration_track"
          :key="i"
          :race="entry.card.race ?? null"
          :value="entry.card.value ?? null"
          :type="entry.card.type"
        />
      </div>
    </section>

    <section v-if="mySeat" class="hand">
      <h2 class="section-label">دست شما</h2>
      <div class="row">
        <GameCard v-for="card in hand" :key="card.id" :race="card.race" :value="card.value" type="ally" />
      </div>
    </section>

    <section class="seats">
      <div
        v-for="sp in state.seats_public"
        :key="sp.seat_index"
        class="seat-summary"
        :class="{ active: sp.seat_index === activeSeatIndex }"
      >
        <p>بازیکن {{ sp.seat_index + 1 }}</p>
        <p>مروارید: {{ sp.pearls }} — کلید: {{ sp.keys_held }}</p>
      </div>
    </section>
  </div>
  <div v-else class="loading">در حال بارگذاری...</div>
</template>

<style scoped>
.board { padding: 1.5rem; min-height: 100vh; background: var(--color-abyss); color: var(--color-pearl); }
.topbar { display: flex; align-items: center; gap: 1.5rem; margin-bottom: 1.5rem; font-family: var(--font-mono); }
.room-tag { color: var(--color-teal); }
.turn-indicator { color: var(--color-pearl-dim); }
.turn-indicator.mine { color: var(--color-amber); font-weight: 600; }
.section-label { font-family: var(--font-fa); font-size: 0.85rem; color: var(--color-pearl-dim); margin-bottom: 0.5rem; }
.row { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
.seats { display: flex; gap: 1rem; flex-wrap: wrap; }
.seat-summary { border: 1px solid var(--color-current); border-radius: 8px; padding: 0.75rem 1rem; font-family: var(--font-fa); font-size: 0.85rem; }
.seat-summary.active { border-color: var(--color-teal); box-shadow: 0 0 8px rgba(53, 216, 196, 0.3); }
.loading { padding: 2rem; color: var(--color-pearl-dim); font-family: var(--font-fa); }
</style>