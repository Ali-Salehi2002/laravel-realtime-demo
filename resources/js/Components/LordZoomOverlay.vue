<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';
import LordCard from './LordCard.vue';

const props = defineProps({
  lordDef: { type: Object, required: true },
  canRecruit: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'recruit']);

const raceIcon = computed(() => {
  const map = { octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse', jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell' };
  return props.lordDef.mandatory_race ? map[props.lordDef.mandatory_race] : 'mdi:crown';
});
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <div class="zoom-card"><LordCard v-bind="lordDef" /></div>
      <div class="zoom-details">
        <p class="zoom-name">{{ lordDef.name_fa }}</p>
        <p class="zoom-cost">
          نیاز: {{ lordDef.required_race_count }} نژاد
          <Icon v-if="lordDef.mandatory_race" :icon="raceIcon" width="14" height="14" style="vertical-align: middle" />
          — حداقل ارزش {{ lordDef.min_total_value }}
        </p>
        <p v-if="lordDef.ability?.text_fa" class="zoom-ability">{{ lordDef.ability.text_fa }}</p>
        <p v-else class="zoom-ability dim">این لرد قدرت ویژه‌ای ندارد</p>
      </div>
      <div class="overlay-actions">
        <button v-if="canRecruit" class="btn-amber" @click="emit('recruit')">استخدام</button>
        <button class="btn-outline" @click="emit('close')">بستن</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.82); display: flex; align-items: center; justify-content: center; z-index: 70; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 1.75rem; width: min(90vw, 380px); font-family: var(--font-fa); text-align: center; }
.zoom-card { display: flex; justify-content: center; transform: scale(1.5); margin: 1.5rem 0 2rem; }
.zoom-name { font-family: var(--font-display); font-size: 1.1rem; color: var(--color-pearl); margin-bottom: 0.4rem; }
.zoom-cost { font-family: var(--font-mono); font-size: 0.78rem; color: var(--color-pearl-dim); margin-bottom: 0.75rem; }
.zoom-ability { font-size: 0.85rem; color: var(--color-teal); line-height: 1.6; margin-bottom: 1.25rem; }
.zoom-ability.dim { color: var(--color-pearl-dim); }
.overlay-actions { display: flex; gap: 0.6rem; justify-content: center; }
.btn-amber { background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.5rem 1.1rem; font-weight: 600; cursor: pointer; font-family: var(--font-fa); }
.btn-outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.5rem 1.1rem; cursor: pointer; font-family: var(--font-fa); }
</style>