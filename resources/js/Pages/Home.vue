<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

const playerCount = ref(4);
function createRoom() {
  router.post('/rooms', { player_count: playerCount.value });
}
</script>

<template>
  <div style="padding:2rem; font-family:sans-serif;">
    <h1>Abyss</h1>
    <label>
      تعداد بازیکنان:
      <select v-model.number="playerCount">
        <option v-for="n in [2, 3, 4]" :key="n" :value="n">{{ n }}</option>
      </select>
    </label>
    <button @click="createRoom">ساخت اتاق جدید</button>
  </div>
</template>