<script setup>
import { onMounted, ref, useId } from 'vue'

const props = defineProps({
  title: { type: String, required: true },
  // Fenêtre obligatoire : Échap ne la ferme pas.
  locked: Boolean,
})
const emit = defineEmits(['close'])
const dialog = ref()
const titleId = useId()

function closed() {
  // Certains navigateurs ferment quand même après un second Échap : on rouvre.
  if (props.locked) dialog.value?.showModal()
  else emit('close')
}

onMounted(() => dialog.value.showModal())
</script>

<template>
  <dialog
    ref="dialog"
    :aria-labelledby="titleId"
    class="m-auto max-h-[calc(100dvh-24px)] w-[min(480px,calc(100vw-24px))] rounded bg-surface p-6 text-fg backdrop:bg-black/80"
    @cancel="locked && $event.preventDefault()"
    @close="closed"
  >
    <h2 :id="titleId" class="mb-4 font-title text-3xl uppercase leading-none">{{ title }}</h2>
    <slot />
  </dialog>
</template>
