
<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';
import { useAllyDefinitions } from '../allyDefinitions';

const props = defineProps({
  race: { type: String, default: null }, // octopus | crab | seahorse | jellyfish | nautilus | null (monster)
  value: { type: Number, default: null },
  type: { type: String, default: 'ally' },
  imagePath: { type: String, default: null },
});

const { allyDefinitions } = useAllyDefinitions();
const MONSTER_IMAGE_PATH = '/allys/abyssal-monster-ally.webp';

const raceColor = computed(() => (props.race ? `var(--race-${props.race})` : 'var(--color-current)'));
const allyDefinition = computed(() => (props.race ? allyDefinitions.value[props.race] : null));
const allyImage = computed(() => (
  props.imagePath || (props.type === 'monster' ? MONSTER_IMAGE_PATH : allyDefinition.value?.image_path) || null
));
const allyName = computed(() => (
  props.type === 'monster' ? 'هیولا' : (allyDefinition.value?.name_fa || props.race || 'هم‌پیمان')
));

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
  <div class="game-card card" :class="type" :style="{ '--race-glow': raceColor, color: raceColor }">
    <img
      v-if="allyImage"
      class="card-art"
      :src="allyImage"
      :alt="allyName"
      loading="lazy"
      decoding="async"
    >
    <span v-if="allyImage" class="card-art-shade" aria-hidden="true" />
    <span class="card-rim" aria-hidden="true" />
    <span v-if="value !== null" class="value" dir="ltr"><span>{{ value }}</span></span>
    <Icon v-if="!allyImage" :icon="iconName" class="icon" width="48" height="48" />
    <span v-if="type === 'monster'" class="card-kind">هیولا</span>
  </div>
</template>

<style scoped>
.card {
  width: 88px;
  height: 124px;
  container-type: inline-size;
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
.card-art { position:absolute; inset:0; z-index:0; width:100%; height:100%; object-fit:cover; object-position:center; }
.card-art-shade { position:absolute; inset:0; z-index:1; background:linear-gradient(180deg,rgba(0,5,8,.08) 48%,rgba(0,5,8,.32) 100%); pointer-events:none; }
.card-rim { position:absolute; inset:4px; z-index:2; border:1px solid color-mix(in srgb,var(--race-glow) 42%,rgba(255,255,255,.4)); border-radius:6px; box-shadow:inset 0 0 8px rgba(0,0,0,.28); pointer-events:none; }

.card.monster {
  border-style: dashed;
  border-color: var(--color-current);
  box-shadow: none;
  color: var(--color-current);
}

.value {
  position:absolute;
  top:5px;
  right:5px;
  z-index:3;
  width:clamp(23px,32%,29px);
  aspect-ratio:1;
  display:grid;
  place-items:center;
  border:1px solid rgba(255,224,143,.96);
  border-radius:50%;
  background:radial-gradient(circle at 35% 28%,rgba(35,48,49,.98),rgba(2,9,13,.96) 72%);
  box-shadow:0 2px 8px rgba(0,0,0,.72),0 0 0 1px rgba(0,0,0,.32),inset 0 1px rgba(255,255,255,.16);
  color:#fff8e8;
  font:900 clamp(.74rem,19cqw,1rem)/1 var(--font-mono);
  font-variant-numeric:tabular-nums;
  text-shadow:0 1px 2px #000;
}
.value > span { display:block; line-height:1; transform:translateY(.045em); }

.icon { position:absolute; z-index:1; top:50%; left:50%; width:48%; height:48%; transform:translate(-50%,-50%); filter:drop-shadow(0 0 8px currentColor); }
.card-kind { position:relative; z-index:1; align-self:flex-end; color:color-mix(in srgb,currentColor 55%,#fff); font:600 clamp(.52rem,.58vw,.62rem) var(--font-fa); }
</style>
