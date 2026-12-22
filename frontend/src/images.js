// Réduit un fichier image avant envoi. Avec "square", recadre au centre (photo de profil).
export async function shrink(file, maxWidth, square = false) {
  const bitmap = await createImageBitmap(file)
  const width = square ? Math.min(bitmap.width, bitmap.height) : bitmap.width
  const height = square ? width : bitmap.height
  const scale = Math.min(1, maxWidth / width)
  const canvas = document.createElement('canvas')
  canvas.width = width * scale
  canvas.height = height * scale
  canvas.getContext('2d').drawImage(
    bitmap, (bitmap.width - width) / 2, (bitmap.height - height) / 2, width, height,
    0, 0, canvas.width, canvas.height,
  )
  return canvas.toDataURL('image/jpeg', 0.85)
}

// Suggestions sans clé : AniList (animes), TVmaze (séries), Wikipédia en anglais (films).
async function json(url, options) {
  const res = await fetch(url, options)
  if (!res.ok) throw new Error('Source indisponible')
  return res.json()
}

async function animes(query) {
  const data = await json('https://graphql.anilist.co', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      query: 'query($s:String){Page(perPage:6){media(search:$s,type:ANIME,isAdult:false){title{romaji english}coverImage{large}seasonYear}}}',
      variables: { s: query },
    }),
  })
  return data.data.Page.media.map((m) => ({
    type: 'anime',
    title: m.title.english || m.title.romaji,
    other: m.title.romaji,
    year: m.seasonYear,
    image: m.coverImage.large,
  }))
}

async function series(query) {
  const data = await json('https://api.tvmaze.com/search/shows?q=' + encodeURIComponent(query))
  return data
    // Les animes viennent déjà d'AniList.
    .filter(({ show }) => show.image && !(show.type === 'Animation' && show.language === 'Japanese'))
    .slice(0, 5)
    .map(({ show }) => ({ type: 'serie', title: show.name, year: show.premiered?.slice(0, 4), image: show.image.medium }))
}

async function films(query) {
  const params = new URLSearchParams({
    action: 'query', format: 'json', origin: '*',
    generator: 'search', gsrsearch: `${query} film`, gsrlimit: '10',
    prop: 'pageimages|description', piprop: 'thumbnail', pithumbsize: '460', pilicense: 'any',
  })
  const data = await json('https://en.wikipedia.org/w/api.php?' + params)
  return Object.values(data.query?.pages ?? {})
    // La description d'un film commence par son année : « 2010 film by … ».
    .filter((p) => p.thumbnail && /^\d{4}\b.*\bfilm\b/i.test(p.description ?? ''))
    .sort((a, b) => a.index - b.index)
    .map((p) => ({
      type: 'film',
      title: p.title.replace(/ \([^)]*film\)$/i, ''),
      year: p.description.slice(0, 4),
      image: p.thumbnail.source,
    }))
}

const simplify = (text = '') => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

// Évite de réinterroger les sources pour un titre déjà cherché : elles limitent le nombre d'appels.
const cache = new Map()

export async function suggest(query) {
  const wanted = simplify(query)
  if (cache.has(wanted)) return cache.get(wanted)

  const answers = await Promise.allSettled([animes(query), series(query), films(query)])
  const lists = answers.filter((a) => a.status === 'fulfilled').map((a) => a.value)
  if (!lists.length) throw new Error('Aucune source ne répond')

  // 0 : titre exact, 1 : commence pareil, 2 : le reste.
  const rank = (s) => Math.min(...[s.title, s.other].filter(Boolean).map((t) =>
    simplify(t) === wanted ? 0 : simplify(t).startsWith(wanted) ? 1 : 2))

  // Un résultat de chaque catégorie à tour de rôle, puis les meilleurs d'abord.
  const mixed = []
  for (let i = 0; i < 10; i++) for (const list of lists) if (list[i]) mixed.push(list[i])
  const close = mixed.some((s) => rank(s) < 2)
  const found = mixed
    // Séries et films ramènent des titres sans rapport : on les écarte s'il y a de vraies correspondances.
    // Les animes restent, leur titre affiché peut différer de celui cherché.
    .filter((s) => !(close && s.type !== 'anime' && rank(s) === 2))
    .sort((a, b) => rank(a) - rank(b))
    .slice(0, 8)
  const partial = lists.length < answers.length
  if (!partial) cache.set(wanted, found)
  return Object.assign([...found], { partial })
}
