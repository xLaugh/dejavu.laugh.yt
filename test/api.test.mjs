// Teste l'image Docker avec des bases MariaDB jetables (tes données ne sont pas touchées).
//   docker compose build
//   node --test test/api.test.mjs
import test from 'node:test'
import assert from 'node:assert'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import crypto from 'node:crypto'
import { fileURLToPath } from 'node:url'
import { execFileSync } from 'node:child_process'

const ici = path.dirname(fileURLToPath(import.meta.url))
const docker = (args, input) => execFileSync('docker', args, { input, encoding: 'utf8', stdio: 'pipe' })
const hasard = () => crypto.randomBytes(12).toString('hex')

// Lance une base et le site. "sql" prépare la base avant le premier démarrage du site.
async function lancer(t, { sql, env = [] } = {}) {
  const port = 4500 + crypto.randomInt(400)
  const name = 'deja-vu-test-' + port
  const base = `http://127.0.0.1:${port}`
  const secret = hasard()
  const dossier = fs.mkdtempSync(path.join(os.tmpdir(), 'dv-'))
  t.after(() => {
    for (const args of [['rm', '-f', '-v', name, name + '-db'], ['network', 'rm', name]]) {
      try { docker(args) } catch {}
    }
    fs.rmSync(dossier, { recursive: true, force: true })
  })
  const volume = []
  if (sql) {
    fs.writeFileSync(path.join(dossier, 'init.sql'), sql)
    volume.push('-v', `${path.join(dossier, 'init.sql')}:/docker-entrypoint-initdb.d/init.sql:ro`)
  }
  docker(['network', 'create', name])
  docker(['run', '-d', '--name', name + '-db', '--network', name, '--network-alias', 'db',
    '-e', 'MARIADB_DATABASE=dejavu', '-e', 'MARIADB_USER=dejavu', '-e', `MARIADB_PASSWORD=${secret}`,
    '-e', 'MARIADB_RANDOM_ROOT_PASSWORD=1', ...volume, 'mariadb:12.3'])
  docker(['run', '-d', '--name', name, '--network', name, '-p', `127.0.0.1:${port}:8080`,
    '-e', `DB_PASSWORD=${secret}`, ...env.flatMap((e) => ['-e', e]), 'deja-vu'])
  for (let i = 0; ; i++) {
    if ((await fetch(base + '/api/page').catch(() => null))?.ok) break
    assert.ok(i < 120, 'le site ne répond pas')
    await new Promise((resolve) => setTimeout(resolve, 500))
  }

  const appel = (method, url, body, cookie = '', type = 'application/json') =>
    fetch(base + url, {
      method,
      headers: { 'Content-Type': type, Cookie: cookie },
      body: body && JSON.stringify(body),
    })
  const lire = async (url, cookie) => (await appel('GET', url, null, cookie)).json()
  const statut = async (...args) => (await appel(...args)).status
  const cookieDe = (reponse) => {
    const entete = reponse.headers.getSetCookie().at(-1)
    assert.match(entete, /HttpOnly/i)
    assert.match(entete, /SameSite=Strict/i)
    return entete.split(';')[0]
  }
  const connecter = async (pseudo, motDePasse) => {
    const reponse = await appel('POST', '/api/connexion', { pseudo, motDePasse })
    assert.strictEqual(reponse.status, 200)
    return cookieDe(reponse)
  }
  const requete = (texte) =>
    docker(['exec', name + '-db', 'mariadb', '--default-character-set=utf8mb4', '-N', '-u', 'dejavu', `-p${secret}`, 'dejavu', '-e', texte])
  return { name, base, appel, lire, statut, cookieDe, connecter, requete }
}

