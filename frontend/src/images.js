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

// Recherche d'affiches sans clé : AniList pour les animes, TVmaze pour les séries.
export async function findPosters(title, type) {
  if (type === 'anime') {
    const res = await fetch('https://graphql.anilist.co', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        query: 'query($s:String){Page(perPage:8){media(search:$s,type:ANIME){title{romaji english}coverImage{large}}}}',
        variables: { s: title },
      }),
    })
    const json = await res.json()
    return json.data.Page.media.map((m) => ({ title: m.title.english || m.title.romaji, image: m.coverImage.large }))
  }
  const res = await fetch('https://api.tvmaze.com/search/shows?q=' + encodeURIComponent(title))
  return (await res.json())
    .filter((r) => r.show.image)
    .slice(0, 8)
    .map((r) => ({ title: r.show.name, image: r.show.image.medium }))
}
