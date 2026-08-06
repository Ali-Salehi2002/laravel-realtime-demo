<!-- Save as resources/js/Components/CreatureIcon.vue -->
<script setup>
defineProps({
  race: { type: String, required: true },
});
</script>

<template>
  <svg class="creature-icon" viewBox="0 0 64 64" aria-hidden="true">
    <g v-if="race === 'octopus'" class="line-art">
      <path d="M19 32v-7c0-9 5-15 13-15s13 6 13 15v7" />
      <path d="M19 30c0 7-7 8-7 15 0 4 3 7 7 7 5 0 7-4 7-9v-7" />
      <path d="M26 35v11c0 5 3 8 7 8s7-3 7-8V35" />
      <path d="M40 36v7c0 5 2 9 7 9 4 0 7-3 7-7 0-7-9-8-9-15" />
      <circle class="eye" cx="27" cy="25" r="1.4" /><circle class="eye" cx="37" cy="25" r="1.4" />
    </g>
    <g v-else-if="race === 'crab'" class="line-art">
      <path d="M18 34c1-9 6-14 14-14s13 5 14 14c-3 8-8 12-14 12s-11-4-14-12Z" />
      <path d="m19 30-8-5-5 4 4 7 8 1M45 30l8-5 5 4-4 7-8 1" />
      <path d="m19 38-9 5m12 1-7 7m30-13 9 5m-12 1 7 7" />
      <circle class="eye" cx="26" cy="30" r="1.5" /><circle class="eye" cx="38" cy="30" r="1.5" />
    </g>
    <g v-else-if="race === 'seahorse'" class="line-art">
      <path d="M39 12c-10-3-18 3-17 12 1 7 8 8 11 13 3 6-1 13-7 12-5-1-6-8-1-11 4-2 8 1 7 5" />
      <path d="M39 12c6 2 8 7 5 11l-8 1c-2 5-1 10 3 14" />
      <path d="m42 16 7 3-5 4M23 28l-7 4 8 3" />
      <circle class="eye" cx="38" cy="17" r="1.5" />
    </g>
    <g v-else-if="race === 'jellyfish'" class="line-art">
      <path d="M13 32c0-13 8-22 19-22s19 9 19 22H13Z" />
      <path d="M17 32c0 5 4 5 4 10s-4 5-4 11M27 32v18M37 32v10c0 5 5 5 5 10M47 32v17" />
      <path class="soft" d="M19 25c3-5 7-8 13-8s10 3 13 8" />
    </g>
    <g v-else class="line-art">
      <path d="M45 43c7-7 8-19 2-27-7-9-21-10-29-2-9 8-8 22 0 30 6 6 17 7 24 2" />
      <path d="M38 37c5-4 6-11 2-16-4-5-12-5-16 0-4 4-3 11 1 15 3 3 8 3 11 1 3-3 3-7 1-9-2-3-6-3-8 0-2 2-1 5 1 7" />
      <path d="M44 42c5 1 9 4 12 8M43 44c2 5 1 9-1 12M47 40c5-1 8 0 11 2" />
    </g>
  </svg>
</template>

<style scoped>
.creature-icon { width:47px; height:47px; overflow:visible; }
.line-art { fill:none; stroke:currentColor; stroke-width:2.2; stroke-linecap:round; stroke-linejoin:round; }
.eye { fill:currentColor; stroke:none; }
.soft { opacity:.45; }
</style>
