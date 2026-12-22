// Rejoue une animation au survol, sans la couper si elle tourne encore.
// (Changer d'animation en CSS la relançait aussi quand la souris repartait.)
export function replay(root, selector, frames, duration) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return
  root.querySelectorAll(selector).forEach((element, index) => {
    if (element.getAnimations().some((a) => a.playState === 'running')) return
    element.animate(frames(index), { duration, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' })
  })
}
