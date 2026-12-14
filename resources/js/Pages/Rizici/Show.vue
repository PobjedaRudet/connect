<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

defineProps({
  assessment: { type: Object, required: true },
  departments: { type: Array, default: () => [] },
})

const ratingClass = {
  NR: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  SR: 'bg-amber-50 text-amber-800 ring-amber-200',
  VR: 'bg-orange-50 text-orange-700 ring-orange-200',
  VVR: 'bg-rose-50 text-rose-700 ring-rose-200',
}

function statusClass(status) {
  return status === 'approved'
    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
    : 'bg-amber-50 text-amber-800 ring-amber-200'
}
</script>

<template>
  <AppLayout title="Procjena rizika">
    <Head :title="`Procjena rizika ${assessment.year}`" />
    <RiziciNav />

    <div class="mx-auto max-w-7xl px-4 pb-10 sm:px-6 lg:px-8">
      <header class="mb-4 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-3">
          <Link :href="route('rizici.index', { godina: assessment.year })" class="text-xs font-semibold text-slate-500 hover:text-rose-700">&larr; Dashboard</Link>
          <h1 class="text-lg font-semibold text-slate-900">Procjena rizika {{ assessment.year }}</h1>
          <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide ring-1" :class="statusClass(assessment.status)">
            {{ assessment.status_label }}
          </span>
          <span class="text-xs text-slate-500">Odaberite odjel za pregled i unos rizika.</span>
        </div>
        <Link :href="route('rizici.obrazac', assessment.id)" class="w-fit rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700">
          Godišnji obrazac
        </Link>
      </header>

      <section v-if="departments.length === 0" class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500 shadow-sm">
        Nema odjela.
      </section>

      <section v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <Link
          v-for="department in departments"
          :key="department.id"
          :href="route('rizici.odjel', [assessment.id, department.id])"
          class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm transition hover:border-rose-300 hover:bg-rose-50/60"
        >
          <div class="min-w-0"><h2 class="truncate text-sm font-semibold text-slate-900">{{ department.name }}</h2>

          <p class="text-xs text-slate-500">{{ department.risk_count ? department.risk_count + ' rizika' : 'nema rizika' }}</p></div>

          <div class="shrink-0">
            <span
              v-if="department.highest_rating"
              class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-bold ring-1"
              :class="ratingClass[department.highest_rating] || 'bg-slate-50 text-slate-700 ring-slate-200'"
            >
              {{ department.highest_rating }}
            </span>
          </div>
        </Link>
      </section>
    </div>
  </AppLayout>
</template>
