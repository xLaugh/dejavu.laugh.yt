<script setup>
import { ref } from 'vue'
import { api } from '../api.js'
import { go, profileUrl } from '../router.js'
import { refreshSession, session } from '../store.js'
import PasswordDialog from '../components/PasswordDialog.vue'

const CHOICES = [
  ['public', 'Public', 'Tout le monde voit ta liste, même sans compte. Tes ajouts apparaissent sur la page d’accueil.'],
  ['amis', 'Amis', 'Seuls tes amis la voient.'],
  ['prive', 'Privé', 'Toi seul la vois.'],
]

const visibility = ref(session.moi.visibility)
const status = ref('')
const failure = ref('')
const passwordOpen = ref(false)
const password = ref('')
const deleteError = ref('')

async function changeVisibility() {
  status.value = ''
  failure.value = ''
  try {
    await api('PUT', '/profil', { visibility: visibility.value })
    session.moi.visibility = visibility.value
    status.value = 'Enregistré.'
  } catch (e) {
    visibility.value = session.moi.visibility
    failure.value = e.message
  }
}

async function remove() {
  if (!confirm('Supprimer ton compte, ta liste et tes amis ? C’est définitif.')) return
  deleteError.value = ''
  try {
    await api('DELETE', '/compte', { motDePasse: password.value })
    go('/')
    await refreshSession()
  } catch (e) {
    deleteError.value = e.message
  }
}

function passwordChanged() {
  passwordOpen.value = false
  status.value = 'Mot de passe changé.'
}
</script>

<template>
  <section class="mx-auto grid w-full max-w-xl gap-10 px-4 py-10">
    <h2 class="font-title text-5xl uppercase leading-none">Paramètres</h2>

    <fieldset>
      <legend class="mb-3 font-title text-2xl uppercase">Qui voit ma liste</legend>
      <div class="grid gap-2">
        <label v-for="[value, name, text] in CHOICES" :key="value" class="flex cursor-pointer items-start gap-3 rounded bg-surface p-3 has-checked:outline-2 has-checked:outline-accent has-focus-visible:outline-2">
          <input v-model="visibility" type="radio" name="visibility" :value="value" class="mt-1.5 accent-accent" @change="changeVisibility">
          <span>
            <span class="block font-bold">{{ name }}</span>
            <span class="block text-sm text-muted">{{ text }}</span>
          </span>
        </label>
      </div>
      <p class="mt-2 text-sm text-muted">
        Ton pseudo et ta photo restent visibles des membres, pour qu’ils puissent te demander en ami.
        Adresse de ta liste : <a :href="profileUrl(session.moi.pseudo)" class="underline underline-offset-4 hover:text-fg">{{ profileUrl(session.moi.pseudo) }}</a>
      </p>
      <p class="mt-1 text-sm text-accent empty:hidden" role="status">{{ status }}</p>
      <p class="error mt-1" role="alert">{{ failure }}</p>
    </fieldset>

    <div>
      <h3 class="mb-3 font-title text-2xl uppercase">Mot de passe</h3>
      <button type="button" class="btn" @click="passwordOpen = true">Changer le mot de passe</button>
    </div>

    <div>
      <h3 class="mb-3 font-title text-2xl uppercase">Supprimer mon compte</h3>
      <p v-if="session.moi.admin" class="text-muted">Ce compte administre le site : il ne peut pas être supprimé ici.</p>
      <form v-else method="post" class="grid justify-items-start gap-3" @submit.prevent="remove">
        <p class="text-muted">Ta liste, ta photo et tes amis sont effacés. C’est définitif.</p>
        <label class="label w-full">
          Ton mot de passe
          <input v-model="password" type="password" class="input mt-1 text-base" required autocomplete="current-password">
        </label>
        <p class="error" role="alert">{{ deleteError }}</p>
        <button class="btn text-danger">Supprimer mon compte</button>
      </form>
    </div>
  </section>

  <PasswordDialog v-if="passwordOpen" @close="passwordOpen = false" @changed="passwordChanged" />
</template>
