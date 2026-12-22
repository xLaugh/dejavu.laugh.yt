<script setup>
import { computed, nextTick, onUnmounted, reactive, ref } from 'vue'
import { api } from '../api.js'
import { shrink } from '../images.js'
import { findSeasons, seasonsOf, simplify, suggest } from '../search.js'
import BaseDialog from './BaseDialog.vue'
import StarInput from './StarInput.vue'

const props = defineProps({
  item: { type: Object, default: null },
  // Toute la liste, pour ne pas créer deux fois la même fiche.
  items: { type: Array, default: () => [] },
})
const emit = defineEmits(['close', 'saved', 'deleted'])

const TYPES = [['anime', 'Anime'], ['serie', 'Série'], ['film', 'Film']]
const VERSIONS = ['VF', 'VOSTFR', 'VO']

const form = reactive({
  title: props.item?.title ?? '',
  type: props.item?.type ?? 'anime',
  stars: props.item?.stars ?? 0,
  versions: [...(props.item?.versions ?? [])],
  seasons: [...(props.item?.seasons ?? [])],
  image: props.item?.image ?? '',
})
// En ajout : fiche déjà présente que l'on complète au lieu d'en créer une seconde.
const existing = ref(null)
const known = ref(0) // nombre de saisons connues pour le titre choisi
const years = ref({})
const loadingSeasons = ref(false)
const seasonCount = computed(() => Math.max(1, known.value, ...form.seasons))
const allChecked = computed(() => form.seasons.length === seasonCount.value)
let seasonTicket = 0
const link = ref(form.image.startsWith('https://') ? form.image : '')
const error = ref('')
const suggestions = ref([])
const active = ref(-1)
const hint = ref('')
const list = ref()
let timer = 0
let latest = 0 // numéro de la dernière recherche : les réponses en retard sont ignorées

function choose(image) {
  form.image = image
  link.value = image.startsWith('https://') ? image : ''
}

function closeList() {
  clearTimeout(timer)
  latest++
  suggestions.value = []
  active.value = -1
  hint.value = ''
}

// Suggestions pendant la frappe, après une courte pause.
function typed() {
  closeList()
  // Le titre change : on ne complète plus la fiche trouvée, et ses saisons ne valent plus.
  if (existing.value) release()
  forgetSeasons()
  if (form.title.trim().length >= 2) timer = setTimeout(search, 500)
}

async function search() {
  closeList()
  const query = form.title.trim()
  if (!query) return void (hint.value = 'Écris d’abord le titre.')
  const ticket = latest
  hint.value = 'Recherche…'
  try {
    const found = await suggest(query)
    if (ticket !== latest) return
    suggestions.value = found
    hint.value = found.partial
      ? 'Une des sources n’a pas répondu : relance la recherche s’il manque quelque chose.'
      : found.length ? '' : 'Aucune suggestion. Essaie le titre original ou en anglais.'
    await nextTick()
    list.value?.scrollIntoView({ block: 'nearest' })
  } catch {
    if (ticket === latest) hint.value = 'La recherche n’a pas répondu. Vérifie ta connexion.'
  }
}

function forgetSeasons() {
  seasonTicket++
  known.value = 0
  years.value = {}
  loadingSeasons.value = false
}

// Affiche le nombre de saisons trouvé. Les cases cochées restent le choix du propriétaire.
async function loadSeasons(fetchList) {
  const ticket = seasonTicket
  loadingSeasons.value = true
  try {
    const list = await fetchList()
    if (ticket !== seasonTicket) return
    known.value = Math.max(known.value, ...list.map((s) => s.number))
    years.value = Object.fromEntries(list.map((s) => [s.number, s.year]))
  } catch {
    // Sans réponse, les saisons s'ajoutent à la main.
  }
  if (ticket === seasonTicket) loadingSeasons.value = false
}

// À l'ouverture d'une fiche enregistrée.
if (props.item && props.item.type !== 'film') {
  loadSeasons(() => findSeasons(props.item.title, props.item.type))
}