test('comptes, visibilité, amis et administration', async (t) => {
  const initial = hasard()
  const { name, base, appel, lire, statut, cookieDe, connecter, requete } =
    await lancer(t, { env: [`MOT_DE_PASSE_INITIAL=${initial}`] })
  const fiche = { title: 'Déjà là ★', type: 'film', stars: 9, versions: ['VF', 'XX'], image: 'javascript:alert(1)' }

  assert.deepStrictEqual(await lire('/api/page'), {
    moi: null,
    profil: { pseudo: 'laugh', photo: '', visibility: null, visible: true, relation: 'aucune' },
    items: [],
  })

  for (const [method, url] of [['PUT', '/api/items/a'], ['DELETE', '/api/items/a'], ['PUT', '/api/photo'],
    ['PUT', '/api/profil'], ['GET', '/api/amis'], ['POST', '/api/amis'], ['GET', '/api/membres?q=lau'],
    ['GET', '/api/admin'], ['POST', '/api/admin/invitations'], ['DELETE', '/api/compte']]) {
    assert.strictEqual(await statut(method, url, method === 'GET' ? null : {}), 401, `${method} ${url}`)
  }
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, 'dv=invente'), 401)

  // Robots refusés, navigateurs et aperçus de lien acceptés.
  const visite = (url, agent) => fetch(base + url, { headers: { 'User-Agent': agent } })
  for (const robot of ['Mozilla/5.0 (compatible; GPTBot/1.1)', 'ClaudeBot/1.0', 'Mozilla/5.0 (compatible; Googlebot/2.1)', 'python-requests/2.32']) {
    for (const url of ['/', '/api/page', '/u/laugh']) assert.strictEqual((await visite(url, robot)).status, 403, `${robot} ${url}`)
    assert.match(await (await visite('/robots.txt', robot)).text(), /Disallow: \//)
  }
  for (const humain of ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/140.0', 'Mozilla/5.0 (compatible; Discordbot/2.0)']) {
    for (const url of ['/', '/u/laugh', '/amis', '/admin', '/parametres', '/confidentialite', '/inscription']) {
      const reponse = await visite(url, humain)
      assert.strictEqual(reponse.status, 200, `${humain} ${url}`)
      assert.match(reponse.headers.get('x-robots-tag'), /noindex/)
      assert.match(await reponse.text(), /id="app"/)
    }
  }
  // Application installable : fiche, icônes et service worker.
  const fiche_app = await appel('GET', '/manifest.webmanifest')
  assert.match(fiche_app.headers.get('content-type'), /application\/manifest\+json/)
  const manifeste = await fiche_app.json()
  assert.strictEqual(manifeste.display, 'standalone')
  for (const url of ['/manifest.webmanifest', ...manifeste.icons.map((i) => i.src)]) {
    assert.strictEqual((await visite(url, 'Mozilla/5.0 (compatible; Googlebot/2.1)')).status, 200, url)
  }
  for (const url of ['/', '/u/laugh', '/sw.js']) {
    assert.strictEqual((await appel('GET', url)).headers.get('cache-control'), 'no-cache', url)
  }

  for (const url of ['/src/db.php', '/src/schema.sql', '/.env', '/%2e%2e/src/db.php', '/vendor/autoload.php']) {
    assert.notStrictEqual(await statut('GET', url), 200, url)
  }

  // Compte initial : rien n'est modifiable tant que le mot de passe n'est pas remplacé.
  const premier = await connecter('Laugh', initial)
  assert.strictEqual((await lire('/api/page', premier)).moi.aChanger, true)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, premier), 403)
  assert.strictEqual(await statut('PUT', '/api/photo', { photo: '' }, premier), 403)
  assert.strictEqual(await statut('GET', '/api/admin', null, premier), 403)

  const motDePasse = hasard()
  const changer = (actuel, nouveau, cookie) => appel('PUT', '/api/mot-de-passe', { actuel, nouveau }, cookie)
  assert.strictEqual((await changer(initial, motDePasse)).status, 401)
  assert.strictEqual((await changer('pas le bon', motDePasse, premier)).status, 400)
  assert.strictEqual((await changer(initial, 'court', premier)).status, 400)
  assert.strictEqual((await changer(initial, initial, premier)).status, 400)
  const change = await changer(initial, motDePasse, premier)
  assert.strictEqual(change.status, 200)
  const admin = cookieDe(change)
  assert.notStrictEqual(admin, premier)
  assert.strictEqual((await lire('/api/page', admin)).moi.aChanger, false)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, premier), 401)
  assert.strictEqual(await statut('POST', '/api/connexion', { pseudo: 'laugh', motDePasse: initial }), 401)

  // Fiches.
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, admin, 'text/plain'), 400)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, admin), 200)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, admin), 200)
  let { items } = await lire('/api/page')
  assert.deepStrictEqual(items.map((i) => [i.title, i.stars, i.versions, i.image]), [['Déjà là ★', 5, ['VF'], '']])
  assert.strictEqual(typeof items[0].added, 'number')
  const serie = { ...fiche, type: 'anime', stars: 3.7, seasons: [3, 1, 3, 0, 100, 'x', 2] }
  const enregistree = await (await appel('PUT', '/api/items/a', serie, admin)).json()
  assert.deepStrictEqual([enregistree.seasons, enregistree.stars], [[1, 2, 3], 3.5])
  assert.strictEqual(await statut('PUT', '/api/items/b', { title: '', type: 'film' }, admin), 400)

  // Inscription : sur invitation, à usage unique.
  const inviter = async () => (await (await appel('POST', '/api/admin/invitations', {}, admin)).json()).code
  const inscrire = (code, pseudo, mdp = motDePasse) => appel('POST', '/api/inscription', { code, pseudo, motDePasse: mdp })
  const code = await inviter()
  assert.match(code, /^[A-Z2-9]{12}$/)
  assert.strictEqual((await inscrire('AAAAAAAAAAAA', 'alice')).status, 400)
  assert.strictEqual((await inscrire(code, 'a b')).status, 400)
  assert.strictEqual((await inscrire(code, 'Admin')).status, 400)
  assert.strictEqual((await inscrire(code, 'alice', 'court')).status, 400)
  // Un pseudo pris ne consomme pas le code.
  assert.strictEqual((await inscrire(code, 'LAUGH')).status, 400)
  const inscription = await inscrire(code.toLowerCase(), 'alice')
  assert.strictEqual(inscription.status, 200)
  const alice = cookieDe(inscription)
  assert.strictEqual((await inscrire(code, 'bob')).status, 400)
  const bob = cookieDe(await inscrire(await inviter(), 'bob'))

  let page = await lire('/api/page', alice)
  assert.deepStrictEqual([page.profil.pseudo, page.profil.relation, page.profil.visibility, page.items], ['alice', 'moi', 'amis', []])
  assert.strictEqual(page.moi.admin, false)
  assert.strictEqual(await statut('GET', '/api/admin', null, alice), 403)
  assert.strictEqual(await statut('POST', '/api/admin/invitations', {}, alice), 403)

  // Chacun sa liste : le même identifiant de fiche ne touche pas celle d'un autre.
  assert.strictEqual(await statut('PUT', '/api/items/a', { ...fiche, title: 'À Alice' }, alice), 200)
  assert.strictEqual((await lire('/api/page?u=laugh')).items[0].title, 'Déjà là ★')
  assert.strictEqual(await statut('DELETE', '/api/items/a', null, bob), 200)
  assert.strictEqual((await lire('/api/page', alice)).items.length, 1)
  // Liens d'image : seulement les sources d'affiches pour les membres.
  assert.strictEqual(await statut('PUT', '/api/items/x', { ...fiche, image: 'https://exemple.test/traceur.png' }, alice), 400)
  assert.strictEqual(await statut('PUT', '/api/items/x', { ...fiche, image: 'https://s4.anilist.co/a.jpg' }, alice), 200)
  assert.strictEqual(await statut('DELETE', '/api/items/x', null, alice), 200)
  assert.strictEqual(await statut('PUT', '/api/photo', { photo: 'https://exemple.test/p.png' }, alice), 400)
  const photo = 'data:image/jpeg;base64,AAAA'
  assert.strictEqual(await statut('PUT', '/api/photo', { photo }, alice), 200)

  // Visibilité « amis » : fermée aux visiteurs et aux inconnus, administrateur compris.
  const vue = async (cookie) => {
    const { profil, items } = await lire('/api/page?u=Alice', cookie)
    return [profil.visible, items.length, profil.photo !== '']
  }
  assert.deepStrictEqual(await vue(), [false, 0, false])
  assert.deepStrictEqual(await vue(bob), [false, 0, true])
  assert.deepStrictEqual(await vue(admin), [false, 0, true])

  const agir = (cookie, pseudo, action) => appel('POST', '/api/amis', { pseudo, action }, cookie)
  const relation = async (cookie, pseudo) => (await lire('/api/page?u=' + pseudo, cookie)).profil.relation
  assert.strictEqual((await agir(bob, 'bob', 'demander')).status, 400)
  assert.strictEqual((await agir(bob, 'personne', 'demander')).status, 404)
  assert.strictEqual((await agir(bob, 'alice', 'accepter')).status, 400)
  assert.strictEqual((await agir(bob, 'alice', 'demander')).status, 200)
  assert.deepStrictEqual([await relation(bob, 'alice'), await relation(alice, 'bob')], ['envoyee', 'recue'])
  assert.strictEqual((await lire('/api/page', alice)).moi.demandes, 1)
  // Celui qui a demandé ne peut pas accepter à la place de l'autre.
  assert.strictEqual((await agir(bob, 'alice', 'accepter')).status, 400)
  assert.deepStrictEqual(await vue(bob), [false, 0, true])
  assert.strictEqual((await agir(alice, 'bob', 'accepter')).status, 200)
  assert.deepStrictEqual(await vue(bob), [true, 1, true])
  assert.deepStrictEqual((await lire('/api/amis', bob)).amis.map((a) => a.pseudo), ['alice'])
  assert.deepStrictEqual((await lire('/api/amis', alice)).amis.map((a) => a.pseudo), ['bob'])

  // « Privé » ferme même aux amis, « public » ouvre à tous.
  const regler = (visibility, cookie = alice) => statut('PUT', '/api/profil', { visibility }, cookie)
  assert.strictEqual(await regler('tous'), 400)
  assert.strictEqual(await regler('prive'), 200)
  assert.deepStrictEqual(await vue(bob), [false, 0, true])
  assert.deepStrictEqual(await vue(alice), [true, 1, true])
  assert.strictEqual(await regler('public'), 200)
  assert.deepStrictEqual(await vue(), [true, 1, true])

  // Blocage : plus de liste, plus de recherche, plus de demande. L'autre n'est pas prévenu.
  assert.strictEqual((await agir(alice, 'bob', 'bloquer')).status, 200)
  assert.deepStrictEqual(await vue(bob), [false, 0, true])
  assert.strictEqual(await relation(bob, 'alice'), 'aucune')
  assert.deepStrictEqual((await lire('/api/membres?q=ali', bob)).membres, [])
  assert.strictEqual((await agir(bob, 'alice', 'demander')).status, 400)
  assert.strictEqual((await agir(bob, 'alice', 'retirer')).status, 200)
  assert.strictEqual((await agir(bob, 'alice', 'debloquer')).status, 200)
  assert.deepStrictEqual((await lire('/api/amis', alice)).bloques.map((a) => a.pseudo), ['bob'])
  assert.deepStrictEqual((await lire('/api/amis', bob)).bloques, [])
  assert.strictEqual((await agir(alice, 'bob', 'debloquer')).status, 200)
  assert.deepStrictEqual((await lire('/api/membres?q=ali', bob)).membres.map((m) => [m.pseudo, m.relation]), [['alice', 'aucune']])
  assert.deepStrictEqual((await lire('/api/membres?q=a', bob)).membres, [])
  assert.deepStrictEqual((await lire('/api/membres?q=%25%25', bob)).membres, [])

  // Deux demandes croisées valent un accord ; « retirer » défait l'amitié.
  await agir(bob, 'alice', 'demander')
  assert.strictEqual((await (await agir(alice, 'bob', 'demander')).json()).relation, 'ami')
  assert.strictEqual((await (await agir(bob, 'alice', 'retirer')).json()).relation, 'aucune')

  // Accueil : un visiteur ne voit que le public, un membre voit en plus ses amis.
  const accueil = async (cookie) => {
    const a = await lire('/api/accueil', cookie)
    const qui = (fiches) => [...new Set(fiches.map((f) => f.pseudo))].sort()
    return { recents: qui(a.recents), amis: qui(a.chezLesAmis), listes: a.listes.map((l) => l.pseudo).sort() }
  }
  await regler('amis')
  assert.deepStrictEqual(await accueil(), { recents: ['laugh'], amis: [], listes: ['laugh'] })
  assert.deepStrictEqual(await accueil(bob), { recents: [], amis: [], listes: ['laugh'] })
  await agir(bob, 'alice', 'demander')
  assert.deepStrictEqual((await accueil(bob)).amis, [])
  await agir(alice, 'bob', 'accepter')
  assert.deepStrictEqual(await accueil(bob), { recents: [], amis: ['alice'], listes: ['laugh'] })
  await regler('prive')
  assert.deepStrictEqual((await accueil(bob)).amis, [])
  await regler('public')
  assert.deepStrictEqual(await accueil(), { recents: ['alice', 'laugh'], amis: [], listes: ['alice', 'laugh'] })
  await agir(alice, 'bob', 'bloquer')
  assert.deepStrictEqual(await accueil(bob), { recents: [], amis: [], listes: ['laugh'] })
  await agir(alice, 'bob', 'debloquer')
  // Une date dans le futur est ramenée à maintenant.
  const futur = await (await appel('PUT', '/api/items/futur', { ...fiche, added: 9e15 }, alice)).json()
  assert.ok(futur.added <= Date.now() + 1000)
  await appel('DELETE', '/api/items/futur', null, alice)

  // Administration.
  const tableau = await lire('/api/admin', admin)
  assert.deepStrictEqual(tableau.membres.map((m) => [m.pseudo, m.fiches, m.admin]), [['laugh', 1, true], ['alice', 1, false], ['bob', 0, false]])
  assert.deepStrictEqual(tableau.invitations, [])
  const annule = await inviter()
  assert.strictEqual(await statut('DELETE', '/api/admin/invitations/' + annule, null, admin), 200)
  assert.strictEqual((await inscrire(annule, 'carl')).status, 400)
  assert.strictEqual(await statut('POST', '/api/admin/moderation', { pseudo: 'laugh', action: 'supprimer' }, admin), 404)
  assert.strictEqual(await statut('POST', '/api/admin/moderation', { pseudo: 'alice', action: 'photo' }, admin), 200)
  assert.strictEqual((await lire('/api/page?u=alice')).profil.photo, '')

  // Mot de passe oublié : provisoire, à remplacer, et l'ancienne session tombe.
  const { motDePasse: provisoire } = await (await appel('POST', '/api/admin/mot-de-passe', { pseudo: 'alice' }, admin)).json()
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, alice), 401)
  const retour = await connecter('alice', provisoire)
  assert.strictEqual((await lire('/api/page', retour)).moi.aChanger, true)
  assert.strictEqual(await statut('POST', '/api/amis', { pseudo: 'bob', action: 'demander' }, retour), 403)

  // Suppression de son compte : tout part avec.
  const supprimer = (mdp, cookie) => statut('DELETE', '/api/compte', { motDePasse: mdp }, cookie)
  assert.strictEqual(await supprimer(motDePasse, admin), 403)
  assert.strictEqual(await supprimer('pas le bon', retour), 400)
  assert.strictEqual(await supprimer(provisoire, retour), 200)
  assert.strictEqual((await lire('/api/page?u=alice')).profil, null)
  assert.strictEqual(requete('SELECT COUNT(*) FROM items WHERE user_id <> 1').trim(), '0')
  assert.strictEqual(await statut('POST', '/api/admin/moderation', { pseudo: 'bob', action: 'supprimer' }, admin), 200)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, bob), 401)

  await appel('POST', '/api/deconnexion', {}, admin)
  assert.strictEqual(await statut('PUT', '/api/items/a', fiche, admin), 401)

  // En ligne de commande. Entrée sur le pseudo : celui de l'administrateur.
  const nouveau = hasard()
  docker(['exec', '-i', name, 'php', 'bin/compte.php'], `\n${nouveau}\n${nouveau}\n`)
  await connecter('laugh', nouveau)

  // Cinq essais, puis blocage. Se connecter à un autre compte ne redonne pas d'essais.
  const faux = () => statut('POST', '/api/connexion', { pseudo: 'laugh', motDePasse: 'mauvais' })
  for (let i = 0; i < 5; i++) assert.strictEqual(await faux(), 401)
  assert.strictEqual(await faux(), 429)
  docker(['exec', '-i', name, 'php', 'bin/compte.php'], `carl\n${nouveau}\n${nouveau}\n`)
  await connecter('carl', nouveau)
  assert.strictEqual(await faux(), 429)
})

