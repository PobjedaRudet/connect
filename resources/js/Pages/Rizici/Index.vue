<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  assessments: { type: Array, default: () => [] },
  dashboard: { type: Object, default: null },
})

const RATINGS = ['VVR', 'VR', 'SR', 'NR']
const ratingLabel = { VVR: 'Vrlo visok', VR: 'Visok', SR: 'Srednji', NR: 'Nizak' }
const ratingBadge = {
  NR: 'bg-slate-100 text-slate-700 ring-slate-300',
  SR: 'bg-yellow-100 text-yellow-900 ring-yellow-300',
  VR: 'bg-orange-100 text-orange-900 ring-orange-300',
  VVR: 'bg-red-100 text-red-800 ring-red-300',
}
const ratingBar = { NR: 'bg-slate-300', SR: 'bg-yellow-400', VR: 'bg-orange-500', VVR: 'bg-red-600' }
const ratingCell = { NR: 'bg-slate-100', SR: 'bg-yellow-100', VR: 'bg-orange-200', VVR: 'bg-red-300' }

const showNewYear = ref(false)
const form = useForm({ year: new Date().getFullYear() })

function submit() {
  form.post(route('rizici.store'))
}

function selectYear(year) {
  router.get(route('rizici.index'), { godina: year }, { preserveScroll: true, preserveState: true })
}

const d = computed(() => props.dashboard)
const total = computed(() => d.value?.kpi.total ?? 0)

function pct(value, of) {
  return of ? Math.round((value / of) * 1000) / 10 : 0
}

const maxStandard = computed(() => Math.max(1, ...(d.value?.by_standard ?? []).map((s) => s.total)))

function matrixCount(probability, impact) {
  const row = d.value?.matrix?.[probability] ?? d.value?.matrix?.[String(probability)]
  return row?.[impact] ?? row?.[String(impact)] ?? 0
}

function matrixRating(probability, impact) {
  const row = d.value?.rating_matrix?.[probability] ?? d.value?.rating_matrix?.[String(probability)]
  return row?.[impact] ?? row?.[String(impact)] ?? 'NR'
}

const kpis = computed(() => {
  const k = d.value?.kpi
  if (!k) return []
  return [
    { label: 'Ukupno rizika', value: k.total, hint: `${k.departments_with_risks} od ${k.departments_total} odjela` },
    { label: 'Kritični (VR + VVR)', value: k.critical, hint: `${pct(k.critical, k.total)}% svih rizika`, tone: k.critical ? 'text-orange-600' : '' },
    { label: 'Vrlo visoki (VVR)', value: k.very_high, hint: 'zahtijevaju neposrednu akciju', tone: k.very_high ? 'text-red-600' : '' },
    { label: 'Prilike', value: k.opportunities, hint: 'zapisi s aktivnošću prilike' },
    { label: 'Prosjek V × U', value: k.average_score, hint: 'od maksimalnih 25' },
  ]
})

function statusClass(status) {
  return status === 'approved'
    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
    : 'bg-amber-50 text-amber-800 ring-amber-200'
}

const card = 'rounded-xl border border-slate-200 bg-white shadow-sm'
const cardHead = 'flex items-center justify-between border-b border-slate-100 px-4 py-2.5'
const cardTitle = 'text-sm font-semibold text-slate-800'
</script>

