<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ roomCode: String, status: String, playerCount: Number, seats: Array });
const page = usePage();
const displayName = ref('');

function join(seatIndex) {
  router.post(`/rooms/${props.roomCode}/join`, { seat_index: seatIndex, display_name: displayName.value }, {
    onSuccess: () => {
      const token = page.props.flash?.rejoin_token;
      if (token) localStorage.setItem(`abyss:${props.roomCode}:seat:${seatIndex}`, token);
    },
  });
}

function start() {
  router.post(`/rooms/${props.roomCode}/start`);
}
</script>

<template>
  <div style="padding:2rem; font-family:sans-serif;">
    <h1>اتاق {{ roomCode }}</h1>
    <p>وضعیت: {{ status }}</p>
    <input v-model="displayName" placeholder="نام شما" />
    <ul>
      <li v-for="seat in seats" :key="seat.seat_index">
        صندلی {{ seat.seat_index + 1 }} —
        <span v-if="seat.claimed">{{ seat.display_name }}</span>
        <button v-else @click="join(seat.seat_index)">پیوستن</button>
      </li>
    </ul>
    <button v-if="status === 'lobby'" @click="start">شروع بازی</button>
  </div>
</template>