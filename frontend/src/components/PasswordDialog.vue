<script setup>
import { reactive, ref } from 'vue'
import { api } from '../api.js'
import BaseDialog from './BaseDialog.vue'

// forced : première connexion, le mot de passe de départ doit être remplacé.
const props = defineProps({ forced: Boolean })
const emit = defineEmits(['close', 'changed', 'logout'])
const form = reactive({ actuel: '', nouveau: '', confirmation: '' })
const error = ref('')
const busy = ref(false)

async function submit() {
  error.value = ''
  if (form.nouveau !== form.confirmation) return void (error.value = 'Les deux nouveaux mots de passe sont différents.')
  busy.value = true
  try {
    await api('PUT', '/mot-de-passe', { actuel: form.actuel, nouveau: form.nouveau })
    emit('changed')
  } catch (e) {
    error.value = e.message
  }
  busy.value = false
}
</script>

<template>
  <BaseDialog :title="forced ? 'Change ton mot de passe' : 'Mot de passe'" :locked="props.forced" @close="emit('close')">
    <form method="post" class="grid gap-4" @submit.prevent="submit">
      <p v-if="forced" class="text-muted">C’est ta première connexion : remplace le mot de passe de départ pour continuer.</p>
      <label class="label">
        Mot de passe actuel
        <input v-model="form.actuel" name="actuel" type="password" class="input mt-1 text-base" required autocomplete="current-password">
      </label>
      <label class="label">
        Nouveau mot de passe (10 caractères minimum)
        <input v-model="form.nouveau" name="nouveau" type="password" class="input mt-1 text-base" required minlength="10" autocomplete="new-password">
      </label>
      <label class="label">
        Confirme le nouveau
        <input v-model="form.confirmation" name="confirmation" type="password" class="input mt-1 text-base" required autocomplete="new-password">
      </label>
      <p class="error" role="alert">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button v-if="forced" type="button" class="btn" @click="emit('logout')">Se déconnecter</button>
        <button v-else type="button" class="btn" @click="emit('close')">Annuler</button>
        <button class="btn btn-primary" :disabled="busy">Enregistrer</button>
      </div>
    </form>
  </BaseDialog>
</template>
