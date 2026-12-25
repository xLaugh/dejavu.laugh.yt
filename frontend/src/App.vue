<script setup>
import { computed, onMounted, onUnmounted, ref, watch, watchEffect } from 'vue'
import { api } from './api.js'
import { install } from './install.js'
import { followLinks, go, route } from './router.js'
import { refreshSession, session, ui } from './store.js'
import AppHeader from './components/AppHeader.vue'
import InstallDialog from './components/InstallDialog.vue'
import LoginDialog from './components/LoginDialog.vue'
import PasswordDialog from './components/PasswordDialog.vue'
import AdminPage from './views/AdminPage.vue'
import FriendsPage from './views/FriendsPage.vue'
import HomePage from './views/HomePage.vue'
import PrivacyPage from './views/PrivacyPage.vue'
import ProfilePage from './views/ProfilePage.vue'
import RegisterPage from './views/RegisterPage.vue'
import SettingsPage from './views/SettingsPage.vue'

const failure = ref('')

// Pages réservées aux membres.
const PRIVATE = { '/amis': FriendsPage, '/parametres': SettingsPage, '/admin': AdminPage }
const PUBLIC = { '/confidentialite': PrivacyPage, '/inscription': RegisterPage }

const path = computed(() => route.path.replace(/\/+$/, '') || '/')
const profile = computed(() => {
  const match = path.value.match(/^\/u\/([^/]+)$/)
  if (!match) return ''
  try {
    return decodeURIComponent(match[1])
  } catch {
    return match[1]
  }
})
const view = computed(() => PRIVATE[path.value] ?? PUBLIC[path.value] ?? (profile.value ? ProfilePage : HomePage))
const needsLogin = computed(() => path.value in PRIVATE && !session.moi)

// La recherche filtre la liste affichée : elle ne suit pas d'une page à l'autre.
watch(path, () => (ui.search = ''))
watchEffect(() => {
  if (view.value !== ProfilePage) document.title = 'Déjà Vu'
})

async function start() {
  try {
    await refreshSession()
    failure.value = ''
  } catch (e) {
    failure.value = e.message
  }
}

async function logout() {
  await api('POST', '/deconnexion').catch(() => {})
  await start()
  go('/')
}

async function connected() {
  session.loginOpen = false
  await start()
}

onMounted(() => {
  document.addEventListener('click', followLinks)
  start()
})
onUnmounted(() => document.removeEventListener('click', followLinks))
</script>

<template>
  <AppHeader :searchable="view === ProfilePage && !ui.locked" @logout="logout" />

  <main class="min-h-svh">
    <p v-if="failure" class="error p-8 text-center" role="alert">Impossible de charger le site. {{ failure }}</p>
    <p v-else-if="!session.ready" class="p-8 text-center text-muted" role="status">Chargement…</p>
    <div v-else-if="needsLogin" class="grid justify-items-center gap-4 p-12 text-center">
      <p class="text-muted">Connecte-toi pour voir cette page.</p>
      <button type="button" class="btn btn-primary" @click="session.loginOpen = true">Se connecter</button>
    </div>
    <!-- La clé recharge la page quand on change de profil ou de compte. -->
    <component :is="view" v-else :key="path + '|' + (session.moi?.pseudo ?? '')" v-bind="view === ProfilePage ? { pseudo: profile } : {}" />
  </main>

  <footer class="flex justify-center gap-4 p-6 text-sm text-muted">
    <a href="/confidentialite" class="underline-offset-4 hover:text-fg hover:underline">Confidentialité</a>
  </footer>

  <LoginDialog v-if="session.loginOpen" @close="session.loginOpen = false" @connected="connected" />
  <InstallDialog v-if="install.help" />
  <PasswordDialog v-if="session.moi?.aChanger" forced @changed="start" @logout="logout" />
</template>
