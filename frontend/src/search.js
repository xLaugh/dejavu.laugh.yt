// Suggestions sans clé. Wikipédia en français donne les titres français et les films, puis :
// TVmaze (séries et animes, saisons regroupées), AniList (animes absents de TVmaze, films d'animation)
// et une seule requête à Wikipédia en anglais pour les affiches et les titres français manquants.
// Deux appels à Wikipédia par recherche : elle limite les appels rapprochés.

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

async function json(url, options) {
  let res = await fetch(url, options)
  // Trop d'appels rapprochés (429) : on attend le délai demandé, deux fois au plus.
  for (let retry = 1; res.status === 429 && retry <= 2; retry++) {
    const wait = Number(res.headers.get('retry-after')) || 1
    if (wait > 5) break
    await pause(wait * 1000 * retry)
    res = await fetch(url, options)
  }
  if (!res.ok) throw new Error('Source indisponible')
  return res.json()
}

export const simplify = (text) =>
  (text ?? '').normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim()

// « Le Roi lion (film, 2019) » → « Le Roi lion ».
const clean = (title) => title.replace(/ \([^)]*\)$/, '')

const yearOf = (text) => /\b(?:19|20)\d{2}\b/.exec(text ?? '')?.[0]

const SMALL_WORDS = new Set(['le', 'la', 'les', 'l', 'de', 'des', 'du', 'd', 'et', 'un', 'une', 'the', 'a', 'an', 'of', 'and'])
const words = (text) => simplify(text).split(' ').filter((w) => !SMALL_WORDS.has(w))

// 0 : titre exact, 1 : commence pareil ou contient tous les mots cherchés, 2 : le reste.
function score(name, term) {
  if (simplify(name) === term) return 0
  if (simplify(name).startsWith(term)) return 1
  const have = new Set(words(name))
  const wanted = words(term)
  return wanted.length && wanted.every((w) => have.has(w)) ? 1 : 2
}

async function wikiQuery(lang, params) {
  const query = new URLSearchParams({ action: 'query', format: 'json', origin: '*', ...params })
  return (await json(`https://${lang}.wikipedia.org/w/api.php?${query}`)).query ?? {}
}

async function wiki(lang, params) {
  const { pages = {} } = await wikiQuery(lang, params)
  return Object.values(pages).sort((a, b) => (a.index ?? 0) - (b.index ?? 0))
}

const POSTERS = { piprop: 'thumbnail', pithumbsize: '460', pilicense: 'any' }

// Une seule recherche française : les titres avec leur nom anglais, et les films.
async function inFrench(query) {
  const pages = await wiki('fr', {
    generator: 'search', gsrsearch: query, gsrlimit: '50',
    prop: 'langlinks|description', lllang: 'en', lllimit: 'max',
  })
  const works = pages.filter((p) =>
    /^(série|mini-série|feuilleton|film|manga|anime|dessin animé|light novel|franchise|long métrage|court métrage)/i.test(p.description ?? '')
    // Des articles « sur » un film se présentent parfois comme lui.
    && !/^(Production|Liste|Musique|Distribution) /.test(p.title))
  const english = (p) => p.langlinks?.[0]['*']

  return {
    translations: works.filter(english).slice(0, 10).map((p) => ({ fr: clean(p.title), en: clean(english(p)) })),
    films: works.filter((p) => /^(film|long métrage|court métrage)/i.test(p.description)).map((p) => ({
      type: 'film',
      title: clean(p.title),
      names: english(p) ? [clean(p.title), clean(english(p))] : [clean(p.title)],
      french: true,
      page: english(p), // page anglaise, où se trouve l'affiche
      year: yearOf(p.description),
      image: '', // sans affiche, le film reste proposé
    })),
  }
}

// Pour une recherche faite en anglais, ou un film sans page française.
async function englishFilms(query) {
  const pages = await wiki('en', {
    generator: 'search', gsrsearch: `${query} film`, gsrlimit: '20', prop: 'pageimages|description', ...POSTERS,
  })
  return pages
    // La description d'un film commence par son année : « 2010 film by … ».
    .filter((p) => p.thumbnail && /^\d{4}\b.*\bfilm\b/i.test(p.description ?? ''))
    .map((p) => ({
      type: 'film',
      title: clean(p.title),
      names: [clean(p.title)],
      page: p.title,
      year: p.description.slice(0, 4),
      image: p.thumbnail.source,
    }))
}

