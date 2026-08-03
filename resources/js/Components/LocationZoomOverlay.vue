<!-- resources/js/Components/LocationZoomOverlay.vue — new file -->
<script setup>
defineProps({ locationDef: { type: Object, required: true } });
const emit = defineEmits(['close']);
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <p class="zoom-name">{{ locationDef.name_fa }}</p>
      <p class="zoom-desc">{{ locationDef.description_fa }}</p>
      <button class="btn-outline" @click="emit('close')">بستن</button>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.82); display: flex; align-items: center; justify-content: center; z-index: 70; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 1.75rem; width: min(90vw, 420px); font-family: var(--font-fa); text-align: center; }
.zoom-name { font-family: var(--font-display); font-size: 1.1rem; color: var(--color-pearl); margin-bottom: 0.75rem; }
.zoom-desc { font-size: 0.85rem; color: var(--color-teal); line-height: 1.7; margin-bottom: 1.5rem; }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.5rem 1.1rem; cursor: pointer; font-family: var(--font-fa); }
</style>