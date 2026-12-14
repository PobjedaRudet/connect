<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { KAPIJA_FUNKCIJE, POSJETE_FUNKCIJE, PPZ_FUNKCIJE, POSTAVKE_FUNKCIJE, U_KRUGU_FUNKCIJE, userCan } from '@/Components/TrecaLica/format.js'

const page = usePage()
const user = computed(() => page.props?.auth?.user ?? null)

const ICONS = {
  najave: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2',
  firme: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
  lica: 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m9.12-1.26a4 4 0 10-5.24 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
  kapija: 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6',
  krug: 'M17.66 16.66L13.41 20.9a2 2 0 01-2.83 0l-4.24-4.24a8 8 0 1111.32 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z',
  posjete: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
  hitni: 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z',
  postavke: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
}

const groups = computed(() => [
  {
    title: 'Evidencija',
    links: [
      { label: 'Najave', route: 'treca-lica.najave.index', match: 'treca-lica.najave.*', allowed: PPZ_FUNKCIJE, icon: ICONS.najave },
      { label: 'Firme', route: 'treca-lica.firme.index', match: 'treca-lica.firme.*', allowed: PPZ_FUNKCIJE, icon: ICONS.firme },
      { label: 'Lica', route: 'treca-lica.lica.index', match: 'treca-lica.lica.*', allowed: PPZ_FUNKCIJE, icon: ICONS.lica },
    ],
  },
  {
    title: 'Kapija',
    links: [
      { label: 'Kapija', route: 'treca-lica.kapija', match: 'treca-lica.kapija', allowed: KAPIJA_FUNKCIJE, icon: ICONS.kapija },
      { label: 'U krugu', route: 'treca-lica.u-krugu', match: 'treca-lica.u-krugu', allowed: U_KRUGU_FUNKCIJE, icon: ICONS.krug },
      { label: 'Evidencija posjeta', route: 'treca-lica.posjete.index', match: 'treca-lica.posjete.*', allowed: POSJETE_FUNKCIJE, icon: ICONS.posjete },
    ],
  },
].map((g) => ({ ...g, links: g.links.filter((l) => userCan(user.value, l.allowed)) })).filter((g) => g.links.length))

const canHitni = computed(() => userCan(user.value, PPZ_FUNKCIJE))
const canPostavke = computed(() => userCan(user.value, POSTAVKE_FUNKCIJE))

function isActive(pattern) {
  try {
    return route().current(pattern)
  } catch {
    return false
  }
}
</script>

<template>
  <nav class="mb-6 rounded-2xl border border-slate-200 bg-white/90 shadow-sm print:hidden">
    <div class="flex flex-col gap-3 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span class="inline-flex items-center gap-2 pr-1 text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">
          <span class="h-2 w-2 rounded-full bg-cyan-500"></span>
          Treća lica
        </span>

        <div v-for="(group, gi) in groups" :key="group.title" class="flex items-center gap-1.5">
          <span v-if="gi > 0" class="mr-2 hidden h-6 w-px bg-slate-200 sm:block"></span>
          <Link
            v-for="link in group.links"
            :key="link.match"
            :href="route(link.route)"
            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition"
            :class="isActive(link.match)
              ? 'bg-slate-900 text-white shadow'
              : 'text-slate-600 hover:bg-cyan-50 hover:text-cyan-700'"
          >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" :d="link.icon" /></svg>
            {{ link.label }}
          </Link>
        </div>
      </div>

      <div v-if="canHitni || canPostavke" class="flex shrink-0 items-center gap-2">
        <Link
          v-if="canHitni"
          :href="route('treca-lica.hitni.index')"
          class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-sm font-semibold transition"
          :class="isActive('treca-lica.hitni.*')
            ? 'bg-red-600 text-white shadow shadow-red-500/30'
            : 'bg-red-50 text-red-700 ring-1 ring-red-200 hover:bg-red-100'"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="ICONS.hitni" /></svg>
          Hitni ulazi
        </Link>
        <Link
          v-if="canPostavke"
          :href="route('treca-lica.postavke.edit')"
          title="Postavke"
          class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition"
          :class="isActive('treca-lica.postavke.*')
            ? 'bg-slate-900 text-white shadow'
            : 'text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" :d="ICONS.postavke" /></svg>
          Postavke
        </Link>
      </div>
    </div>
  </nav>
</template>
