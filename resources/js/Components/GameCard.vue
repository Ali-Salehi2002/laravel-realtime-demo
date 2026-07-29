
<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';

const props = defineProps({
  race: { type: String, default: null }, // octopus | crab | seahorse | jellyfish | nautilus | null (monster)
  value: { type: Number, default: null },
  type: { type: String, default: 'ally' },
});

const raceColor = computed(() => (props.race ? `var(--race-${props.race})` : 'var(--color-current)'));

const iconName = computed(() => {
  const map = {
    octopus: 'game-icons:octopus',
    crab: 'game-icons:crab',
    jellyfish: 'game-icons:jellyfish',
    seahorse: 'game-icons:seahorse',
    nautilus: 'game-icons:nautilus-shell',
  };
  return props.race ? map[props.race] : 'game-icons:sea-dragon';
});
</script>

<template>
  <div class="card" :class="type" :style="{ '--race-glow': raceColor, color: raceColor }">
    <span v-if="value !== null" class="value">{{ value }}</span>
    <Icon :icon="iconName" class="icon" width="48" height="48" />
  </div>
</template>

<style scoped>
.card {
  width: 88px;
  height: 124px;
  border-radius: 10px;
  background: linear-gradient(160deg, var(--color-trench), var(--color-abyss));
  border: 1.5px solid var(--race-glow, var(--color-current));
  box-shadow: 0 0 10px color-mix(in srgb, var(--race-glow, transparent) 35%, transparent);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 0.5rem;
}

.card.monster {
  border-style: dashed;
  border-color: var(--color-current);
  box-shadow: none;
  color: var(--color-current);
}

.value {
  font-family: var(--font-mono);
  font-size: 1.1rem;
  color: var(--color-pearl);
  align-self: flex-start;
}

.icon { flex-shrink: 0; }
</style>