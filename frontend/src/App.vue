<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch, watchEffect } from 'vue'
import { api } from './api.js'
import EchoText from './components/EchoText.vue'
import ItemEditor from './components/ItemEditor.vue'
import LoginDialog from './components/LoginDialog.vue'
import PasswordDialog from './components/PasswordDialog.vue'
import PosterCard from './components/PosterCard.vue'
import ProfileHeader from './components/ProfileHeader.vue'
import { vReveal } from './reveal.js'

const TABS = [['', 'Tout'], ['anime', 'Animes'], ['serie', 'Séries'], ['film', 'Films']]

// "connecte" sert seulement à l'affichage : le serveur revérifie chaque modification.
const page = reactive({ pseudo: '', photo: '', connecte: false, aChanger: false, items: [] })
const passwordOpen = ref(false)
const filters = reactive({ search: '', type: '', version: '', sort: 'added' })
const loaded = ref(false)
const failure = ref('')
const editing = ref(undefined) // undefined : fermé, null : ajout, objet : modification
const loginOpen = ref(false)
const library = ref()

const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

const list = computed(() => {
  const query = normalize(filters.search)
  return page.items
    .filter((i) =>
      (!filters.type || i.type === filters.type) &&
      (!filters.version || i.versions.includes(filters.version)) &&
      normalize(i.title).includes(query))
    .sort((a, b) => (filters.sort === 'title' ? a.title.localeCompare(b.title, 'fr') : b[filters.sort] - a[filters.sort]))
})

const status = computed(() => {
  if (!page.items.length) {
    return page.connecte
      ? 'Ta liste est vide. Ajoute le dernier truc que tu as regardé avec « + Ajouter ».'
      : 'Aucun titre pour le moment.'
  }
  return list.value.length ? '' : 'Rien ne correspond à ces filtres.'
})

watchEffect(() => {
  document.title = page.pseudo ? `${page.pseudo} · Déjà Vu` : 'Déjà Vu'
})

const toList = () => library.value?.scrollIntoView({ block: 'start' })
const toTop = () => window.scrollTo({ top: 0 })

function browse(type) {
  filters.type = type
  toList()
}

// La liste est sous le profil : on y descend dès qu'on cherche.
watch(() => filters.search, (query) => query && toList())

async function load() {
  // Pas de rechargement pendant une saisie.
  if (editing.value !== undefined) return
  try {
    Object.assign(page, await api('GET', '/page'))
    loaded.value = true
    failure.value = ''
  } catch (e) {
    failure.value = e.message
  }
}

async function connected() {
  loginOpen.value = false
  await load()
}

async function logout() {
  passwordOpen.value = false
  await api('POST', '/deconnexion').catch(() => {})
  await load()
}

async function passwordChanged() {
  passwordOpen.value = false
  await load()
}

function saved(item) {
  page.items = page.items.filter((i) => i.id !== item.id).concat(item)
  editing.value = undefined
}

function deleted(id) {
  page.items = page.items.filter((i) => i.id !== id)
  editing.value = undefined
}

// Recharge au retour sur l'onglet, pour voir les ajouts faits sur un autre appareil.
const onVisible = () => !document.hidden && load()
onMounted(() => {
  document.addEventListener('visibilitychange', onVisible)
  load()
})
onUnmounted(() => document.removeEventListener('visibilitychange', onVisible))
</script>

