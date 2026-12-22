<script setup>
import { computed, ref } from 'vue'
import { api } from '../api.js'
import { shrink } from '../images.js'
import { replay } from '../replay.js'
import CountUp from './CountUp.vue'
import EchoText from './EchoText.vue'

const props = defineProps({
  pseudo: { type: String, required: true },
  photo: { type: String, required: true },
  items: { type: Array, required: true },
  owner: Boolean,
})
const emit = defineEmits(['photo', 'browse', 'password'])
const error = ref('')

const name = computed(() => props.pseudo || 'Mon profil')
const latest = computed(() => [...props.items].sort((a, b) => b.added - a.added)[0])
const counts = computed(() =>
  [['anime', 'anime', 'animes'], ['serie', 'série', 'séries'], ['film', 'film', 'films']].map(([type, one, many]) => {
    const value = props.items.filter((i) => i.type === type).length
    return { type, value, label: value > 1 ? many : one }
  }),
)

const ripple = (event) =>
  replay(event.currentTarget, '.ring-echo', () => [
    { transform: 'scale(1)', opacity: 0.9 },
    { transform: 'scale(1.45)', opacity: 0 },
  ], 1000)

async function change(event) {
  const file = event.target.files[0]
  event.target.value = ''
  if (!file) return
  error.value = ''
  try {
    emit('photo', (await api('PUT', '/photo', { photo: await shrink(file, 256, true) })).photo)
  } catch (e) {
    error.value = 'Photo non enregistrée. ' + e.message
  }
}
</script>

<template>
  <section class="relative grid min-h-[78svh] place-items-center overflow-hidden px-4 py-12 text-center">
    <!-- L'affiche du dernier ajout sert de décor. -->
    <div v-if="latest?.image" class="backdrop absolute inset-0" aria-hidden="true">
      <img :key="latest.image" :src="latest.image" alt="" class="drift size-full object-cover">
    </div>

    <div class="hero-exit relative flex w-full flex-col items-center">
      <div class="relative size-32 sm:size-44" @mouseenter="ripple">
        <span class="ring-echo" aria-hidden="true" />
        <span class="ring-echo [animation-delay:650ms]" aria-hidden="true" />
        <div class="pop relative grid size-full place-items-center overflow-hidden rounded-full border-3 border-accent bg-raised font-title text-6xl uppercase text-accent">
          <img v-if="photo" :src="photo" :alt="`Photo de ${name}`" class="size-full object-cover">
          <template v-else>{{ name.slice(0, 1) }}</template>
        </div>
      </div>

      <h2 class="rise mt-6 max-w-full font-title text-6xl uppercase leading-none wrap-anywhere [animation-delay:120ms] sm:text-8xl">
        <EchoText>{{ name }}</EchoText>
      </h2>

      <div class="rise mt-6 flex gap-2 [animation-delay:240ms] sm:gap-6">
        <button
          v-for="count in counts"
          :key="count.type"
          type="button"
          class="min-w-24 cursor-pointer rounded-2xl px-3 py-2 transition hover:-translate-y-1 hover:bg-white/10"
          @click="emit('browse', count.type)"
        >
          <span class="block font-title text-5xl leading-none tabular-nums"><CountUp :value="count.value" /></span>
          <span class="text-sm text-muted">{{ count.label }}</span>
        </button>
      </div>

      <p v-if="latest" class="rise mt-5 max-w-full text-muted [animation-delay:360ms]">
        Dernier ajout : <strong class="text-fg">{{ latest.title }}</strong>
      </p>

      <div class="rise mt-8 flex flex-wrap justify-center gap-3 [animation-delay:480ms]">
        <button type="button" class="btn btn-primary" @click="emit('browse', '')">
          Voir la liste <span class="nudge ml-2" aria-hidden="true">↓</span>
        </button>
        <label v-if="owner" class="btn has-focus-visible:outline-2 has-focus-visible:outline-accent">
          Changer la photo
          <input type="file" accept="image/*" class="sr-only" @change="change">
        </label>
        <button v-if="owner" type="button" class="btn" @click="emit('password')">Mot de passe</button>
      </div>
      <p class="error mt-3" role="alert">{{ error }}</p>
    </div>
  </section>
</template>
