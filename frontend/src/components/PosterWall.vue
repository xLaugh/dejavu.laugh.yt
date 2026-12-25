<script setup>
import { profileUrl } from '../router.js'
import { vReveal } from '../reveal.js'
import PosterCard from './PosterCard.vue'

defineProps({
  items: { type: Array, required: true },
  // Fiches sans pseudo : ce sont les siennes, elles mènent à ce profil.
  owner: { type: String, default: '' },
})
</script>

<template>
  <ul class="grid grid-cols-2 gap-x-5 gap-y-8 sm:grid-cols-[repeat(auto-fill,minmax(160px,1fr))]">
    <li v-for="(item, index) in items" :key="(item.pseudo ?? owner) + item.id">
      <div v-reveal :style="{ '--delay': `${(index % 6) * 70}ms` }">
        <a :href="profileUrl(item.pseudo ?? owner)" class="block">
          <PosterCard :item="item" />
          <span v-if="item.pseudo" class="block truncate text-sm text-accent">chez {{ item.pseudo }}</span>
        </a>
      </div>
    </li>
  </ul>
</template>
