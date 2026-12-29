<script setup>
import { computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  assessments: { type: Array, default: () => [] },
  assessment: { type: Object, default: null },
  departments: { type: Array, default: () => [] },
  is_manager: { type: Boolean, default: false },
})

const RATINGS = ['VVR', 'VR', 'SR', 'NR']
const ratingBar = { NR: 'bg-slate-300', SR: 'bg-yellow-400', VR: 'bg-orange-500', VVR: 'bg-red-600' }
const ratingBadge = {
  NR: 'bg-slate-100 text-slate-700 ring-slate-300',
  SR: 'bg-yellow-100 text-yellow-900 ring-yellow-300',
  VR: 'bg-orange-100 text-orange-900 ring-orange-300',
  VVR: 'bg-red-100 text-red-800 ring-red-300',
}
const levelBadge = { read: 'bg-sky-50 text-sky-700 ring-sky-200', write: 'bg-emerald-50 text-emerald-700 ring-emerald-200' }
const levelLabel = { read: 'Čitanje', write: 'Unos' }

const totals = computed(() => ({
  risks: props.departments.reduce((sum, d) => sum + d.total, 0),
  critical: props.departments.reduce((sum, d) => sum + d.critical, 0),
}))

function pct(value, of) {
  return of ? (value / of) * 100 : 0
}

function selectYear(year) {
  router.get(route('rizici.unos.index'), { godina: year }, { preserveScroll: true, preserveState: true })
}

function statusClass(status) {
  return status === 'approved'
    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
    : 'bg-amber-50 text-amber-800 ring-amber-200'
}
</script>

<template>
  <AppLayout title="Rizici — unos za odjel">
    <Head title="Rizici — unos za odjel" />
    <RiziciNav />

    <div class="mx-auto max-w-7xl space-y-4 px-4 pb-10 sm:px-6 lg:px-8">
      <header class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-3">
          <h1 class="text-lg font-semibold text-slate-900">Unos za odjel</h1>
          <div v-if="assessments.length" class="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-0.5">
            <button
              v-for="a in assessments"
              :key="a.id"
              type="button"
              class="rounded-md px-2.5 py-1 text-xs font-semibold transition"
              :class="assessment && a.id === assessment.id ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
              @click="selectYear(a.year)"
            >
              {{ a.year }}
            </button>
          </div>
          <span v-if="assessment" class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide ring-1" :class="statusClass(assessment.status)">
            {{ assessment.status_label }}
          </span>
        </div>
        <p v-if="assessment" class="text-xs text-slate-500">
          {{ departments.length }} {{ departments.length === 1 ? 'odjel' : 'odjela' }} · {{ totals.risks }} rizika · <span class="font-semibold text-orange-600">{{ totals.critical }} kritičnih</span>
        </p>
      </header>

      <p v-if="!assessment" class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">
        Još nema otvorene godine procjene. Otvara je Šef službe za SZOI.
      </p>

      <template v-else>
        <p v-if="!assessment.editable" class="rounded-xl bg-slate-50 px-4 py-2 text-sm text-slate-600 ring-1 ring-slate-200">
          Godina {{ assessment.year }} je odobrena i može se samo pregledati.
        </p>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          <Link
            v-for="dep in departments"
            :key="dep.id"
            :href="route('rizici.unos.odjel', [assessment.id, dep.id])"
            class="block rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm transition hover:border-rose-300 hover:bg-rose-50/40"
          >
            <div class="flex items-start justify-between gap-2">
              <h2 class="text-sm font-semibold text-slate-900">{{ dep.name }}</h2>
              <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1" :class="levelBadge[dep.level]">{{ levelLabel[dep.level] }}</span>
            </div>

            <div class="mt-2 flex items-center gap-3 text-xs text-slate-600">
              <span><span class="text-base font-bold tabular-nums text-slate-900">{{ dep.total }}</span> rizika</span>
              <span v-if="dep.critical" class="font-semibold text-orange-600">{{ dep.critical }} krit.</span>
              <span v-if="dep.highest_rating" class="ml-auto inline-flex rounded px-1.5 py-0.5 text-[11px] font-bold ring-1" :class="ratingBadge[dep.highest_rating]">{{ dep.highest_rating }}</span>
            </div>

            <div class="mt-2 flex h-1.5 overflow-hidden rounded-full bg-slate-100">
              <div v-for="r in RATINGS" :key="r" :class="ratingBar[r]" :style="{ width: pct(dep.ratings[r], dep.total) + '%' }"></div>
            </div>
          </Link>
        </section>
      </template>
    </div>
  </AppLayout>
</template>
