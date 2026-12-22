<script setup>
import { ref } from 'vue'

const model = defineModel({ type: Number, required: true })
const hover = ref(0)
</script>

<template>
  <fieldset>
    <legend class="label">Ma note</legend>
    <div class="flex" @mouseleave="hover = 0">
      <label
        v-for="n in 5"
        :key="n"
        :title="`${n} sur 5`"
        class="cursor-pointer rounded px-1 text-4xl leading-none has-focus-visible:outline-2 has-focus-visible:outline-accent"
        :class="n <= (hover || model) ? 'text-accent' : 'text-line'"
        @mouseenter="hover = n"
      >
        <input v-model="model" type="radio" name="stars" :value="n" class="sr-only" :aria-label="`${n} sur 5`">
        <span aria-hidden="true">★</span>
      </label>
    </div>
  </fieldset>
</template>
