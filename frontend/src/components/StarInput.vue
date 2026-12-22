<script setup>
import { ref } from 'vue'
import StarIcon from './StarIcon.vue'

const model = defineModel({ type: Number, required: true })
const hover = ref(0)

const fill = (star) => Math.min(1, Math.max(0, (hover.value || model.value) - (star - 1)))
const text = (value) => value.toLocaleString('fr-FR')
</script>

<template>
  <fieldset>
    <legend class="label">Ma note</legend>
    <div class="flex items-center">
      <div class="flex" @mouseleave="hover = 0">
        <!-- Chaque étoile a deux zones : la moitié gauche et la moitié droite. -->
        <span v-for="star in 5" :key="star" class="relative rounded px-1 text-4xl leading-none has-focus-visible:outline-2 has-focus-visible:outline-accent">
          <StarIcon :fill="fill(star)" />
          <label
            v-for="value in [star - 0.5, star]"
            :key="value"
            class="absolute inset-y-0 w-1/2 cursor-pointer"
            :class="value === star ? 'right-0' : 'left-0'"
            :title="`${text(value)} sur 5`"
            @mouseenter="hover = value"
          >
            <input v-model="model" type="radio" name="stars" :value="value" class="sr-only" :aria-label="`${text(value)} sur 5`">
          </label>
        </span>
      </div>
      <span class="ml-3 text-sm text-muted tabular-nums">{{ hover || model ? `${text(hover || model)} / 5` : 'Pas noté' }}</span>
    </div>
  </fieldset>
</template>