<template>
  <header class="sticky top-0 z-20 grid grid-cols-[1fr_auto] items-center gap-3 bg-bg px-[clamp(16px,4vw,48px)] py-3 md:grid-cols-[1fr_auto_1fr]">
    <h1 class="justify-self-start font-title text-3xl uppercase leading-none">
      <button type="button" class="cursor-pointer uppercase" @click="toTop">
        <EchoText>Déjà <span class="text-accent">Vu</span></EchoText>
      </button>
    </h1>

    <label class="order-3 col-span-2 flex w-full max-w-64 items-center gap-2 justify-self-center rounded-full border border-transparent bg-white/8 px-3 text-muted transition-colors focus-within:border-accent focus-within:bg-black md:order-none md:col-span-1 md:w-64">
      <svg viewBox="0 0 24 24" class="size-4 flex-none" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
        <circle cx="11" cy="11" r="7" />
        <path d="m20 20-4-4" stroke-linecap="round" />
      </svg>
      <input v-model="filters.search" type="search" class="h-9 w-full min-w-0 bg-transparent text-sm text-fg outline-none" placeholder="Rechercher" aria-label="Chercher un titre">
    </label>

    <div class="flex gap-2 justify-self-end">
      <template v-if="page.connecte">
        <button type="button" class="btn" @click="logout">Quitter</button>
        <button type="button" class="btn btn-primary" @click="editing = null">+ Ajouter</button>
      </template>
      <button v-else-if="loaded" type="button" class="btn" @click="loginOpen = true">Se connecter</button>
    </div>
  </header>

  <main>
    <p v-if="failure" class="error p-8 text-center" role="alert">Impossible de charger la liste. {{ failure }}</p>
    <p v-else-if="!loaded" class="p-8 text-center text-muted" role="status">Chargement…</p>

    <template v-else>
      <ProfileHeader
        :pseudo="page.pseudo"
        :photo="page.photo"
        :items="page.items"
        :owner="page.connecte"
        @photo="page.photo = $event"
        @browse="browse"
        @password="passwordOpen = true"
      />

      <section ref="library" class="min-h-svh scroll-mt-28 px-[clamp(16px,4vw,48px)] pt-6 pb-16 md:scroll-mt-16" aria-label="Ma liste">
        <div class="mb-8 flex flex-wrap items-center gap-3">
          <div class="mr-auto flex w-full justify-between sm:w-auto" role="group" aria-label="Catégorie">
            <button
              v-for="[value, name] in TABS"
              :key="value"
              type="button"
              class="relative min-h-10 cursor-pointer px-3 font-title text-2xl font-bold uppercase transition-colors after:absolute after:inset-x-2 after:bottom-0 after:h-0.75 after:bg-accent after:transition-transform after:duration-300"
              :class="filters.type === value ? 'text-fg after:scale-x-100' : 'text-muted after:scale-x-0 hover:text-fg'"
              :aria-pressed="filters.type === value"
              @click="filters.type = value"
            >
              {{ name }}
            </button>
          </div>
          <select v-model="filters.version" class="btn flex-1 font-normal normal-case sm:flex-none" aria-label="Version">
            <option value="">Toutes les versions</option>
            <option>VF</option>
            <option>VOSTFR</option>
            <option>VO</option>
          </select>
          <select v-model="filters.sort" class="btn flex-1 font-normal normal-case sm:flex-none" aria-label="Trier">
            <option value="added">Ajouts récents</option>
            <option value="stars">Mieux notés</option>
            <option value="title">Titre A à Z</option>
          </select>
        </div>

        <p class="mb-4 text-muted empty:hidden" role="status">{{ status }}</p>
        <TransitionGroup tag="ul" move-class="transition-transform duration-500 ease-out" class="grid grid-cols-2 gap-x-5 gap-y-8 sm:grid-cols-[repeat(auto-fill,minmax(170px,1fr))]">
          <li v-for="(item, index) in list" :key="item.id">
            <div v-reveal :style="{ '--delay': `${(index % 6) * 70}ms` }">
              <PosterCard :item="item" :owner="page.connecte" @open="editing = item" />
            </div>
          </li>
        </TransitionGroup>
      </section>
    </template>
  </main>

  <LoginDialog v-if="loginOpen" @close="loginOpen = false" @connected="connected" />
  <PasswordDialog
    v-if="page.aChanger || passwordOpen"
    :forced="page.aChanger"
    @close="passwordOpen = false"
    @changed="passwordChanged"
    @logout="logout"
  />
  <ItemEditor v-if="editing !== undefined" :item="editing" :items="page.items" @close="editing = undefined" @saved="saved" @deleted="deleted" />
</template>