test('la base actuelle est mise à niveau sans rien perdre', async (t) => {
  const motDePasse = hasard()
  // Le mot de passe de l'ancien compte, chiffré comme le faisait le site.
  const hash = docker(['run', '--rm', '-e', `MDP=${motDePasse}`, 'deja-vu', 'php', '-r',
    'echo password_hash(getenv("MDP"), PASSWORD_DEFAULT);'])
  const sql = fs.readFileSync(path.join(ici, 'ancienne-base.sql'), 'utf8').replace("'HASH'", () => `'${hash}'`)
  const { name, lire, connecter, statut, requete } = await lancer(t, { sql, env: ['MOT_DE_PASSE_INITIAL=ne-doit-pas-servir'] })

  const page = await lire('/api/page')
  assert.deepStrictEqual(page.profil, { pseudo: 'laugh', photo: 'data:image/jpeg;base64,PHOTO', visibility: null, visible: true, relation: 'aucune' })
  assert.deepStrictEqual(page.items, [
    { id: 'def', title: 'Un film', type: 'film', stars: 3, versions: [], seasons: [], image: '', added: 2000 },
    { id: 'abc', title: 'Déjà là ★', type: 'anime', stars: 4.5, versions: ['VF', 'VOSTFR'], seasons: [1, 2], image: 'https://s4.anilist.co/a.jpg', added: 1000 },
  ])

  // Le même mot de passe ouvre le compte, devenu administrateur et public.
  const cookie = await connecter('laugh', motDePasse)
  const { moi } = await lire('/api/page', cookie)
  assert.deepStrictEqual([moi.admin, moi.visibility, moi.aChanger], [true, 'public', false])
  assert.strictEqual(await statut('PUT', '/api/items/def', { title: 'Un film', type: 'film', stars: 5 }, cookie), 200)
  assert.strictEqual(requete('SHOW TABLES').split(/\s+/).includes('compte'), false)
  // Rejouer la mise à niveau ne change rien.
  assert.strictEqual(docker(['exec', name, 'php', 'bin/migrer.php']), '')

  // Une base encore plus ancienne (notes entières, sans saisons) passe aussi.
  requete('UPDATE items SET stars = 4; ALTER TABLE items MODIFY stars TINYINT UNSIGNED NOT NULL, DROP COLUMN seasons')
  const sortie = docker(['exec', name, 'php', 'bin/migrer.php'])
  assert.match(sortie, /demi-étoiles/)
  assert.match(sortie, /saisons/)
  assert.deepStrictEqual((await lire('/api/page')).items.map((i) => [i.stars, i.seasons]), [[4, []], [4, []]])
})