async function shows(term) {
  const data = await json('https://api.tvmaze.com/search/shows?q=' + encodeURIComponent(term))
  return data
    .filter(({ show }) => show.image)
    .slice(0, 5)
    .map(({ show }) => ({
      type: show.type === 'Animation' && show.language === 'Japanese' ? 'anime' : 'serie',
      title: show.name,
      names: [show.name],
      year: show.premiered?.slice(0, 4),
      image: show.image.medium,
      tvmaze: show.id,
    }))
}

const SERIES_FORMATS = ['TV', 'TV_SHORT', 'ONA']

async function animes(first, second) {
  const data = await json('https://graphql.anilist.co', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      query: `query($a:String,$b:String){
        a:Page(perPage:8){media(search:$a,type:ANIME,isAdult:false){...m}}
        b:Page(perPage:8){media(search:$b,type:ANIME,isAdult:false){...m}}
      }
      fragment m on Media{format title{romaji english}coverImage{large}seasonYear relations{edges{relationType node{type format}}}}`,
      variables: { a: first, b: second },
    }),
  })
  return [...data.data.a.media, ...data.data.b.media]
    .filter((m) => m.format === 'MOVIE' || SERIES_FORMATS.includes(m.format))
    // Les suites ne sont pas proposées à part : les saisons se cochent dans la fiche.
    .filter((m) => m.format === 'MOVIE' || !m.relations.edges.some((e) =>
      e.relationType === 'PREQUEL' && e.node.type === 'ANIME' && SERIES_FORMATS.includes(e.node.format)))
    .map((m) => ({
      type: m.format === 'MOVIE' ? 'film' : 'anime',
      title: m.title.english || m.title.romaji,
      names: [m.title.english, m.title.romaji].filter(Boolean),
      year: m.seasonYear && String(m.seasonYear),
      image: m.coverImage.large,
    }))
}

// Nature attendue de la page anglaise, et précisions à essayer quand le nom seul est ambigu.
const KINDS = { anime: /manga|anime|television|series|novel|franchise/i, serie: /television|series|manga|novel|franchise/i, film: /film/i }
const VARIANTS = { anime: [' (TV series)', ' (manga)'], serie: [' (TV series)'], film: [' (film)'] }

