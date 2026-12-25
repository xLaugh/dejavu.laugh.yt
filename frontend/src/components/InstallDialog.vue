<script setup>
import { install, ios } from '../install.js'
import BaseDialog from './BaseDialog.vue'
</script>

<template>
  <BaseDialog title="Installer l’application" @close="install.help = false">
    <p class="mb-4 text-muted">Déjà Vu aura son icône sur ton écran d’accueil et s’ouvrira en plein écran.</p>
    <ol v-if="ios" class="mb-6 grid list-decimal gap-2 pl-5">
      <li>Touche le bouton <strong>Partager</strong> (le carré avec une flèche vers le haut).</li>
      <li>Choisis <strong>Sur l’écran d’accueil</strong>.</li>
      <li>Touche <strong>Ajouter</strong>.</li>
    </ol>
    <ol v-else class="mb-6 grid list-decimal gap-2 pl-5">
      <li>Ouvre le menu du navigateur (les trois points ou les trois traits).</li>
      <li>Choisis <strong>Installer l’application</strong> ou <strong>Ajouter à l’écran d’accueil</strong>.</li>
    </ol>
    <div class="flex justify-end">
      <button type="button" class="btn btn-primary" @click="install.help = false">Compris</button>
    </div>
  </BaseDialog>
</template>
