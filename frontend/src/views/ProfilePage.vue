<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { api } from '../api.js'
import { session, ui } from '../store.js'
import ItemEditor from '../components/ItemEditor.vue'
import PosterCard from '../components/PosterCard.vue'
import ProfileHeader from '../components/ProfileHeader.vue'
import { vReveal } from '../reveal.js'

// pseudo vide : sa propre liste, ou celle de l'administrateur pour un visiteur.
const props = defineProps({ pseudo: { type: String, default: '' } })

const TABS = [['', 'Tout'], ['anime', 'Animes'], ['serie', 'Séries'], ['film', 'Films']]

const page = reactive({ profil: null, items: [] })
const filters = reactive({ type: '', version: '', sort: 'added' })
const loaded = ref(false)
const failure = ref('')
const editing = ref(undefined) // undefined : fermé, null : ajout, objet : modification
const library = ref()

// Sert seulement à l'affichage : le serveur revérifie chaque modification.
const owner = computed(() => page.profil?.relation === 'moi')

const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

const list = computed(() => {
  const query = normalize(ui.search)
  return page.items
    .filter((i) =>
      (!filters.type || i.type === filters.type) &&
      (!filters.version || i.versions.includes(filters.version)) &&
      normalize(i.title).includes(query))
    .sort((a, b) => (filters.sort === 'title' ? a.title.localeCompare(b.title, 'fr') : b[filters.sort] - a[filters.sort]))
})

const status = computed(() => {
  if (!page.items.length) {
    return owner.value
      ? 'Ta liste est vide. Ajoute le dernier truc que tu as regardé avec « + Ajouter ».'
      : 'Aucun titre pour le moment.'
  }
  return list.value.length ? '' : 'Rien ne correspond à ces filtres.'
})

const toList = () => library.value?.scrollIntoView({ block: 'start' })

function browse(type) {
  filters.type = type
  toList()
}

// La liste est sous le profil : on y descend dès qu'on cherche.
watch(() => ui.search, (query) => query && toList())

async function load() {
  // Pas de rechargement pendant une saisie.
  if (editing.value !== undefined) return
  try {
    const data = await api('GET', '/page' + (props.pseudo ? '?u=' + encodeURIComponent(props.pseudo) : ''))
    Object.assign(page, { profil: data.profil, items: data.items })
    session.moi = data.moi
    loaded.value = true
    failure.value = ''
    document.title = data.profil ? `${data.profil.pseudo} · Déjà Vu` : 'Déjà Vu'
  } catch (e) {
    failure.value = e.message
  }
}

watch(() => loaded.value && !page.profil?.visible, (locked) => (ui.locked = locked), { immediate: true })

// « + Ajouter » de la barre du haut.
watch(() => ui.add && loaded.value && owner.value, (ready) => {
  if (!ready) return
  ui.add = false
  editing.value = null
}, { immediate: true })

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
onUnmounted(() => {
  ui.locked = false
  document.removeEventListener('visibilitychange', onVisible)
})
</script>

<template>
  <p v-if="failure" class="error p-8 text-center" role="alert">Impossible de charger la liste. {{ failure }}</p>
  <p v-else-if="!loaded" class="p-8 text-center text-muted" role="status">Chargement…</p>

  <div v-else-if="!page.profil" class="grid justify-items-center gap-4 p-12 text-center">
    <p class="text-muted">Aucun membre avec ce pseudo.</p>
    <a href="/" class="btn">Retour à l’accueil</a>
  </div>

  <template v-else>
    <ProfileHeader
      :profil="page.profil"
      :items="page.items"
      :owner="owner"
      @photo="page.profil.photo = $event"
      @browse="browse"
      @changed="load"
    />

    <section v-if="page.profil.visible" ref="library" class="min-h-svh scroll-mt-28 px-[clamp(16px,4vw,48px)] pt-6 pb-16 md:scroll-mt-16" :aria-label="owner ? 'Ma liste' : `Liste de ${page.profil.pseudo}`">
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
            <PosterCard :item="item" :owner="owner" @open="editing = item" />
          </div>
        </li>
      </TransitionGroup>
    </section>
  </template>

  <ItemEditor v-if="editing !== undefined" :item="editing" :items="page.items" @close="editing = undefined" @saved="saved" @deleted="deleted" />
</template>
