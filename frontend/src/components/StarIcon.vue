<script setup>
// fill : 0 (vide), 0.5 (moitié) ou 1 (pleine).
defineProps({ fill: { type: Number, required: true } })
</script>

<template>
  <span class="relative inline-block text-line" aria-hidden="true">
    ★
    <span class="absolute inset-y-0 left-0 overflow-hidden text-accent" :style="{ width: fill * 100 + '%' }">★</span>
  </span>
</template>
