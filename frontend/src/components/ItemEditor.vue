<script setup>
import { reactive, ref } from 'vue'
import { api } from '../api.js'
import { findPosters, shrink } from '../images.js'
import BaseDialog from './BaseDialog.vue'
import StarInput from './StarInput.vue'

const props = defineProps({ item: { type: Object, default: null } })
const emit = defineEmits(['close', 'saved', 'deleted'])

const TYPES = [['anime', 'Anime'], ['serie', 'Série'], ['film', 'Film']]
const VERSIONS = ['VF', 'VOSTFR', 'VO']

const form = reactive({
  title: props.item?.title ?? '',
  type: props.item?.type ?? 'anime',
  stars: props.item?.stars ?? 0,
  versions: [...(props.item?.versions ?? [])],
  image: props.item?.image ?? '',
})
const link = ref(form.image.startsWith('https://') ? form.image : '')
const posters = ref([])
const error = ref('')
const searching = ref(false)

function choose(image) {
  form.image = image
  link.value = image.startsWith('https://') ? image : ''
  posters.value = []
}

async function search() {
  error.value = ''
  if (!form.title.trim()) return void (error.value = 'Écris d’abord le titre.')
  if (form.type === 'film') {
    return void (error.value = 'La recherche automatique ne couvre pas les films : choisis un fichier ou colle un lien.')
  }
  searching.value = true
  try {
    posters.value = await findPosters(form.title.trim(), form.type)
    if (!posters.value.length) error.value = 'Aucune affiche trouvée. Essaie le titre original.'
  } catch {
    error.value = 'La recherche n’a pas répondu. Vérifie ta connexion.'
  }
  searching.value = false
}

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
  const id = props.item?.id ?? Date.now().toString(36) + Math.random().toString(36).slice(2, 8)
  try {
    emit('saved', await api('PUT', '/items/' + id, { ...form, added: props.item?.added }))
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
      <label class="label">
        Titre
        <input v-model="form.title" name="title" class="input mt-1 text-base" required maxlength="200" autocomplete="off">
      </label>

      <fieldset>
        <legend class="label">Catégorie</legend>
        <div class="flex flex-wrap gap-2">
          <label v-for="[value, name] in TYPES" :key="value">
            <input v-model="form.type" type="radio" name="type" :value="value" class="peer sr-only">
            <span class="chip">{{ name }}</span>
          </label>
        </div>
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
            <button type="button" class="btn" :disabled="searching" @click="search">Chercher l'affiche</button>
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

      <ul v-if="posters.length" class="flex gap-2 overflow-x-auto">
        <li v-for="poster in posters" :key="poster.image" class="w-24 flex-none">
          <button type="button" class="btn h-full w-full flex-col justify-start p-1 text-xs font-normal" @click="choose(poster.image)">
            <img :src="poster.image" alt="" class="aspect-2/3 w-full object-cover">
            {{ poster.title }}
          </button>
        </li>
      </ul>

      <p class="error" role="alert">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button v-if="item" type="button" class="btn mr-auto text-danger" @click="remove">Supprimer</button>
        <button type="button" class="btn" @click="emit('close')">Annuler</button>
        <button class="btn btn-primary">Enregistrer</button>
      </div>
    </form>
  </BaseDialog>
</template>