function release() {
  existing.value = null
  Object.assign(form, { stars: 0, versions: [], seasons: [] })
  choose('')
}

// Un choix remplit le titre, la catégorie et l'affiche, puis propose les saisons.
async function pick(suggestion) {
  closeList()
  forgetSeasons()
  if (existing.value) release()
  form.title = suggestion.title.slice(0, 200)
  form.type = suggestion.type
  // Comparaison sur tous les noms connus : la fiche existante peut porter le titre anglais.
  const names = suggestion.names.map(simplify)
  const same = !props.item && props.items.find((i) => i.type === suggestion.type && names.includes(simplify(i.title)))
  if (same) {
    existing.value = same
    form.title = same.title
    Object.assign(form, { stars: same.stars, versions: [...same.versions], seasons: [...same.seasons] })
  } else if (!props.item) {
    form.seasons = []
  }
  choose(same?.image || suggestion.image)

  if (suggestion.tvmaze) await loadSeasons(() => seasonsOf(suggestion.tvmaze))
}

function toggleAll() {
  form.seasons = allChecked.value ? [] : Array.from({ length: seasonCount.value }, (_, i) => i + 1)
}

async function keys(event) {
  const count = suggestions.value.length
  if (!count) return
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()
    const step = event.key === 'ArrowDown' ? 1 : -1
    active.value = active.value < 0 && step < 0 ? count - 1 : (active.value + step + count) % count
    await nextTick()
    list.value?.children[active.value]?.scrollIntoView({ block: 'nearest' })
  } else if (event.key === 'Enter' && active.value >= 0) {
    event.preventDefault()
    pick(suggestions.value[active.value])
  } else if (event.key === 'Escape') {
    // Échap ferme d'abord la liste, pas la fenêtre.
    event.preventDefault()
    closeList()
  }
}

onUnmounted(() => clearTimeout(timer))

async function pickFile(event) {
  const file = event.target.files[0]
  if (!file) return
  try {
    choose(await shrink(file, 460))
  } catch {
    error.value = 'Ce fichier n’est pas une image lisible.'
  }
}

async function save() {
  const current = props.item ?? existing.value
  const id = current?.id ?? Date.now().toString(36) + Math.random().toString(36).slice(2, 8)
  try {
    emit('saved', await api('PUT', '/items/' + id, { ...form, added: current?.added }))
  } catch (e) {
    error.value = 'Non enregistré. ' + e.message
  }
}

async function remove() {
  if (!confirm(`Supprimer « ${props.item.title} » de ta liste ?`)) return
  try {
    await api('DELETE', '/items/' + props.item.id)
    emit('deleted', props.item.id)
  } catch (e) {
    error.value = 'Non supprimé. ' + e.message
  }
}
</script>

