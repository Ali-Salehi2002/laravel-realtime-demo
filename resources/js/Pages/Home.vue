<script setup>
defineProps({ message: String });
</script>

<template>
  <div style="padding:2rem; font-family:sans-serif;">
    <h1>Abyss</h1>
    <p>{{ message }}</p>
  </div>
</template>