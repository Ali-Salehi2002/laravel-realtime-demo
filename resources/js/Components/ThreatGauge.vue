
<script setup>
defineProps({ position: { type: Number, required: true } });
</script>

<template>
  <div class="gauge">
    <div v-for="n in 6" :key="n" class="space" :class="{ active: n === position }">{{ n }}</div>
  </div>
</template>

<style scoped>
.gauge { display: flex; gap: 0.4rem; }
.space {
  width: 32px; height: 32px; border-radius: 6px;
  border: 1px solid var(--color-current);
  display: flex; align-items: center; justify-content: center;
  font-family: var(--font-mono); color: var(--color-pearl-dim);
}
.space.active {
  border-color: var(--color-amber);
  color: var(--color-amber);
  box-shadow: 0 0 10px rgba(255, 155, 74, 0.5);
}
</style>