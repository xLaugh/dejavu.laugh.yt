<script setup>
import { session } from '../store.js'
</script>

<template>
  <article class="mx-auto w-full max-w-2xl px-4 py-10 leading-relaxed [&_h3]:mt-8 [&_h3]:mb-2 [&_h3]:font-title [&_h3]:text-2xl [&_h3]:uppercase [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5">
    <h2 class="font-title text-5xl uppercase leading-none">Confidentialité</h2>
    <p class="mt-4 text-muted">Déjà Vu est un petit site personnel, sans publicité ni mesure d’audience.</p>

    <h3>Ce qui est enregistré</h3>
    <ul>
      <li>Ton pseudo et ton mot de passe, ce dernier sous une forme chiffrée que personne ne peut relire.</li>
      <li>Ta photo de profil, si tu en ajoutes une.</li>
      <li>Ta liste : titres, notes, versions, saisons et affiches.</li>
      <li>Tes amis, demandes et blocages.</li>
      <li>L’adresse IP, quelques minutes, pour limiter les essais de mot de passe. Les journaux techniques du serveur la conservent aussi.</li>
    </ul>
    <p class="mt-2">Aucune adresse e-mail, aucun nom, aucune date de naissance. Un seul cookie, qui te garde connecté.</p>

    <h3>Qui voit quoi</h3>
    <ul>
      <li>Ta liste suit le réglage choisi dans les paramètres : publique, amis ou privée.</li>
      <li>Si ta liste est publique, ton pseudo, ta photo et tes derniers ajouts apparaissent sur la page d’accueil.</li>
      <li>Ton pseudo et ta photo sont visibles des membres connectés.</li>
      <li>L’administrateur du site voit les pseudos, photos et le nombre de titres, et peut retirer une photo ou supprimer un compte. Il gère aussi la base de données du serveur.</li>
    </ul>

    <h3>Services extérieurs</h3>
    <p>
      Quand tu cherches un titre, ton navigateur interroge Wikipédia, TVmaze et AniList. Les affiches sont chargées
      depuis ces sites, et les polices depuis Google Fonts. Ces services voient donc ton adresse IP, comme n’importe quel site visité.
    </p>

    <h3>Supprimer tes données</h3>
    <p>
      « Paramètres », puis « Supprimer mon compte », efface ton compte et ta liste.
      Des copies de sauvegarde sont gardées deux semaines, puis effacées.
    </p>
    <p v-if="session.moi" class="mt-6"><a href="/parametres" class="btn">Ouvrir les paramètres</a></p>
  </article>
</template>
