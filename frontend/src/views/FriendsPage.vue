<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { api } from '../api.js'
import { profileUrl } from '../router.js'
import Avatar from '../components/Avatar.vue'
import FriendActions from '../components/FriendActions.vue'

const lists = reactive({ amis: [], recues: [], envoyees: [], bloques: [] })
const query = ref('')
const found = ref([])
const hint = ref('')
const error = ref('')
const loaded = ref(false)
let timer = 0
let latest = 0 // les réponses en retard sont ignorées

// [liste, titre, relation de ses membres]
const SECTIONS = [
  ['recues', 'Demandes reçues', 'recue'],
  ['amis', 'Mes amis', 'ami'],
  ['envoyees', 'Demandes envoyées', 'envoyee'],
  ['bloques', 'Membres bloqués', 'bloque'],
]
const sections = computed(() => SECTIONS.filter(([key]) => key === 'amis' || lists[key].length))

async function load() {
  try {
    Object.assign(lists, await api('GET', '/amis'))
    loaded.value = true
    error.value = ''
  } catch (e) {
    error.value = e.message
  }
}

async function search() {
  clearTimeout(timer)
  const ticket = ++latest
  const q = query.value.trim()
  if (q.length < 2) {
    found.value = []
    hint.value = ''
    return
  }
  try {
    const { membres } = await api('GET', '/membres?q=' + encodeURIComponent(q))
    if (ticket !== latest) return
    found.value = membres
    hint.value = membres.length ? '' : 'Aucun membre avec ce pseudo.'
  } catch (e) {
    if (ticket === latest) hint.value = e.message
  }
}

function typed() {
  clearTimeout(timer)
  timer = setTimeout(search, 300)
}

const changed = () => Promise.all([load(), search()])

onMounted(load)
onUnmounted(() => clearTimeout(timer))
</script>

<template>
  <section class="mx-auto w-full max-w-2xl px-4 py-10">
    <h2 class="mb-6 font-title text-5xl uppercase leading-none">Amis</h2>

    <label class="label">
      Chercher un membre par son pseudo
      <input v-model="query" type="search" class="input mt-1 text-base" maxlength="40" autocomplete="off" @input="typed">
    </label>
    <p class="mt-1 text-sm text-muted empty:hidden" role="status">{{ hint }}</p>
    <ul class="mt-2 grid gap-2">
      <li v-for="member in found" :key="member.pseudo" class="flex flex-wrap items-center gap-3 rounded bg-surface p-3">
        <a :href="profileUrl(member.pseudo)" class="mr-auto flex min-w-0 items-center gap-3 font-bold hover:text-accent">
          <Avatar :pseudo="member.pseudo" :photo="member.photo" class="size-10 text-xl" />
          <span class="wrap-anywhere">{{ member.pseudo }}</span>
        </a>
        <FriendActions :pseudo="member.pseudo" :relation="member.relation" @changed="changed" />
      </li>
    </ul>

    <p class="error mt-4" role="alert">{{ error }}</p>
    <p v-if="!loaded && !error" class="mt-8 text-muted" role="status">Chargement…</p>
    <template v-if="loaded">
      <div v-for="[key, title, relation] in sections" :key="key" class="mt-10">
        <h3 class="mb-3 font-title text-2xl uppercase">{{ title }} <span class="text-muted tabular-nums">{{ lists[key].length || '' }}</span></h3>
        <p v-if="!lists[key].length" class="text-muted">Pas encore d’ami. Cherche un pseudo ci-dessus, ou partage le lien de ta liste.</p>
        <ul class="grid gap-2">
          <li v-for="member in lists[key]" :key="member.pseudo" class="flex flex-wrap items-center gap-3 rounded bg-surface p-3">
            <a :href="profileUrl(member.pseudo)" class="mr-auto flex min-w-0 items-center gap-3 font-bold hover:text-accent">
              <Avatar :pseudo="member.pseudo" :photo="member.photo" class="size-10 text-xl" />
              <span class="wrap-anywhere">{{ member.pseudo }}</span>
            </a>
            <FriendActions :pseudo="member.pseudo" :relation="relation" @changed="changed" />
          </li>
        </ul>
      </div>
    </template>
  </section>
</template>
