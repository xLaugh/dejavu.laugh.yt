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
