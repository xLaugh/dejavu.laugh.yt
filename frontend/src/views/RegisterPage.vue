<script setup>
import { reactive, ref } from 'vue'
import { api } from '../api.js'
import { go, profileUrl, route } from '../router.js'
import { refreshSession, session } from '../store.js'

// Le code arrive après « # » dans le lien : il n'apparaît pas dans les journaux du serveur.
const form = reactive({ code: route.hash.slice(1), pseudo: '', motDePasse: '', confirmation: '' })
const error = ref('')
const busy = ref(false)

async function submit() {
  error.value = ''
  if (form.motDePasse !== form.confirmation) return void (error.value = 'Les deux mots de passe sont différents.')
  busy.value = true
  try {
    await api('POST', '/inscription', { code: form.code, pseudo: form.pseudo, motDePasse: form.motDePasse })
    go('/')
    await refreshSession()
  } catch (e) {
    error.value = e.message
  }
  busy.value = false
}
</script>

<template>
  <section class="mx-auto w-full max-w-md px-4 py-12">
    <h2 class="mb-6 font-title text-5xl uppercase leading-none">Créer un compte</h2>

    <div v-if="session.moi" class="grid justify-items-start gap-4">
      <p class="text-muted">Tu es déjà connecté avec le compte {{ session.moi.pseudo }}.</p>
      <a :href="profileUrl(session.moi.pseudo)" class="btn">Voir ma liste</a>
    </div>

    <form v-else method="post" class="grid gap-4" @submit.prevent="submit">
      <label class="label">
        Code d’invitation
        <input v-model="form.code" name="code" class="input mt-1 text-base uppercase" required autocomplete="off" maxlength="12">
      </label>
      <label class="label">
        Pseudo (3 à 20 caractères, sans espace ni accent)
        <input v-model="form.pseudo" name="pseudo" class="input mt-1 text-base" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_\-]+" autocomplete="username">
      </label>
      <label class="label">
        Mot de passe (10 caractères minimum)
        <input v-model="form.motDePasse" name="motDePasse" type="password" class="input mt-1 text-base" required minlength="10" autocomplete="new-password">
      </label>
      <label class="label">
        Confirme le mot de passe
        <input v-model="form.confirmation" name="confirmation" type="password" class="input mt-1 text-base" required autocomplete="new-password">
      </label>
      <p class="text-sm text-muted">
        Aucune adresse e-mail n’est demandée. Voir ce qui est enregistré dans la page
        <a href="/confidentialite" class="underline underline-offset-4 hover:text-fg">Confidentialité</a>.
      </p>
      <p class="error" role="alert">{{ error }}</p>
      <button class="btn btn-primary" :disabled="busy">Créer mon compte</button>
    </form>
  </section>
</template>
