<script setup>
import { computed } from 'vue';
import GameCard from './GameCard.vue';
import { Icon } from '@iconify/vue';
import { sortHand } from '../cardSort';

const props = defineProps({ seatPublic: { type: Object, required: true }, seatName: { type: String, required: true } });
const emit = defineEmits(['close']);
const sortedAllies = computed(() => sortHand(props.seatPublic.affiliated_allies ?? []));
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <p class="overlay-title"><Icon icon="mdi:account-group-outline" /> هم‌پیمانان معتمد — {{ seatName }}</p>
      <div v-if="seatPublic.affiliated_allies.length" class="allies-row">
        <GameCard v-for="(a, i) in sortedAllies" :key="`${a.race}-${a.value}-${i}`" :race="a.race" :value="a.value" type="ally" />
      </div>
      <p v-else class="empty-note"> خالی </p>
      <button class="btn-outline" @click="emit('close')"><Icon icon="mdi:close" /> بستن</button>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position:fixed; inset:0; padding:16px; background:rgba(0,7,11,.84); backdrop-filter:blur(12px); display:flex; align-items:center; justify-content:center; z-index:70; }
.overlay-panel { position:relative; width:min(92vw,520px); max-height:calc(100dvh - 32px); overflow-y:auto; overscroll-behavior:contain; padding:1.75rem; border:1px solid rgba(77,229,208,.5); border-radius:14px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); font-family:var(--font-fa); text-align:center; box-shadow:0 30px 90px rgba(0,0,0,.68); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.overlay-title { display:flex; align-items:center; justify-content:center; gap:.4rem; font-family:var(--font-display); font-size:1.05rem; color:var(--color-pearl); margin-bottom:1rem; }
.overlay-title svg { color:var(--color-amber); }
.allies-row { display: flex; gap: 0.6rem; flex-wrap: wrap; justify-content: center; margin-bottom: 1.25rem; }
.empty-note { color: var(--color-pearl-dim); font-size: 0.85rem; margin-bottom: 1.25rem; }
.btn-outline { display:inline-flex; align-items:center; justify-content:center; gap:.3rem; background:rgba(77,229,208,.045); color:var(--color-teal); border:1px solid rgba(77,229,208,.62); border-radius:7px; padding:.5rem 1.1rem; cursor:pointer; font-family:var(--font-fa); }
@media (max-height:600px) {
  .overlay-backdrop { padding:8px; }
  .overlay-panel { max-height:calc(100dvh - 16px); padding:.9rem; }
  .overlay-title { margin-bottom:.65rem; }
  .allies-row { gap:.45rem; margin-bottom:.75rem; }
}
</style>
