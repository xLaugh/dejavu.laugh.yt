<script setup>
import { reactive, ref } from 'vue'
import { api } from '../api.js'
import BaseDialog from './BaseDialog.vue'

const emit = defineEmits(['close', 'connected'])
const form = reactive({ pseudo: '', motDePasse: '' })
const error = ref('')
const busy = ref(false)

async function submit() {
  busy.value = true
  error.value = ''
  try {
    await api('POST', '/connexion', form)
    emit('connected')
  } catch (e) {
    error.value = e.message
  }
  busy.value = false
}
</script>

<template>
  <BaseDialog title="Connexion" @close="emit('close')">
    <form method="post" class="grid gap-4" @submit.prevent="submit">
      <label class="label">
        Pseudo
        <input v-model="form.pseudo" name="pseudo" class="input mt-1 text-base" required autocomplete="username">
      </label>
      <label class="label">
        Mot de passe
        <input v-model="form.motDePasse" name="motDePasse" type="password" class="input mt-1 text-base" required autocomplete="current-password">
      </label>
      <p class="text-sm text-muted">Pas de compte ? L’inscription se fait avec un lien d’invitation.</p>
      <p class="error" role="alert">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn" @click="emit('close')">Annuler</button>
        <button class="btn btn-primary" :disabled="busy">Se connecter</button>
      </div>
    </form>
  </BaseDialog>
</template>
