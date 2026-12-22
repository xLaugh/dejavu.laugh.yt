// Teste l'image Docker avec une base MariaDB jetable (tes données ne sont pas touchées).
//   docker compose build
//   node --test test/api.test.mjs
import test from 'node:test'
import assert from 'node:assert'
import path from 'node:path'
import crypto from 'node:crypto'
import { fileURLToPath } from 'node:url'
import { execFileSync } from 'node:child_process'

test('lecture publique, modifications réservées au propriétaire', async (t) => {
  const port = 4500 + crypto.randomInt(400)
  const name = 'deja-vu-test-' + port
  const base = `http://127.0.0.1:${port}`
  const secret = crypto.randomBytes(16).toString('hex')
  const schema = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', 'docker', 'schema.sql')
  const docker = (args, input) => execFileSync('docker', args, { input, encoding: 'utf8', stdio: 'pipe' })

  t.after(() => {
    for (const args of [['rm', '-f', '-v', name, name + '-db'], ['network', 'rm', name]]) {
      try { docker(args) } catch {}
    }
  })
  docker(['network', 'create', name])
  docker(['run', '-d', '--name', name + '-db', '--network', name, '--network-alias', 'db',
    '-e', 'MARIADB_DATABASE=dejavu', '-e', 'MARIADB_USER=dejavu', '-e', `MARIADB_PASSWORD=${secret}`,
    '-e', 'MARIADB_RANDOM_ROOT_PASSWORD=1', '-v', `${schema}:/docker-entrypoint-initdb.d/schema.sql:ro`, 'mariadb:12.3'])
  const initial = crypto.randomBytes(12).toString('hex')
  docker(['run', '-d', '--name', name, '--network', name, '-p', `127.0.0.1:${port}:8080`,
    '-e', `DB_PASSWORD=${secret}`, '-e', `MOT_DE_PASSE_INITIAL=${initial}`, 'deja-vu'])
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
  const fiche = { title: 'Déjà là ★', type: 'film', stars: 9, versions: ['VF', 'XX'], image: 'javascript:alert(1)' }

  const publique = await (await appel('GET', '/api/page')).json()
  assert.deepStrictEqual(publique, { pseudo: 'laugh', photo: '', connecte: false, aChanger: false, items: [] })

  assert.strictEqual((await appel('PUT', '/api/items/a', fiche)).status, 401)
  assert.strictEqual((await appel('DELETE', '/api/items/a')).status, 401)
  assert.strictEqual((await appel('PUT', '/api/photo', { photo: '' })).status, 401)
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, 'dv=invente')).status, 401)
  // Robots refusés, navigateurs et aperçus de lien acceptés.
  const visite = (url, agent) => fetch(base + url, { headers: { 'User-Agent': agent } })
  for (const robot of ['Mozilla/5.0 (compatible; GPTBot/1.1)', 'ClaudeBot/1.0', 'Mozilla/5.0 (compatible; Googlebot/2.1)', 'python-requests/2.32']) {
    for (const url of ['/', '/api/page']) assert.strictEqual((await visite(url, robot)).status, 403, `${robot} ${url}`)
    assert.match(await (await visite('/robots.txt', robot)).text(), /Disallow: \//)
  }
  for (const humain of ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/140.0', 'Mozilla/5.0 (compatible; Discordbot/2.0)']) {
    const reponse = await visite('/', humain)
    assert.strictEqual(reponse.status, 200, humain)
    assert.match(reponse.headers.get('x-robots-tag'), /noindex/)
  }

  for (const url of ['/src/db.php', '/.env','/%2e%2e/src/db.php', '/vendor/autoload.php']) {
    assert.notStrictEqual((await appel('GET', url)).status, 200, url)
  }

  const connecter = async (motDePasse) => {
    const reponse = await appel('POST', '/api/connexion', { pseudo: 'Laugh', motDePasse })
    assert.strictEqual(reponse.status, 200)
    const entete = reponse.headers.getSetCookie().at(-1)
    assert.match(entete, /HttpOnly/i)
    assert.match(entete, /SameSite=Strict/i)
    return entete.split(';')[0]
  }

  // Compte initial : rien n'est modifiable tant que le mot de passe n'est pas remplacé.
  const premier = await connecter(initial)
  assert.strictEqual((await (await appel('GET', '/api/page', null, premier)).json()).aChanger, true)
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, premier)).status, 403)
  assert.strictEqual((await appel('PUT', '/api/photo', { photo: '' }, premier)).status, 403)

  const motDePasse = crypto.randomBytes(12).toString('hex')
  const changer = (actuel, nouveau, cookie) => appel('PUT', '/api/mot-de-passe', { actuel, nouveau }, cookie)
  assert.strictEqual((await changer(initial, motDePasse)).status, 401)
  assert.strictEqual((await changer('pas le bon', motDePasse, premier)).status, 400)
  assert.strictEqual((await changer(initial, 'court', premier)).status, 400)
  assert.strictEqual((await changer(initial, initial, premier)).status, 400)
  const change = await changer(initial, motDePasse, premier)
  assert.strictEqual(change.status, 200)
  const cookie = change.headers.getSetCookie().at(-1).split(';')[0]
  assert.notStrictEqual(cookie, premier)
  assert.strictEqual((await (await appel('GET', '/api/page', null, cookie)).json()).aChanger, false)
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, premier)).status, 401)
  assert.strictEqual((await appel('POST', '/api/connexion', { pseudo: 'laugh', motDePasse: initial })).status, 401)

  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, cookie, 'text/plain')).status, 400)
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, cookie)).status, 200)
  // Une seconde écriture met la fiche à jour au lieu d'en créer une autre.
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, cookie)).status, 200)
  const { items } = await (await appel('GET', '/api/page')).json()
  assert.deepStrictEqual(items.map((i) => [i.title, i.stars, i.versions, i.image]), [['Déjà là ★', 5, ['VF'], '']])
  assert.strictEqual(typeof items[0].added, 'number')

  // Saisons : triées, sans doublon, ignorées pour un film.
  const serie = { ...fiche, type: 'anime', seasons: [3, 1, 3, 0, 100, 'x', 2] }
  assert.deepStrictEqual((await (await appel('PUT', '/api/items/a', serie, cookie)).json()).seasons, [1, 2, 3])
  assert.deepStrictEqual((await (await appel('GET', '/api/page')).json()).items[0].seasons, [1, 2, 3])
  assert.deepStrictEqual((await (await appel('PUT', '/api/items/a', { ...serie, type: 'film' }, cookie)).json()).seasons, [])

  const photo = 'data:image/jpeg;base64,AAAA'
  assert.strictEqual((await appel('PUT', '/api/photo', { photo }, cookie)).status, 200)
  assert.strictEqual((await (await appel('GET', '/api/page')).json()).photo, photo)
  assert.strictEqual((await appel('PUT', '/api/items/b', { title: '', type: 'film' }, cookie)).status, 400)
  // Demi-étoiles, arrondies au demi le plus proche.
  assert.strictEqual((await (await appel('PUT', '/api/items/a', { ...fiche, stars: 3.7 }, cookie)).json()).stars, 3.5)
  assert.strictEqual((await (await appel('GET', '/api/page')).json()).items[0].stars, 3.5)

  // Une base d'avant les demi-étoiles est mise à niveau au redémarrage.
  docker(['exec', name + '-db', 'mariadb', '-u', 'dejavu', `-p${secret}`, 'dejavu', '-e',
    'UPDATE items SET stars = 4; ALTER TABLE items MODIFY stars TINYINT UNSIGNED NOT NULL'])
  assert.match(docker(['exec', name, 'php', 'bin/migrer.php']), /demi-étoiles/)
  assert.strictEqual(docker(['exec', name, 'php', 'bin/migrer.php']), '')
  assert.strictEqual((await (await appel('GET', '/api/page')).json()).items[0].stars, 4)

  // Une base d'avant les saisons reçoit la colonne.
  docker(['exec', name + '-db', 'mariadb', '-u', 'dejavu', `-p${secret}`, 'dejavu', '-e', 'ALTER TABLE items DROP COLUMN seasons'])
  assert.match(docker(['exec', name, 'php', 'bin/migrer.php']), /saisons/)
  assert.deepStrictEqual((await (await appel('GET', '/api/page')).json()).items[0].seasons, [])
  assert.strictEqual((await appel('DELETE', '/api/items/a', null, cookie)).status, 200)

  await appel('POST', '/api/deconnexion', {}, cookie)
  assert.strictEqual((await appel('PUT', '/api/items/a', fiche, cookie)).status, 401)

  // En ligne de commande (mot de passe oublié). Entrée sur le pseudo : il est gardé.
  const nouveau = crypto.randomBytes(12).toString('hex')
  docker(['exec', '-i', name, 'php', 'bin/compte.php'], `\n${nouveau}\n${nouveau}\n`)
  await connecter(nouveau)

  const faux = () => appel('POST', '/api/connexion', { pseudo: 'laugh', motDePasse: 'mauvais' })
  for (let i = 0; i < 5; i++) assert.strictEqual((await faux()).status, 401)
  assert.strictEqual((await faux()).status, 429)
})
