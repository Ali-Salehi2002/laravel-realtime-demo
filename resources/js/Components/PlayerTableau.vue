<script setup>
import LordCard from './LordCard.vue';

defineProps({
  seatPublic: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
});
defineEmits(['zoom-lord', 'zoom-location']);
</script>

<template>
  <div class="tableau">
    <div v-if="seatPublic.recruited_lords.length" class="tableau-row">
      <div
        v-for="rl in seatPublic.recruited_lords" :key="rl.instance_id"
        class="lord-wrap" :class="rl.status"
        @click.stop="$emit('zoom-lord', rl.lord_slug)"
      >
        <LordCard v-bind="lordDefs[rl.lord_slug] || { name_fa: rl.lord_slug }" />
        <span v-if="rl.status !== 'free'" class="status-tag">{{ rl.status === 'covered' ? 'پوشیده' : 'غیرفعال' }}</span>
      </div>
    </div>
    <div v-if="seatPublic.controlled_locations.length" class="tableau-row">
      <span
        v-for="slug in seatPublic.controlled_locations" :key="slug"
        class="loc-chip" @click.stop="$emit('zoom-location', slug)"
      >
        {{ locationDefs[slug]?.name_fa || slug }}
      </span>
    </div>
    <p v-if="!seatPublic.recruited_lords.length && !seatPublic.controlled_locations.length" class="empty-note">
      هنوز چیزی ندارد
    </p>
  </div>
</template>

<style scoped>
.tableau { display: flex; flex-direction: column; gap: 0.5rem; font-family: var(--font-fa); }
.tableau-row { display: flex; gap: 0.5rem; flex-wrap: wrap; }
.lord-wrap { position: relative; cursor: pointer; transition: transform 0.15s ease; }
.lord-wrap:hover { transform: translateY(-3px); }
.lord-wrap.covered, .lord-wrap.disabled { opacity: 0.45; }
.status-tag { position: absolute; bottom: 2px; left: 2px; right: 2px; font-size: 0.6rem; text-align: center; color: var(--color-amber); background: rgba(5, 10, 15, 0.85); border-radius: 4px; padding: 1px 2px; }
.loc-chip { border: 1px solid var(--color-teal); border-radius: 999px; padding: 0.2rem 0.7rem; font-size: 0.75rem; color: var(--color-teal); cursor: pointer; }
.loc-chip:hover { background: rgba(53, 216, 196, 0.1); }
.empty-note { font-size: 0.78rem; color: var(--color-pearl-dim); }
</style>