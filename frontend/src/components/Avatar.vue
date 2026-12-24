<script setup>
defineProps({
  pseudo: { type: String, required: true },
  photo: { type: String, default: '' },
})
</script>

<template>
  <span class="grid flex-none place-items-center overflow-hidden rounded-full bg-raised font-title uppercase text-accent">
    <img v-if="photo" :src="photo" alt="" class="size-full object-cover">
    <template v-else>{{ pseudo.slice(0, 1) }}</template>
  </span>
</template>
