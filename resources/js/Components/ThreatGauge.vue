<!-- resources/js/Components/ThreatGauge.vue -->
<script setup>
import { Icon } from '@iconify/vue';

defineProps({ position: { type: Number, required: true } });

const REWARDS = {
  1: { keys: 0, icons: 1 },
  2: { keys: 0, icons: 2 },
  3: { keys: 1, icons: 0 },
  4: { keys: 1, icons: 1 },
  5: { keys: 1, icons: 2 },
  6: { keys: 2, icons: 0 },
};
</script>

<template>
  <div class="gauge">
    <div v-for="n in 6" :key="n" class="space-row" :class="{ active: n === position }">
      <span class="space-num">{{ n }}</span>
      <span class="reward-icons">
        <Icon v-for="k in REWARDS[n].keys" :key="'k' + k" icon="mdi:key" width="14" height="14" />
        <span v-for="ic in REWARDS[n].icons" :key="'i' + ic" class="choice-pair">
          <Icon icon="mdi:circle-outline" width="12" height="12" />
          <span class="or-txt">یا</span>
          <Icon icon="mdi:hexagon-outline" width="12" height="12" />
        </span>
      </span>
    </div>
    <p class="legend">هر نماد = یک مروارید یا یک نشان هیولا، به انتخاب شما</p>
  </div>
</template>

<style scoped>
.gauge { display: flex; flex-direction: column; gap: 0.3rem; }
.space-row {
  display: flex; align-items: center; gap: 0.5rem;
  border: 1px solid var(--color-current); border-radius: 6px;
  padding: 0.25rem 0.5rem; color: var(--color-pearl-dim);
}
.space-row.active { border-color: var(--color-amber); color: var(--color-amber); box-shadow: 0 0 8px rgba(255, 155, 74, 0.4); }
.space-num { font-family: var(--font-mono); font-size: 0.75rem; width: 14px; flex-shrink: 0; }
.reward-icons { display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap; }
.choice-pair { display: flex; align-items: center; }
.or-txt { font-family: var(--font-fa); font-size: 0.58rem; margin: 0 0.15rem; }
.legend { font-family: var(--font-fa); font-size: 0.6rem; color: var(--color-pearl-dim); margin-top: 0.3rem; line-height: 1.4; }
</style>