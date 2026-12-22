<script setup>
import { onUnmounted, ref, watch } from 'vue'

const props = defineProps({ value: { type: Number, required: true } })
const shown = ref(0)
let frame = 0

watch(
  () => props.value,
  (target) => {
    cancelAnimationFrame(frame)
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || document.hidden) return void (shown.value = target)
    const from = shown.value
    const start = performance.now()
    const step = (now) => {
      const t = Math.min(1, (now - start) / 900)
      shown.value = Math.round(from + (target - from) * (1 - (1 - t) ** 3))
      if (t < 1) frame = requestAnimationFrame(step)
    }
    frame = requestAnimationFrame(step)
  },
  { immediate: true },
)
onUnmounted(() => cancelAnimationFrame(frame))
</script>

<template>
  <!-- Les lecteurs d'écran lisent la valeur finale, pas le décompte. -->
  <span aria-hidden="true">{{ shown }}</span>
  <span class="sr-only">{{ value }}</span>
</template>
