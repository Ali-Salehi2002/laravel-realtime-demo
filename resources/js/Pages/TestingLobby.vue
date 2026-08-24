<script setup>
import Lobby from './Lobby.vue';

const props = defineProps({
  roomCode: String,
  status: String,
  seats: Array,
  seatIdentity: Object,
  lords: { type: Array, default: () => [] },
  testStartUrl: String,
});
</script>

<template>
  <Lobby v-bind="props" testing-mode />
</template>