<template>
  <BaseDialog :title="item ? 'Modifier' : 'Ajouter'" @close="emit('close')">
    <form method="post" class="grid gap-4" @submit.prevent="save">
      <div>
        <label class="label" for="item-title">Titre</label>
        <input
          id="item-title"
          v-model="form.title"
          name="title"
          class="input text-base"
          required
          maxlength="200"
          autocomplete="off"
          role="combobox"
          aria-autocomplete="list"
          aria-controls="suggestions"
          :aria-expanded="suggestions.length > 0"
          :aria-activedescendant="active >= 0 ? 'suggestion-' + active : undefined"
          @input="typed"
          @keydown="keys"
        >
        <p class="mt-1 text-sm text-muted empty:hidden" role="status">{{ hint }}</p>
        <ul v-show="suggestions.length" id="suggestions" ref="list" role="listbox" class="mt-2 max-h-72 overflow-y-auto rounded-lg border border-line bg-bg">
          <li
            v-for="(suggestion, index) in suggestions"
            :id="'suggestion-' + index"
            :key="suggestion.type + suggestion.title + suggestion.image"
            role="option"
            :aria-selected="active === index"
            class="flex cursor-pointer items-center gap-3 p-2"
            :class="{ 'bg-raised': active === index }"
            @mouseenter="active = index"
            @click="pick(suggestion)"
          >
            <img v-if="suggestion.image" :src="suggestion.image" alt="" loading="lazy" class="h-18 w-12 flex-none rounded object-cover">
            <span v-else class="grid h-18 w-12 flex-none place-items-center rounded bg-raised font-title uppercase text-muted" aria-hidden="true">
              {{ suggestion.title.slice(0, 2) }}
            </span>
            <span class="min-w-0">
              <span class="block font-bold wrap-anywhere">{{ suggestion.title }}</span>
              <span class="block text-sm text-muted">
                <!-- Le titre d'origine aide à reconnaître l'œuvre quand le nom français diffère. -->
                {{ [TYPES.find(([value]) => value === suggestion.type)[1], suggestion.year, suggestion.original].filter(Boolean).join(' · ') }}
              </span>
            </span>
          </li>
        </ul>
        <p v-if="existing" class="mt-2 text-sm text-accent" role="status">
          Déjà dans ta liste : tu complètes la fiche existante.
        </p>
      </div>

      <fieldset>
        <legend class="label">Catégorie</legend>
        <div class="flex flex-wrap gap-2">
          <label v-for="[value, name] in TYPES" :key="value">
            <input v-model="form.type" type="radio" name="type" :value="value" class="peer sr-only">
            <span class="chip">{{ name }}</span>
          </label>
        </div>
      </fieldset>

      <fieldset v-if="form.type !== 'film'">
        <legend class="label">Saisons regardées</legend>
        <div class="flex flex-wrap gap-2">
          <label v-for="n in seasonCount" :key="n" :title="years[n] ? `Saison ${n} (${years[n]})` : `Saison ${n}`">
            <input v-model="form.seasons" type="checkbox" name="seasons" :value="n" class="peer sr-only" :aria-label="`Saison ${n}`">
            <span class="chip tabular-nums">S{{ n }}</span>
          </label>
          <button v-if="seasonCount > 2" type="button" class="btn" @click="toggleAll">{{ allChecked ? 'Aucune' : 'Toutes' }}</button>
          <button v-if="seasonCount < 99" type="button" class="btn" @click="known = seasonCount + 1">+ Saison</button>
        </div>
        <p class="mt-1 text-sm text-muted empty:hidden" role="status">{{ loadingSeasons ? 'Recherche des saisons…' : '' }}</p>
      </fieldset>

      <fieldset>
        <legend class="label">Version regardée</legend>
        <div class="flex flex-wrap gap-2">
          <label v-for="version in VERSIONS" :key="version">
            <input v-model="form.versions" type="checkbox" name="versions" :value="version" class="peer sr-only">
            <span class="chip">{{ version }}</span>
          </label>
        </div>
      </fieldset>

      <StarInput v-model="form.stars" />

      <fieldset>
        <legend class="label">Affiche</legend>
        <div class="flex flex-wrap gap-3">
          <img v-if="form.image" :src="form.image" alt="Aperçu de l'affiche" class="aspect-2/3 w-20 object-cover">
          <div class="flex min-w-48 flex-1 flex-wrap content-start gap-2">
            <button type="button" class="btn" @click="search">Chercher l'affiche</button>
            <label class="btn has-focus-visible:outline-2 has-focus-visible:outline-accent">
              Choisir un fichier
              <input type="file" accept="image/*" class="sr-only" @change="pickFile">
            </label>
            <input
              v-model="link"
              type="url"
              class="input"
              placeholder="ou coller un lien https://"
              aria-label="Lien de l'image"
              @change="form.image = link.startsWith('https://') ? link : ''"
            >
          </div>
        </div>
      </fieldset>

      <p class="error" role="alert">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button v-if="item" type="button" class="btn mr-auto text-danger" @click="remove">Supprimer</button>
        <button type="button" class="btn" @click="emit('close')">Annuler</button>
        <button class="btn btn-primary">Enregistrer</button>
      </div>
    </form>
  </BaseDialog>
</template>
