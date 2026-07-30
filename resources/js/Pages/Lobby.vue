<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';

const props = defineProps({ roomCode: String, status: String, playerCount: Number, seats: Array });
const page = usePage();

const liveSeats = ref(props.seats.map((s) => ({ ...s })));
const liveStatus = ref(props.status);
const displayName = ref('');
const joiningSeat = ref(null);
const mySeat = ref(findMySeat(props.roomCode));
const joinError = ref('');
let echo;

const allClaimed = computed(() => liveSeats.value.every((s) => s.claimed));

onMounted(() => {
  echo = makeEcho(null);
  const channel = echo.channel(`games.${props.roomCode}`);

  channel.listen('.seat.claimed', (e) => {
    const seat = liveSeats.value.find((s) => s.seat_index === e.seat_index);
    if (seat) { seat.claimed = true; seat.display_name = e.display_name; }
  });

  channel.listen('.state.updated', (e) => {
    if (e.last_event?.type === 'game_started') router.visit(`/rooms/${props.roomCode}/play`);
  });
});
onUnmounted(() => echo?.disconnect());

function openJoin(seatIndex) {
  if (mySeat.value) return; // already have a seat in this room, nothing to do
  joiningSeat.value = seatIndex;
}

function confirmJoin(seatIndex) {
  if (!displayName.value.trim()) return;
  joinError.value = '';
  router.post(`/rooms/${props.roomCode}/join`, { seat_index: seatIndex, display_name: displayName.value }, {
    onSuccess: () => {
      const token = page.props.flash?.rejoin_token;
      if (token) {
        localStorage.setItem(`abyss:${props.roomCode}:seat:${seatIndex}`, token);
        mySeat.value = { seatIndex, token };
      }
      joiningSeat.value = null;
    },
    onError: (errors) => { joinError.value = errors.message || 'خطا در پیوستن.'; },
  });
}

function start() { router.post(`/rooms/${props.roomCode}/start`); }
</script>

<template>
  <div class="stage">
    <div class="panel">
      <p class="eyebrow">اتاق بازی</p>
      <div class="room-code">{{ roomCode }}</div>

      <div class="porthole-row">
        <div
          v-for="seat in liveSeats"
          :key="seat.seat_index"
          class="porthole"
          :class="{
            filled: seat.claimed,
            mine: mySeat && seat.seat_index === mySeat.seatIndex,
            joinable: !seat.claimed && !mySeat,
          }"
          @click="openJoin(seat.seat_index)"
        >
          <span v-if="seat.claimed" class="porthole-label">{{ seat.display_name }}</span>
          <span v-else class="porthole-label dim">+</span>
        </div>
      </div>

      <div v-if="joiningSeat !== null" class="join-form">
        <input v-model="displayName" placeholder="نام شما" @keyup.enter="confirmJoin(joiningSeat)" />
        <button class="btn-amber" @click="confirmJoin(joiningSeat)">پیوستن</button>
      </div>
      <p v-if="joinError" class="join-error">{{ joinError }}</p>
      <p v-else-if="mySeat" class="seated-note">شما صندلی {{ mySeat.seatIndex + 1 }} را گرفته‌اید</p>

      <p v-if="liveStatus === 'active'" class="status-live">بازی شروع شد</p>
      <button v-else class="btn-amber start-btn" :disabled="!allClaimed" @click="start">شروع بازی</button>
    </div>
  </div>
</template>

<style scoped>
.stage {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background:
    radial-gradient(ellipse at top, rgba(53, 216, 196, 0.06), transparent 60%),
    var(--color-abyss);
}

.panel {
  background: var(--color-trench);
  border: 1px solid var(--color-current);
  border-radius: 16px;
  padding: 2.5rem 3rem;
  width: min(90vw, 480px);
  text-align: center;
}

.eyebrow {
  font-family: var(--font-fa);
  font-size: 0.8rem;
  letter-spacing: 0.05em;
  color: var(--color-pearl-dim);
  margin-bottom: 0.5rem;
}

.room-code {
  font-family: var(--font-mono);
  font-size: 2rem;
  letter-spacing: 0.15em;
  color: var(--color-teal);
  background: radial-gradient(circle, rgba(53, 216, 196, 0.08), transparent 70%);
  border: 1px solid var(--color-current);
  border-radius: 999px;
  padding: 0.75rem 1.5rem;
  display: inline-block;
  margin-bottom: 2rem;
}

.porthole-row {
  display: flex;
  justify-content: center;
  gap: 1rem;
  flex-wrap: wrap;
  margin-bottom: 1.5rem;
}

.porthole {
  width: 84px;
  height: 84px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid var(--color-current);
  background: radial-gradient(circle at 35% 30%, rgba(255,255,255,0.05), var(--color-abyss) 70%);
  cursor: default;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.porthole.filled {
  border-color: var(--color-teal);
  box-shadow: 0 0 12px rgba(53, 216, 196, 0.35);
}

.porthole.joinable {
  border-color: var(--color-amber);
  cursor: pointer;
}

@media (prefers-reduced-motion: no-preference) {
  .porthole.joinable {
    animation: pulse-amber 2.2s ease-in-out infinite;
  }
}

@keyframes pulse-amber {
  0%, 100% { box-shadow: 0 0 6px rgba(255, 155, 74, 0.25); }
  50% { box-shadow: 0 0 16px rgba(255, 155, 74, 0.55); }
}

.porthole-label {
  font-family: var(--font-fa);
  font-size: 0.85rem;
  color: var(--color-pearl);
}
.porthole-label.dim { color: var(--color-pearl-dim); font-size: 1.4rem; }

.join-form {
  display: flex;
  gap: 0.5rem;
  justify-content: center;
  margin-bottom: 1.5rem;
}

.join-form input {
  font-family: var(--font-fa);
  background: var(--color-abyss);
  border: 1px solid var(--color-current);
  border-radius: 8px;
  padding: 0.5rem 0.75rem;
  color: var(--color-pearl);
}
.join-form input:focus-visible {
  outline: 2px solid var(--color-teal);
  outline-offset: 2px;
}

.btn-amber {
  font-family: var(--font-fa);
  background: var(--color-amber);
  color: var(--color-abyss);
  border: none;
  border-radius: 8px;
  padding: 0.6rem 1.4rem;
  font-weight: 600;
  cursor: pointer;
}
.btn-amber:disabled { opacity: 0.35; cursor: not-allowed; }
.btn-amber:focus-visible { outline: 2px solid var(--color-pearl); outline-offset: 2px; }

.start-btn { width: 100%; }

.status-live {
  font-family: var(--font-fa);
  color: var(--color-teal);
  font-weight: 600;
}
.porthole.mine {
  border-color: var(--color-pearl);
  box-shadow: 0 0 12px rgba(237, 239, 242, 0.4);
}
.join-error {
  font-family: var(--font-fa);
  color: var(--color-amber);
  font-size: 0.8rem;
}
.seated-note {
  font-family: var(--font-fa);
  color: var(--color-pearl-dim);
  font-size: 0.8rem;
}
</style>