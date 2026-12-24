<script setup>
import { ref } from 'vue'
import { api } from '../api.js'
import { refreshSession } from '../store.js'

const props = defineProps({
  pseudo: { type: String, required: true },
  relation: { type: String, required: true },
})
const emit = defineEmits(['changed'])
const busy = ref(false)
const error = ref('')

// [action envoyée, texte, classe, question de confirmation]
const BUTTONS = {
  aucune: [['demander', 'Ajouter en ami', 'btn-primary'], ['bloquer', 'Bloquer', '', 'Bloquer']],
  envoyee: [['retirer', 'Annuler la demande', '']],
  recue: [['accepter', 'Accepter', 'btn-primary'], ['retirer', 'Refuser', '']],
  ami: [['retirer', 'Retirer', '', 'Retirer de tes amis'], ['bloquer', 'Bloquer', '', 'Bloquer']],
  bloque: [['debloquer', 'Débloquer', '']],
}

async function act([action, , , question]) {
  if (question && !confirm(`${question} ${props.pseudo} ?`)) return
  busy.value = true
  error.value = ''
  try {
    await api('POST', '/amis', { pseudo: props.pseudo, action })
    await refreshSession()
    emit('changed')
  } catch (e) {
    error.value = e.message
  }
  busy.value = false
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <button
      v-for="button in BUTTONS[relation]"
      :key="button[0] + relation"
      type="button"
      class="btn"
      :class="button[2]"
      :disabled="busy"
      @click="act(button)"
    >
      {{ button[1] }}
    </button>
    <p class="error w-full" role="alert">{{ error }}</p>
  </div>
</template>
