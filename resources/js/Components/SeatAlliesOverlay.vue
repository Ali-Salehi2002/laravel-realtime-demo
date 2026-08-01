<script setup>
import GameCard from './GameCard.vue';

defineProps({ seatPublic: { type: Object, required: true }, seatName: { type: String, required: true } });
const emit = defineEmits(['close']);
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <p class="overlay-title">هم‌پیمانان وابسته — {{ seatName }}</p>
      <div v-if="seatPublic.affiliated_allies.length" class="allies-row">
        <GameCard v-for="(a, i) in seatPublic.affiliated_allies" :key="i" :race="a.race" :value="a.value" type="ally" />
      </div>
      <p v-else class="empty-note">هنوز هیچ هم‌پیمانی وابسته نشده</p>
      <button class="btn-outline" @click="emit('close')">بستن</button>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.82); display: flex; align-items: center; justify-content: center; z-index: 70; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 1.75rem; width: min(92vw, 480px); font-family: var(--font-fa); text-align: center; }
.overlay-title { font-family: var(--font-display); font-size: 1.05rem; color: var(--color-pearl); margin-bottom: 1rem; }
.allies-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1.25rem; }
.empty-note { color: var(--color-pearl-dim); font-size: 0.85rem; margin-bottom: 1.25rem; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.5rem 1.1rem; cursor: pointer; font-family: var(--font-fa); }
</style>