// Complète les suggestions retenues avec les pages Wikipédia anglaises (redirections comprises) :
// l'affiche des films trouvés en français, le titre français des autres.
export async function complete(list) {
  for (const s of list) s.originals = [...s.names]
  const films = list.filter((s) => s.french && s.page)
  const others = list.filter((s) => !s.french)
  const plain = (s) => (s.page ? [s.page] : s.originals)
  const precise = (s) => plain(s).flatMap((name) => VARIANTS[s.type].map((v) => name + v))

  // Une seule requête, limitée à 50 titres : les noms sûrs passent en premier.
  const titles = [...new Set([...films.map((s) => s.page), ...others.flatMap(plain), ...others.flatMap(precise)])]
    .filter((name) => !/[|#<>[\]{}]/.test(name))
    .slice(0, 50)
  if (!titles.length) return
  const { pages = {}, normalized = [], redirects = [] } = await wikiQuery('en', {
    titles: titles.join('|'), redirects: '1', prop: 'langlinks|description|pageimages',
    lllang: 'fr', lllimit: 'max', ...POSTERS,
  })
  const moved = new Map([...normalized, ...redirects].map((r) => [r.from, r.to]))
  const byTitle = new Map(Object.values(pages).map((p) => [p.title, p]))
  const follow = (name) => {
    let target = name
    for (let hop = 0; hop < 3 && moved.has(target); hop++) target = moved.get(target)
    return target
  }

  for (const s of films) {
    const page = byTitle.get(follow(s.page))
    s.image = page?.thumbnail?.source ?? ''
    s.year ??= yearOf(page?.description)
  }

  for (const s of others) {
    for (const name of [...plain(s), ...precise(s)]) {
      const target = follow(name)
      const page = byTitle.get(target)
      const french = page?.langlinks?.[0]['*']
      const description = page?.description ?? ''
      if (!french || !KINDS[s.type].test(description) || /video game/i.test(description)) continue
      // Une œuvre dérivée redirigée vers la principale, elle aussi proposée, garde son nom d'origine.
      const parent = simplify(clean(target))
      if (simplify(clean(name)).startsWith(parent + ' ')
        && list.some((o) => o !== s && o.originals.some((n) => simplify(n) === parent))) continue
      const title = clean(french)
      if (simplify(title) !== simplify(s.title)) s.original = s.title
      s.title = title
      s.names.push(title)
      break
    }
  }
}

// Évite de réinterroger les sources pour un titre déjà cherché.
const cache = new Map()

export async function suggest(query) {
  const wanted = simplify(query)
  if (cache.has(wanted)) return cache.get(wanted)

  let partial = false
  const { translations, films } = await inFrench(query)
    .catch(() => ((partial = true), { translations: [], films: [] }))
  const french = new Map()
  for (const t of translations) if (!french.has(simplify(t.en))) french.set(simplify(t.en), t.fr)

  // Titres anglais à chercher en plus : le meilleur résultat et ceux dont le nom français correspond.
  const extra = [...new Set(translations
    .filter((t, i) => i === 0 || simplify(t.fr).includes(wanted))
    .map((t) => t.en)
    .filter((en) => simplify(en) !== wanted))].slice(0, 2)

  const found = films.some((f) => f.names.some((n) => score(n, wanted) < 2))
  const answers = await Promise.allSettled([
    Promise.all([query, ...extra].map(shows)).then((lists) => lists.flat()),
    animes(query, extra[0] ?? query),
    found ? films : englishFilms(query).then((more) => [...films, ...more]),
  ])
  const lists = answers.map((a) => (a.status === 'fulfilled' ? a.value : []))
  partial ||= answers.some((a) => a.status === 'rejected')
  if (partial && !lists.flat().length) throw new Error('Aucune source ne répond')

  // Retire les doublons : TVmaze d'abord (il connaît les saisons), puis Wikipédia (titres français), puis AniList.
  const seen = new Set()
  const keep = (list, isShow) => list.filter((s) => {
    const keys = isShow
      ? [`id ${s.tvmaze}`, ...s.names.map((n) => `${s.type} ${simplify(n)}`)]
      : s.names.map((n) => `${s.type} ${simplify(n)}${s.type === 'film' ? ' ' + s.year : ''}`)
    // Le même anime porte parfois un nom plus long sur AniList (« Demon Slayer: Kimetsu no Yaiba »).
    const twin = !isShow && s.type === 'anime' && lists[0].some((t) => t.type === 'anime' && t.year === s.year
      && s.names.some((n) => simplify(n).startsWith(simplify(t.names[0]) + ' ')))
    const known = isShow ? seen.has(keys[0]) : twin || keys.some((k) => seen.has(k))
    if (!known) keys.forEach((k) => seen.add(k))
    return !known
  })
  const fromShows = keep(lists[0], true)
  const fromFilms = keep(lists[2], false)
  const fromAnimes = keep(lists[1], false)

  // Titre français à l'affichage quand la recherche française le connaît.
  for (const s of [...fromShows, ...fromAnimes, ...fromFilms]) {
    if (s.french) continue
    const name = s.names.map((n) => french.get(simplify(n))).find(Boolean)
    if (name) {
      if (simplify(name) !== simplify(s.title)) s.original = s.title
      s.title = name
      s.names.push(name)
    }
  }

  const terms = [wanted, ...extra.map(simplify)]
  const rank = (s) => Math.min(...s.names.flatMap((n) => terms.map((t) => score(n, t))))

  // Un résultat de chaque source à tour de rôle, puis les meilleurs d'abord.
  const mixed = []
  for (let i = 0; i < 40; i++) for (const list of [fromShows, fromAnimes, fromFilms]) if (list[i]) mixed.push({ ...list[i] })
  const close = mixed.some((s) => rank(s) < 2)
  const best = mixed
    // Séries et films ramènent des titres sans rapport : on les écarte s'il y a de vraies correspondances.
    .filter((s) => !(close && s.type !== 'anime' && rank(s) === 2))
    .sort((a, b) => rank(a) - rank(b))
    .slice(0, 24) // assez pour une saga complète, la liste défile

  await complete(best).catch(() => (partial = true))
  if (!partial) cache.set(wanted, best)
  return Object.assign([...best], { partial })
}

// Saisons d'une fiche déjà enregistrée, retrouvée d'après son titre (français ou anglais).
export async function findSeasons(title, type) {
  const wanted = simplify(title)
  const found = await suggest(title)
  const match = found.find((s) => s.tvmaze && s.type === type && s.names.some((n) => simplify(n) === wanted))
  return match ? seasonsOf(match.tvmaze) : []
}

// Saisons déjà diffusées d'une série ou d'un anime : [{ number, year }].
export async function seasonsOf(id) {
  const today = new Date().toISOString().slice(0, 10)
  return (await json(`https://api.tvmaze.com/shows/${id}/seasons`))
    .filter((s) => s.premiereDate && s.premiereDate <= today && s.number >= 1 && s.number <= 99)
    .map((s) => ({ number: s.number, year: s.premiereDate.slice(0, 4) }))
}
