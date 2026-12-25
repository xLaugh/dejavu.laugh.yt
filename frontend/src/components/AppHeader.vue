<script setup>
import { ref } from 'vue'
import { askInstall, install } from '../install.js'
import { go, profileUrl, route } from '../router.js'
import { session, ui } from '../store.js'
import EchoText from './EchoText.vue'
import Logo from './Logo.vue'

defineProps({ searchable: Boolean })
const emit = defineEmits(['logout'])
const menu = ref()

function add() {
  ui.add = true
  // L'ajout se fait toujours sur sa propre liste.
  const mine = profileUrl(session.moi.pseudo)
  if (route.path !== mine) go(mine)
}
</script>

<template>
  <header class="sticky top-0 z-20 grid grid-cols-[1fr_auto] items-center gap-3 bg-bg px-[clamp(16px,4vw,48px)] py-3 md:grid-cols-[1fr_auto_1fr]">
    <h1 class="justify-self-start font-title text-3xl uppercase leading-none">
      <a href="/" class="flex items-center gap-2" aria-label="Déjà Vu, accueil">
        <Logo class="h-7 w-10 flex-none" />
        <span class="max-[339px]:sr-only"><EchoText>Déjà <span class="text-accent">Vu</span></EchoText></span>
      </a>
    </h1>

    <label v-if="searchable" class="order-3 col-span-2 flex w-full max-w-64 items-center gap-2 justify-self-center rounded-full border border-transparent bg-white/8 px-3 text-muted transition-colors focus-within:border-accent focus-within:bg-black md:order-none md:col-span-1 md:w-64">
      <svg viewBox="0 0 24 24" class="size-4 flex-none" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
        <circle cx="11" cy="11" r="7" />
        <path d="m20 20-4-4" stroke-linecap="round" />
      </svg>
      <input v-model="ui.search" type="search" class="h-9 w-full min-w-0 bg-transparent text-sm text-fg outline-none" placeholder="Rechercher" aria-label="Chercher un titre">
    </label>
    <span v-else class="hidden md:block" />

    <div class="flex items-center gap-2 justify-self-end">
      <template v-if="session.moi">
        <a href="/amis" class="btn relative px-3">
          Amis
          <span v-if="session.moi.demandes" class="absolute -top-1.5 -right-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-accent px-1 text-xs tabular-nums text-black">
            {{ session.moi.demandes }}<span class="sr-only"> demandes en attente</span>
          </span>
        </a>
        <button type="button" class="btn btn-primary min-w-10 px-3" aria-label="Ajouter un titre" @click="add">
          +<span class="ml-1 max-sm:hidden">Ajouter</span>
        </button>
        <button type="button" class="btn px-3" popovertarget="menu" aria-label="Menu du compte">
          <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
            <path d="M4 7h16M4 12h16M4 17h16" />
          </svg>
        </button>
        <nav id="menu" ref="menu" popover class="menu" aria-label="Mon compte" @click="menu.hidePopover()">
          <p class="truncate px-3 py-2 text-sm text-muted">{{ session.moi.pseudo }}</p>
          <a :href="profileUrl(session.moi.pseudo)">Mon profil</a>
          <a href="/parametres">Paramètres</a>
          <a v-if="session.moi.admin" href="/admin">Administration</a>
          <button v-if="install.available" type="button" @click="askInstall">Installer l’application</button>
          <button type="button" @click="emit('logout')">Se déconnecter</button>
        </nav>
      </template>
      <button v-else-if="session.ready" type="button" class="btn" @click="session.loginOpen = true">Se connecter</button>
    </div>
  </header>
</template>
