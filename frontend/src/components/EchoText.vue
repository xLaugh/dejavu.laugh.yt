<script setup>
import { replay } from '../replay.js'

// Les deux copies partent chacune d'un côté.
const frames = (index) => {
  const side = index ? 1 : -1
  return [
    { transform: `translate(${side * 0.18}em, ${side * -0.04}em)`, opacity: 0.6 },
    { transform: 'none', opacity: 0 },
  ]
}
const again = (event) => replay(event.currentTarget, '.echo-ghost', frames, 900)
</script>

<template>
  <!-- Le « déjà vu » : deux copies fantômes qui rejoignent le texte. -->
  <span class="echo" @mouseenter="again">
    <span class="echo-ghost" aria-hidden="true"><slot /></span>
    <span class="echo-ghost" aria-hidden="true"><slot /></span>
    <span class="relative"><slot /></span>
  </span>
</template>
