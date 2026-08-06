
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
    <span class="card-rim" aria-hidden="true" />
    <span v-if="value !== null" class="value">{{ value }}</span>
    <Icon :icon="iconName" class="icon" width="48" height="48" />
    <span v-if="type === 'monster'" class="card-kind">هیولا</span>
  </div>
</template>

<style scoped>
.card {
  width: 88px;
  height: 124px;
  position:relative;
  overflow:hidden;
  border-radius:9px;
  background:radial-gradient(circle at 50% 76%,color-mix(in srgb,var(--race-glow) 17%,transparent),transparent 45%),linear-gradient(155deg,#0b2731,#020a0f 68%);
  border:1px solid var(--race-glow,var(--color-current));
  box-shadow:inset 0 1px rgba(255,255,255,.045),0 7px 18px rgba(0,0,0,.32),0 0 12px color-mix(in srgb,var(--race-glow) 18%,transparent);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 0.5rem;
}
.card-rim { position:absolute; inset:5px; border:1px solid color-mix(in srgb,var(--race-glow) 20%,transparent); border-radius:6px; pointer-events:none; }

.card.monster {
  border-style: dashed;
  border-color: var(--color-current);
  box-shadow: none;
  color: var(--color-current);
}

.value {
  position:relative; z-index:1;
  font-family: var(--font-mono);
  font-size: 1.1rem;
  color: var(--color-pearl);
  align-self: flex-start;
}

.icon { position:absolute; z-index:1; top:50%; left:50%; width:48%; height:48%; transform:translate(-50%,-50%); filter:drop-shadow(0 0 8px currentColor); }
.card-kind { position:relative; z-index:1; align-self:flex-end; color:color-mix(in srgb,currentColor 55%,#fff); font:600 clamp(.45rem,.58vw,.62rem) var(--font-fa); }
</style>