<template>
  <AppLayout title="Procjena rizika">
    <Head title="Procjena rizika" />
    <RiziciNav />

    <div class="mx-auto max-w-7xl space-y-4 px-4 pb-10 sm:px-6 lg:px-8">
      <!-- Zaglavlje -->
      <header class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-3">
          <h1 class="text-lg font-semibold text-slate-900">Procjena rizika</h1>
          <div v-if="assessments.length" class="flex flex-wrap gap-1 rounded-lg bg-slate-100 p-0.5">
            <button
              v-for="a in assessments"
              :key="a.id"
              type="button"
              class="rounded-md px-2.5 py-1 text-xs font-semibold transition"
              :class="d && a.id === d.assessment.id ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
              @click="selectYear(a.year)"
            >
              {{ a.year }}
            </button>
          </div>
          <span v-if="d" class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide ring-1" :class="statusClass(d.assessment.status)">
            {{ d.assessment.status_label }}
          </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <template v-if="d">
            <Link :href="route('rizici.show', d.assessment.id)" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700">Odjeli i unos</Link>
            <Link :href="route('rizici.obrazac', d.assessment.id)" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50">Godišnji obrazac</Link>
          </template>
          <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50" @click="showNewYear = !showNewYear">
            + Nova godina
          </button>
        </div>
      </header>

      <form v-if="showNewYear || !assessments.length" class="flex flex-wrap items-start gap-2 rounded-xl border border-dashed border-slate-300 bg-white px-4 py-3" @submit.prevent="submit">
        <div>
          <label for="year" class="sr-only">Godina</label>
          <input id="year" v-model="form.year" type="number" min="2000" max="2100" required class="w-28 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-sm focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-200" />
          <p v-if="form.errors.year" class="mt-1 text-xs text-rose-600">{{ form.errors.year }}</p>
        </div>
        <button type="submit" :disabled="form.processing" class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-60">Otvori godinu</button>
        <p class="self-center text-xs text-slate-500">Godina mora biti jedinstvena. Nova procjena počinje kao nacrt.</p>
      </form>

      <p v-if="!d" class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">
        Još nema otvorenih godina. Otvorite prvu godinu iznad.
      </p>

      <template v-else>
        <!-- KPI -->
        <section class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
          <div v-for="k in kpis" :key="k.label" :class="card" class="px-4 py-3">
            <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">{{ k.label }}</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-900" :class="k.tone">{{ k.value }}</p>
            <p class="mt-0.5 truncate text-xs text-slate-500">{{ k.hint }}</p>
          </div>
        </section>

        <!-- Raspodjela, matrica, standardi -->
        <section class="grid gap-4 lg:grid-cols-3">
          <div :class="card">
            <div :class="cardHead"><h2 :class="cardTitle">Raspodjela po ocjeni</h2><span class="text-xs text-slate-500">{{ total }} ukupno</span></div>
            <div class="space-y-3 px-4 py-3">
              <div class="flex h-2.5 overflow-hidden rounded-full bg-slate-100">
                <div v-for="r in RATINGS" :key="r" :class="ratingBar[r]" :style="{ width: pct(d.by_rating[r], total) + '%' }"></div>
              </div>
              <ul class="space-y-1.5">
                <li v-for="r in RATINGS" :key="r" class="flex items-center justify-between text-sm">
                  <span class="flex items-center gap-2">
                    <span class="inline-block h-2.5 w-2.5 rounded-sm" :class="ratingBar[r]"></span>
                    <span class="font-semibold text-slate-800">{{ r }}</span>
                    <span class="text-slate-500">{{ ratingLabel[r] }}</span>
                  </span>
                  <span class="tabular-nums text-slate-700">{{ d.by_rating[r] }} <span class="text-xs text-slate-400">({{ pct(d.by_rating[r], total) }}%)</span></span>
                </li>
              </ul>
            </div>
          </div>

          <div :class="card">
            <div :class="cardHead"><h2 :class="cardTitle">Matrica rizika (V × U)</h2><span class="text-xs text-slate-500">broj rizika</span></div>
            <div class="px-4 py-3">
              <div class="grid grid-cols-[auto_repeat(5,minmax(0,1fr))] gap-1 text-center text-xs">
                <template v-for="p in [5, 4, 3, 2, 1]" :key="p">
                  <div class="flex items-center justify-end pr-1 font-semibold text-slate-500">V{{ p }}</div>
                  <div
                    v-for="u in [1, 2, 3, 4, 5]"
                    :key="u"
                    class="flex h-8 items-center justify-center rounded font-semibold tabular-nums"
                    :class="[ratingCell[matrixRating(p, u)], matrixCount(p, u) ? 'text-slate-900' : 'text-slate-400/60']"
                    :title="`V${p} × U${u}: ${matrixRating(p, u)}`"
                  >
                    {{ matrixCount(p, u) || '·' }}
                  </div>
                </template>
                <div></div>
                <div v-for="u in [1, 2, 3, 4, 5]" :key="'u' + u" class="pt-0.5 font-semibold text-slate-500">U{{ u }}</div>
              </div>
            </div>
          </div>

          <div :class="card">
            <div :class="cardHead"><h2 :class="cardTitle">Po standardu</h2></div>
            <ul class="space-y-2.5 px-4 py-3">
              <li v-for="s in d.by_standard" :key="s.standard">
                <div class="flex items-center justify-between text-sm">
                  <span class="text-slate-700">{{ s.standard }}</span>
                  <span class="tabular-nums font-semibold text-slate-900">{{ s.total }}</span>
                </div>
                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100">
                  <div class="h-full rounded-full bg-slate-700" :style="{ width: (s.total / maxStandard) * 100 + '%' }"></div>
                </div>
              </li>
            </ul>
          </div>
        </section>

        <!-- Top lista i odjeli -->
        <section class="grid gap-4 xl:grid-cols-5">
          <div :class="card" class="xl:col-span-3">
            <div :class="cardHead"><h2 :class="cardTitle">Najkritičniji rizici</h2><span class="text-xs text-slate-500">top 10, bez niskih</span></div>
            <p v-if="!d.top.length" class="px-4 py-6 text-center text-sm text-slate-500">Nema rizika iznad niskog nivoa.</p>
            <div v-else class="overflow-x-auto">
              <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500">
                  <tr>
                    <th class="px-3 py-2 font-semibold">#</th>
                    <th class="px-3 py-2 font-semibold">Ocjena</th>
                    <th class="px-3 py-2 font-semibold">Odjel / proces</th>
                    <th class="px-3 py-2 font-semibold">Rizik</th>
                    <th class="px-3 py-2 text-center font-semibold">V×U</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr v-for="(r, i) in d.top" :key="r.id" class="align-top hover:bg-slate-50">
                    <td class="px-3 py-2 text-xs text-slate-400">{{ i + 1 }}</td>
                    <td class="px-3 py-2">
                      <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-bold ring-1" :class="ratingBadge[r.rating]">{{ r.rating }}</span>
                    </td>
                    <td class="px-3 py-2">
                      <Link :href="route('rizici.odjel', [d.assessment.id, r.department_id])" class="font-medium text-slate-900 hover:text-rose-700">{{ r.department }}</Link>
                      <p class="text-xs text-slate-500">{{ r.process }} · {{ r.standard }}</p>
                    </td>
                    <td class="max-w-xs px-3 py-2 text-slate-700">
                      <p class="line-clamp-2" :title="r.description">{{ r.description }}</p>
                      <p v-if="r.responsible_function" class="text-xs text-slate-400">Odgovoran: {{ r.responsible_function }}</p>
                    </td>
                    <td class="px-3 py-2 text-center tabular-nums">
                      <span class="font-semibold text-slate-900">{{ r.score }}</span>
                      <p class="text-[11px] text-slate-400">{{ r.probability }}×{{ r.impact }}</p>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div :class="card" class="xl:col-span-2">
            <div :class="cardHead"><h2 :class="cardTitle">Po odjelima (službama)</h2><span class="text-xs text-slate-500">sortirano po kritičnim</span></div>
            <ul class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto">
              <li v-for="dep in d.by_department" :key="dep.id">
                <Link :href="route('rizici.odjel', [d.assessment.id, dep.id])" class="block px-4 py-2 hover:bg-slate-50">
                  <div class="flex items-center justify-between gap-3 text-sm">
                    <span class="truncate font-medium text-slate-800">{{ dep.name }}</span>
                    <span class="shrink-0 tabular-nums text-slate-600">
                      <span v-if="dep.critical" class="mr-1.5 text-xs font-semibold text-orange-600">{{ dep.critical }} krit.</span>
                      {{ dep.total }}
                    </span>
                  </div>
                  <div v-if="dep.total" class="mt-1 flex h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div v-for="r in RATINGS" :key="r" :class="ratingBar[r]" :style="{ width: pct(dep.ratings[r], dep.total) + '%' }"></div>
                  </div>
                  <p v-else class="text-xs text-slate-400">nema rizika</p>
                </Link>
              </li>
            </ul>
          </div>
        </section>

        <!-- Godine -->
        <section :class="card">
          <div :class="cardHead"><h2 :class="cardTitle">Godine procjene</h2></div>
          <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500">
                <tr>
                  <th class="px-4 py-2 font-semibold">Godina</th>
                  <th class="px-4 py-2 font-semibold">Status</th>
                  <th class="px-4 py-2 text-right font-semibold">Rizika</th>
                  <th class="px-4 py-2 font-semibold">Odobrio</th>
                  <th class="px-4 py-2"></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="a in assessments" :key="a.id" class="hover:bg-slate-50" :class="a.id === d.assessment.id ? 'bg-rose-50/40' : ''">
                  <td class="px-4 py-2 font-semibold text-slate-900">{{ a.year }}</td>
                  <td class="px-4 py-2">
                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide ring-1" :class="statusClass(a.status)">{{ a.status_label }}</span>
                  </td>
                  <td class="px-4 py-2 text-right tabular-nums">{{ a.risk_count }}</td>
                  <td class="px-4 py-2 text-slate-600">
                    <template v-if="a.approved_by">{{ a.approved_by }} <span class="text-xs text-slate-400">{{ a.approved_at }}</span></template>
                    <span v-else class="text-slate-400">—</span>
                  </td>
                  <td class="px-4 py-2 text-right">
                    <Link :href="route('rizici.show', a.id)" class="text-xs font-semibold text-rose-700 hover:underline">Otvori</Link>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>
    </div>
  </AppLayout>
</template>
