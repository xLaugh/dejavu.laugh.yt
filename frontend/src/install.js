// Installation sur l'écran d'accueil.
import { reactive } from 'vue'

const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true
// Un iPad récent se présente comme un Mac : l'écran tactile le trahit.
export const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)

export const install = reactive({
  // Sur téléphone, on peut toujours expliquer comment faire. Sur ordinateur, seulement si le navigateur le propose.
  available: !standalone && (ios || /android/i.test(navigator.userAgent)),
  help: false,
})

let prompt = null

// Chrome et Edge préviennent quand l'installation est possible : on garde l'invitation pour le bouton.
addEventListener('beforeinstallprompt', (event) => {
  event.preventDefault()
  prompt = event
  install.available = true
})
addEventListener('appinstalled', () => {
  prompt = null
  install.available = false
})

export async function askInstall() {
  if (!prompt) return void (install.help = true)
  const event = prompt
  prompt = null // une invitation ne sert qu'une fois
  await event.prompt()
}
