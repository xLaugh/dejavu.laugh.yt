<script setup>
import { computed, ref } from 'vue'
import { api } from '../api.js'
import { profileUrl } from '../router.js'
import { session } from '../store.js'
import { shrink } from '../images.js'
import { replay } from '../replay.js'
import CountUp from './CountUp.vue'
import EchoText from './EchoText.vue'
import FriendActions from './FriendActions.vue'

const props = defineProps({
  // { pseudo, photo, visibility, visible, relation }
  profil: { type: Object, required: true },
  items: { type: Array, required: true },
  owner: Boolean,
})
const emit = defineEmits(['photo', 'browse', 'changed'])
const error = ref('')
const copied = ref(false)

const VISIBILITY = {
  public: 'Ta liste est publique',
  amis: 'Ta liste est visible par tes amis',
  prive: 'Ta liste est privée',
}

const name = computed(() => props.profil.pseudo)
const latest = computed(() => [...props.items].sort((a, b) => b.added - a.added)[0])
const counts = computed(() =>
  [['anime', 'anime', 'animes'], ['serie', 'série', 'séries'], ['film', 'film', 'films']].map(([type, one, many]) => {
    const value = props.items.filter((i) => i.type === type).length
    return { type, value, label: value > 1 ? many : one }
  }),
)

async function copyLink() {
  const url = location.origin + profileUrl(props.profil.pseudo)
  try {
    await navigator.clipboard.writeText(url)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    prompt('Copie ce lien :', url)
  }
}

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
  <section class="relative grid place-items-center overflow-hidden px-4 py-12 text-center" :class="profil.visible ? 'min-h-[78svh]' : 'min-h-[60svh]'">
    <!-- L'affiche du dernier ajout sert de décor. -->
    <div v-if="latest?.image" class="backdrop absolute inset-0" aria-hidden="true">
      <img :key="latest.image" :src="latest.image" alt="" class="drift size-full object-cover">
    </div>

    <div class="hero-exit relative flex w-full flex-col items-center">
      <div class="relative size-32 sm:size-44" @mouseenter="ripple">
        <span class="ring-echo" aria-hidden="true" />
        <span class="ring-echo [animation-delay:650ms]" aria-hidden="true" />
        <div class="pop relative grid size-full place-items-center overflow-hidden rounded-full border-3 border-accent bg-raised font-title text-6xl uppercase text-accent">
          <img v-if="profil.photo" :src="profil.photo" :alt="`Photo de ${name}`" class="size-full object-cover">
          <template v-else>{{ name.slice(0, 1) }}</template>
        </div>
      </div>

      <h2 class="rise mt-6 max-w-full font-title text-6xl uppercase leading-none wrap-anywhere [animation-delay:120ms] sm:text-8xl">
        <EchoText>{{ name }}</EchoText>
      </h2>

      <template v-if="profil.visible">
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
      </template>
      <p v-else class="rise mt-6 max-w-sm text-muted [animation-delay:240ms]">
        <template v-if="profil.relation === 'bloque'">Tu as bloqué ce membre.</template>
        <template v-else-if="session.moi">Cette liste n’est pas visible pour toi.</template>
        <template v-else>Cette liste n’est pas publique. Connecte-toi : si vous êtes amis, tu la verras.</template>
      </p>

      <div class="rise mt-8 flex flex-wrap justify-center gap-3 [animation-delay:480ms]">
        <button v-if="profil.visible" type="button" class="btn btn-primary" @click="emit('browse', '')">
          Voir la liste <span class="nudge ml-2" aria-hidden="true">↓</span>
        </button>
        <template v-if="owner">
          <label class="btn has-focus-visible:outline-2 has-focus-visible:outline-accent">
            Changer la photo
            <input type="file" accept="image/*" class="sr-only" @change="change">
          </label>
          <button type="button" class="btn" @click="copyLink">{{ copied ? 'Lien copié' : 'Copier le lien' }}</button>
        </template>
        <FriendActions v-else-if="session.moi" class="justify-center" :pseudo="profil.pseudo" :relation="profil.relation" @changed="emit('changed')" />
        <button v-else-if="!profil.visible" type="button" class="btn btn-primary" @click="session.loginOpen = true">Se connecter</button>
      </div>
      <p v-if="owner && profil.visibility" class="mt-4 text-sm text-muted">
        {{ VISIBILITY[profil.visibility] }} · <a href="/parametres" class="underline underline-offset-4 hover:text-fg">modifier</a>
      </p>
      <p class="error mt-3" role="alert">{{ error }}</p>
    </div>
  </section>
</template>
