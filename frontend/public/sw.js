// Rien n'est gardé en cache : le site reste toujours à jour. Ce fichier sert seulement
// à afficher un message clair quand l'application est ouverte sans réseau.
const PAGE = `<!doctype html><html lang="fr"><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Déjà Vu</title>
<body style="margin:0;box-sizing:border-box;min-height:100vh;display:grid;place-content:center;justify-items:center;gap:16px;background:#000;color:#f4f4f5;font:18px sans-serif;text-align:center;padding:24px">
<p>Pas de connexion internet.</p>
<a href="" style="color:#000;background:#ff6a1a;border-radius:99px;padding:10px 20px;font-weight:bold;text-decoration:none">Réessayer</a>`

self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()))
self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') return
  event.respondWith(
    fetch(event.request).catch(() => new Response(PAGE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })),
  )
})
