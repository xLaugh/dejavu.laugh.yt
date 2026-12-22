<template>
  <!-- Le « déjà vu » : deux copies fantômes qui rejoignent le texte. -->
  <span class="echo">
    <span class="echo-ghost" aria-hidden="true"><slot /></span>
    <span class="echo-ghost" aria-hidden="true"><slot /></span>
    <span class="relative"><slot /></span>
  </span>
</template>
