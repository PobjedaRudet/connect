<script setup>
import { Link } from '@inertiajs/vue3'

const links = [
  { label: 'Uposlenici', href: route('pregledi.index'), route: 'pregledi.index' },
  { label: 'Ljekarski pregledi', href: route('pregledi.upcoming'), route: 'pregledi.upcoming' },
  { label: 'Kontrolni pregledi', href: route('pregledi.kontrolni'), route: 'pregledi.kontrolni' },
  { label: 'Idući mjesec', href: route('pregledi.nextMonth'), route: 'pregledi.nextMonth' },
  { label: 'Izvještaj', href: route('ppz.izvjestajPregledi'), route: 'ppz.izvjestajPregledi' },
  { label: 'Treća lica', href: route('treca-lica.najave.index'), route: 'treca-lica.*', exclude: ['treca-lica.posjete.*', 'treca-lica.hitni.*'] },
  { label: 'Evidencija posjeta', href: route('treca-lica.posjete.index'), route: 'treca-lica.posjete.*' },
]

function isActive(r, exclude = []) {
  try {
    return route().current(r) && !exclude.some((x) => route().current(x))
  } catch {
    return false
  }
}
</script>

<template>
  <nav class="relative mb-8 overflow-hidden rounded-2xl border border-slate-200/70 bg-gradient-to-r from-white via-slate-50 to-cyan-50 shadow-sm">
    <div class="pointer-events-none absolute -left-8 -top-8 h-28 w-28 rounded-full bg-cyan-200/35 blur-2xl"></div>
    <div class="pointer-events-none absolute -right-10 -bottom-10 h-32 w-32 rounded-full bg-sky-300/30 blur-2xl"></div>

    <div class="relative mx-auto max-w-6xl px-4 py-3 sm:px-6 lg:px-8">
      <div class="flex flex-wrap items-center gap-1.5 scrollbar-hide xl:flex-nowrap xl:overflow-x-auto">
        <Link
          :href="route('ppz.dashboard')"
          class="shrink-0 rounded-xl px-3.5 py-2.5 text-sm font-semibold transition-all duration-200"
          :class="route().current('ppz.dashboard')
            ? 'bg-slate-900 text-white shadow-lg shadow-slate-900/20'
            : 'bg-white/80 text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'"
        >
          PPZ centar
        </Link>

        <Link
          v-for="link in links"
          :key="link.route"
          :href="link.href"
          class="shrink-0 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-all duration-200"
          :class="isActive(link.route, link.exclude)
            ? 'bg-cyan-600 text-white shadow-lg shadow-cyan-500/20'
            : 'bg-white/80 text-slate-600 ring-1 ring-slate-200 hover:bg-cyan-50 hover:text-cyan-700'"
        >
          {{ link.label }}
        </Link>

        <Link
          :href="route('treca-lica.hitni.index')"
          class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-all duration-200"
          :class="isActive('treca-lica.hitni.*')
            ? 'bg-red-600 text-white shadow-lg shadow-red-500/20'
            : 'bg-white/80 text-red-600 ring-1 ring-red-200 hover:bg-red-50 hover:text-red-700'"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" /></svg>
          Hitni ulazi
        </Link>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.scrollbar-hide::-webkit-scrollbar {
  display: none;
}

.scrollbar-hide {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
