<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { api } from '../api.js'
import { askInstall, install } from '../install.js'
import { go, profileUrl } from '../router.js'
import { session, ui } from '../store.js'
import Avatar from '../components/Avatar.vue'
import EchoText from '../components/EchoText.vue'
import PosterWall from '../components/PosterWall.vue'

const home = reactive({ amis: 0, chezLesAmis: [], miens: [], recents: [], listes: [] })
const loaded = ref(false)
const failure = ref('')
const lists = ref()

const me = computed(() => session.moi)
const one = computed(() => (home.listes.length === 1 ? home.listes[0].pseudo : ''))
// Cinq affiches en éventail, la plus récente au milieu.
const fan = computed(() =>
  home.recents.filter((i) => i.image).slice(0, 5).map((item, index) => ({ item, place: [0, -1, 1, -2, 2][index] })))

async function load() {
  try {
    const data = await api('GET', '/accueil')
    session.moi = data.moi
    Object.assign(home, data)
    loaded.value = true
  } catch (e) {
    failure.value = e.message
  }
}

function add() {
  ui.add = true
  go(profileUrl(me.value.pseudo))
}

// L'application reste ouverte en arrière-plan : on recharge quand on y revient.
const onVisible = () => !document.hidden && load()
onMounted(() => {
  document.addEventListener('visibilitychange', onVisible)
  load()
})
onUnmounted(() => document.removeEventListener('visibilitychange', onVisible))
</script>

<template>
  <p v-if="failure" class="error p-8 text-center" role="alert">Impossible de charger l’accueil. {{ failure }}</p>
  <p v-else-if="!loaded" class="p-8 text-center text-muted" role="status">Chargement…</p>

  <div v-else class="px-[clamp(16px,4vw,48px)] pb-10">
    <!-- Visiteur : ce qu'est le site. -->
    <section v-if="!me" class="grid items-center gap-8 overflow-hidden py-10 md:min-h-[70svh] md:grid-cols-[1fr_1fr]">
      <div class="rise">
        <h2 class="font-title text-7xl uppercase leading-[0.9] sm:text-9xl">
          <EchoText>Déjà vu<span class="text-accent">&nbsp;?</span></EchoText>
        </h2>
        <p class="mt-6 max-w-md text-lg text-muted">
          La liste des films, séries et animes que tu as regardés : note-les, et choisis qui peut les voir.
        </p>
        <div class="mt-8 flex flex-wrap gap-3">
          <button type="button" class="btn btn-primary" @click="session.loginOpen = true">Se connecter</button>
          <a v-if="one" :href="profileUrl(one)" class="btn">Voir la liste de {{ one }}</a>
          <button v-else-if="home.listes.length" type="button" class="btn" @click="lists.scrollIntoView()">Voir les listes</button>
        </div>
        <p class="mt-4 text-sm text-muted">L’inscription se fait avec un lien d’invitation.</p>
        <button v-if="install.available" type="button" class="btn mt-4" @click="askInstall">Installer l’application</button>
      </div>
      <div v-if="fan.length" class="fan" aria-hidden="true">
        <img v-for="{ item, place } in fan" :key="item.pseudo + item.id" :src="item.image" alt="" :style="{ '--place': place, zIndex: 3 - Math.abs(place) }">
      </div>
    </section>

    <!-- Membre : où il en est. -->
    <section v-else class="py-10">
      <h2 class="rise font-title text-6xl uppercase leading-none wrap-anywhere sm:text-8xl">
        <EchoText>Salut {{ me.pseudo }}</EchoText>
      </h2>
      <div class="rise mt-6 flex flex-wrap gap-3 [animation-delay:120ms]">
        <a :href="profileUrl(me.pseudo)" class="btn btn-primary">Ma liste</a>
        <button type="button" class="btn" @click="add">+ Ajouter un titre</button>
        <button v-if="install.available" type="button" class="btn" @click="askInstall">Installer l’application</button>
        <a v-if="me.demandes" href="/amis" class="btn border-accent">
          {{ me.demandes }} demande{{ me.demandes > 1 ? 's' : '' }} d’ami
        </a>
      </div>
    </section>

    <template v-if="me">
      <section class="mb-12" aria-labelledby="friends-title">
        <h3 id="friends-title" class="mb-4 font-title text-3xl uppercase">Chez tes amis</h3>
        <PosterWall v-if="home.chezLesAmis.length" :items="home.chezLesAmis" />
        <div v-else class="grid justify-items-start gap-3">
          <p class="text-muted">
            {{ home.amis ? 'Tes amis n’ont encore rien ajouté.' : 'Tu n’as pas encore d’ami ici. Cherche un pseudo pour voir ce que les autres regardent.' }}
          </p>
          <a v-if="!home.amis" href="/amis" class="btn">Chercher des amis</a>
        </div>
      </section>

      <section class="mb-12" aria-labelledby="mine-title">
        <h3 id="mine-title" class="mb-4 font-title text-3xl uppercase">Tes derniers ajouts</h3>
        <PosterWall v-if="home.miens.length" :items="home.miens" :owner="me.pseudo" />
        <p v-else class="text-muted">Ta liste est vide. Ajoute le dernier truc que tu as regardé.</p>
      </section>
    </template>

    <section v-else-if="home.recents.length" class="mb-12" aria-labelledby="recent-title">
      <h3 id="recent-title" class="mb-4 font-title text-3xl uppercase">Derniers ajouts</h3>
      <PosterWall :items="home.recents" />
    </section>

    <section v-if="home.listes.length" ref="lists" class="scroll-mt-20" aria-labelledby="lists-title">
      <h3 id="lists-title" class="mb-4 font-title text-3xl uppercase">Listes publiques</h3>
      <ul class="grid gap-3 sm:grid-cols-[repeat(auto-fill,minmax(240px,1fr))]">
        <li v-for="member in home.listes" :key="member.pseudo">
          <a :href="profileUrl(member.pseudo)" class="flex items-center gap-3 rounded bg-surface p-3 transition hover:-translate-y-1 hover:bg-raised">
            <Avatar :pseudo="member.pseudo" :photo="member.photo" class="size-12 text-2xl" />
            <span class="min-w-0">
              <span class="block font-bold wrap-anywhere">{{ member.pseudo }}</span>
              <span class="block text-sm text-muted tabular-nums">{{ member.fiches }} titre{{ member.fiches > 1 ? 's' : '' }}</span>
            </span>
          </a>
        </li>
      </ul>
    </section>
  </div>
</template>
