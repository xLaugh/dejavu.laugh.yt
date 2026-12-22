<script setup>
import StarIcon from './StarIcon.vue'

defineProps({
  item: { type: Object, required: true },
  // Seul le propriétaire peut ouvrir une fiche.
  owner: Boolean,
})
const emit = defineEmits(['open'])
const TYPES = { anime: 'Anime', serie: 'Série', film: 'Film' }

// [1, 2, 3, 5] → « Saisons 1 à 3, 5 ».
function seasonsText(list = []) {
  if (!list.length) return ''
  const parts = []
  for (let start = 0, end = 0; start < list.length; start = end + 1) {
    end = start
    while (list[end + 1] === list[end] + 1) end++
    if (end - start >= 2) parts.push(`${list[start]} à ${list[end]}`)
    else parts.push(...list.slice(start, end + 1))
  }
  return (list.length > 1 ? 'Saisons ' : 'Saison ') + parts.join(', ')
}
</script>

<template>
  <component
    :is="owner ? 'button' : 'div'"
    :type="owner ? 'button' : undefined"
    class="group block w-full text-left"
    :class="{ 'cursor-pointer': owner }"
    @click="owner && emit('open')"
  >
    <span class="relative block aspect-2/3 w-full">
      <!-- Au survol, l'affiche laisse deux images rémanentes derrière elle. -->
      <template v-if="item.image">
        <img :src="item.image" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 size-full rounded-lg object-cover opacity-0 transition duration-500 ease-out group-hover:translate-x-4 group-hover:-translate-y-4 group-hover:opacity-20">
        <img :src="item.image" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 size-full rounded-lg object-cover opacity-0 transition duration-300 ease-out group-hover:translate-x-2 group-hover:-translate-y-2 group-hover:opacity-45">
      </template>
      <span
        class="relative grid size-full place-items-center overflow-hidden rounded-lg bg-raised font-title text-3xl uppercase text-muted transition duration-300 ease-out group-hover:-translate-x-1 group-hover:translate-y-1"
        :class="{ 'group-hover:outline-3 group-hover:-outline-offset-3 group-hover:outline-accent': owner }"
      >
        <img v-if="item.image" :src="item.image" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
        <template v-else>{{ item.title.slice(0, 2) }}</template>
        <span v-if="owner" class="absolute inset-x-0 bottom-0 translate-y-full bg-accent py-2 text-center font-sans text-sm font-bold text-black transition duration-200 group-hover:translate-y-0">
          Modifier
        </span>
      </span>
    </span>
    <span class="mt-2 block font-bold wrap-anywhere">{{ item.title }}</span>
    <span class="flex gap-0.5" role="img" :aria-label="item.stars ? `${item.stars.toLocaleString('fr-FR')} étoiles sur 5` : 'Pas encore noté'">
      <span v-for="n in 5" :key="n" class="star" :style="{ '--i': n }">
        <StarIcon :fill="Math.min(1, Math.max(0, item.stars - (n - 1)))" />
      </span>
    </span>
    <span class="block text-sm text-muted">{{ [TYPES[item.type], item.versions.join(' + ')].filter(Boolean).join(' · ') }}</span>
    <span v-if="item.seasons?.length" class="block text-sm text-muted">{{ seasonsText(item.seasons) }}</span>
  </component>
</template>
