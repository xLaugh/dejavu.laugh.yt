// Navigation entre les pages, sans rechargement.
import { reactive } from 'vue'

export const route = reactive({ path: location.pathname, hash: location.hash })

function sync() {
  route.path = location.pathname
  route.hash = location.hash
}
addEventListener('popstate', sync)

export function go(url) {
  history.pushState(null, '', url)
  sync()
  window.scrollTo({ top: 0, behavior: 'instant' })
}

export const profileUrl = (pseudo) => '/u/' + encodeURIComponent(pseudo)

// Les liens internes restent de vrais liens : ouvrir dans un nouvel onglet fonctionne toujours.
export function followLinks(event) {
  if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
  const link = event.target.closest('a[href^="/"]')
  if (!link || link.target) return
  event.preventDefault()
  go(link.getAttribute('href'))
}
