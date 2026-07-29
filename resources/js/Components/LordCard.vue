<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';

const props = defineProps({
  name_fa: String,
  mandatory_race: { type: String, default: null },
  required_race_count: Number,
  min_total_value: Number,
  influence_points: Number,
  key_count: Number,
});

const guildColor = computed(() => (props.mandatory_race ? `var(--race-${props.mandatory_race})` : 'var(--color-amber)'));
const guildIcon = computed(() => {
  const map = {
    octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
    jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
  };
  return props.mandatory_race ? map[props.mandatory_race] : 'mdi:crown';
});
</script>

<template>
  <div class="lord-card" :style="{ '--guild-glow': guildColor }">
    <div class="lord-header">
      <Icon :icon="guildIcon" width="18" height="18" :style="{ color: guildColor }" />
      <span class="lord-name">{{ name_fa }}</span>
    </div>
    <div class="lord-cost">
      <span>{{ min_total_value }}</span>
      <span>{{ required_race_count }} نژاد</span>
    </div>
    <div class="lord-footer">
      <span class="lord-points">{{ influence_points }} امتیاز</span>
      <span v-if="key_count > 0" class="lord-keys">
        <Icon icon="mdi:key" width="13" height="13" /> {{ key_count }}
      </span>
    </div>
  </div>
</template>

<style scoped>
.lord-card {
  width: 96px; min-height: 132px;
  border-radius: 10px;
  background: linear-gradient(160deg, var(--color-trench), var(--color-abyss));
  border: 1.5px solid var(--guild-glow, var(--color-current));
  box-shadow: 0 0 8px color-mix(in srgb, var(--guild-glow, transparent) 30%, transparent);
  padding: 0.5rem;
  display: flex; flex-direction: column; justify-content: space-between;
  font-family: var(--font-fa);
}
.lord-header { display: flex; align-items: center; gap: 0.35rem; }
.lord-name { font-size: 0.78rem; color: var(--color-pearl); }
.lord-cost { display: flex; justify-content: space-between; font-family: var(--font-mono); font-size: 0.7rem; color: var(--color-pearl-dim); }
.lord-footer { display: flex; justify-content: space-between; align-items: center; font-size: 0.72rem; color: var(--color-teal); }
.lord-keys { display: flex; align-items: center; gap: 0.15rem; color: var(--color-amber); }
</style>