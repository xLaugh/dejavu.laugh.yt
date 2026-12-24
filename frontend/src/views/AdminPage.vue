<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api } from '../api.js'
import { profileUrl } from '../router.js'
import { session } from '../store.js'
import Avatar from '../components/Avatar.vue'
import BaseDialog from '../components/BaseDialog.vue'

const data = reactive({ membres: [], invitations: [] })
const loaded = ref(false)
const error = ref('')
const copied = ref('')
const reset = ref(null) // { pseudo, motDePasse }

const VISIBILITY = { public: 'public', amis: 'amis', prive: 'privé' }
const day = (seconds) => new Date(seconds * 1000).toLocaleDateString('fr-FR')
const inviteUrl = (code) => `${location.origin}/inscription#${code}`

async function load() {
  try {
    Object.assign(data, await api('GET', '/admin'))
    loaded.value = true
  } catch (e) {
    error.value = e.message
  }
}

async function run(action) {
  error.value = ''
  try {
    await action()
    await load()
  } catch (e) {
    error.value = e.message
  }
}

async function copy(code) {
  try {
    await navigator.clipboard.writeText(inviteUrl(code))
    copied.value = code
  } catch {
    prompt('Copie ce lien :', inviteUrl(code))
  }
}

const invite = () => run(async () => copy((await api('POST', '/admin/invitations')).code))
const revoke = (code) => run(() => api('DELETE', '/admin/invitations/' + code))

function resetPassword(pseudo) {
  if (!confirm(`Donner un mot de passe provisoire à ${pseudo} ? L’ancien ne marchera plus.`)) return
  run(async () => {
    reset.value = { pseudo, ...(await api('POST', '/admin/mot-de-passe', { pseudo })) }
  })
}

function moderate(pseudo, action, question) {
  if (!confirm(question)) return
  run(() => api('POST', '/admin/moderation', { pseudo, action }))
}

onMounted(load)
</script>

<template>
  <p v-if="!session.moi.admin" class="p-12 text-center text-muted">Page réservée à l’administrateur.</p>

  <section v-else class="mx-auto grid w-full max-w-3xl gap-10 px-4 py-10">
    <h2 class="font-title text-5xl uppercase leading-none">Administration</h2>
    <p class="error" role="alert">{{ error }}</p>

    <div>
      <h3 class="mb-1 font-title text-2xl uppercase">Invitations</h3>
      <p class="mb-3 text-muted">Chaque lien crée un seul compte, pendant 14 jours. Envoie-le à la personne que tu invites.</p>
      <button type="button" class="btn btn-primary" @click="invite">Créer un lien d’invitation</button>
      <ul class="mt-3 grid gap-2">
        <li v-for="invitation in data.invitations" :key="invitation.code" class="flex flex-wrap items-center gap-3 rounded bg-surface p-3">
          <div class="mr-auto min-w-0">
            <p class="font-bold break-all">{{ inviteUrl(invitation.code) }}</p>
            <p class="text-sm text-muted">Valable jusqu’au {{ day(invitation.expire) }}</p>
          </div>
          <button type="button" class="btn" @click="copy(invitation.code)">{{ copied === invitation.code ? 'Copié' : 'Copier' }}</button>
          <button type="button" class="btn" @click="revoke(invitation.code)">Annuler</button>
        </li>
      </ul>
    </div>

    <div>
      <h3 class="mb-3 font-title text-2xl uppercase">Membres <span class="text-muted tabular-nums">{{ data.membres.length || '' }}</span></h3>
      <p v-if="!loaded && !error" class="text-muted" role="status">Chargement…</p>
      <ul class="grid gap-2">
        <li v-for="member in data.membres" :key="member.pseudo" class="flex flex-wrap items-center gap-3 rounded bg-surface p-3">
          <a :href="profileUrl(member.pseudo)" class="mr-auto flex min-w-0 items-center gap-3 hover:text-accent">
            <Avatar :pseudo="member.pseudo" :photo="member.photo" class="size-10 text-xl" />
            <span class="min-w-0">
              <span class="block font-bold wrap-anywhere">{{ member.pseudo }}</span>
              <span class="block text-sm text-muted tabular-nums">
                {{ member.fiches }} titre{{ member.fiches > 1 ? 's' : '' }} · {{ VISIBILITY[member.visibility] }} · depuis le {{ day(member.created) }}
              </span>
            </span>
          </a>
          <span v-if="member.admin" class="text-sm text-muted">administrateur</span>
          <div v-else class="flex flex-wrap gap-2">
            <button type="button" class="btn" @click="resetPassword(member.pseudo)">Mot de passe oublié</button>
            <button v-if="member.photo" type="button" class="btn" @click="moderate(member.pseudo, 'photo', `Retirer la photo de ${member.pseudo} ?`)">Retirer la photo</button>
            <button type="button" class="btn text-danger" @click="moderate(member.pseudo, 'supprimer', `Supprimer le compte de ${member.pseudo} et toute sa liste ? C’est définitif.`)">Supprimer</button>
          </div>
        </li>
      </ul>
    </div>
  </section>

  <BaseDialog v-if="reset" title="Mot de passe provisoire" @close="reset = null">
    <p class="mb-3">Transmets-le à <strong>{{ reset.pseudo }}</strong>. Il ne sera plus affiché, et devra être remplacé à la connexion.</p>
    <p class="mb-4 rounded bg-bg p-3 text-center text-xl font-bold tracking-wide select-all">{{ reset.motDePasse }}</p>
    <div class="flex justify-end">
      <button type="button" class="btn btn-primary" @click="reset = null">C’est noté</button>
    </div>
  </BaseDialog>
</template>
