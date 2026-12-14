<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
  links: { type: Array, default: () => [] },
})

function label(text) {
  return String(text)
    .replace('&laquo; Previous', '‹')
    .replace('Next &raquo;', '›')
    .replace('pagination.previous', '‹')
    .replace('pagination.next', '›')
}
</script>

<template>
  <nav v-if="links.length > 3" class="flex flex-wrap justify-center gap-1 px-4 py-4">
    <template v-for="(link, i) in links" :key="i">
      <Link
        v-if="link.url"
        :href="link.url"
        preserve-scroll
        class="min-w-9 rounded-lg px-3 py-1.5 text-center text-sm"
        :class="link.active ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'"
      >{{ label(link.label) }}</Link>
      <span v-else class="min-w-9 rounded-lg px-3 py-1.5 text-center text-sm text-slate-300">{{ label(link.label) }}</span>
    </template>
  </nav>
</template>
