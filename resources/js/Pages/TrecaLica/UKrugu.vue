<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import { PPZ_FUNKCIJE, formatDateTime, userCan } from '@/Components/TrecaLica/format.js'

const props = defineProps({
  visits: { type: Array, default: () => [] },
  can_exit: { type: Boolean, default: false },
  generated_at: { type: String, default: null },
})

const page = usePage()
const isPpz = computed(() => userCan(page.props?.auth?.user, PPZ_FUNKCIJE))
const flash = computed(() => page.props?.flash ?? {})
const errorList = computed(() => Object.values(page.props?.errors ?? {}).filter(Boolean))

const filter = ref('')
const busy = ref(null)

const filtered = computed(() => {
  const term = filter.value.trim().toLowerCase()
  if (!term) return props.visits
  return props.visits.filter((v) => [v.full_name, v.company, v.vehicle, v.id_card_number]
    .filter(Boolean)
    .some((x) => String(x).toLowerCase().includes(term)))
})

const companies = computed(() => new Set(props.visits.map((v) => v.company).filter(Boolean)).size)
const vehicles = computed(() => props.visits.filter((v) => v.vehicle).length)
const emergencyCount = computed(() => props.visits.filter((v) => v.type === 'emergency').length)

function exit(visit) {
  busy.value = visit.id
  router.post(route('treca-lica.posjete.izlaz', visit.id), {}, {
    preserveScroll: true,
    onFinish: () => { busy.value = null },
  })
}

function print() {
  window.print()
}

// Osvježavanje liste svakih 30 s (kad se ne upisuje izlaz).
let timer = null
onMounted(() => {
  timer = setInterval(() => {
    if (busy.value === null) router.reload({ only: ['visits', 'generated_at'] })
  }, 30000)
})
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <AppLayout title="Trenutno u krugu — treća lica">
    <Head title="Trenutno u krugu — treća lica" />
    <div class="print:hidden">
      <PpzNav v-if="isPpz" />
    </div>

    <div class="mx-auto max-w-6xl px-4 pb-12 pt-4 sm:px-6 lg:px-8 print:max-w-none print:p-0">
      <TrecaLicaNav />

      <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
          <p class="text-xs uppercase tracking-[0.2em] text-cyan-700 print:hidden">Treća lica</p>
          <h1 class="text-2xl font-bold text-slate-900">Treća lica trenutno u krugu</h1>
          <p class="text-sm text-slate-500">
            Stanje: {{ formatDateTime(generated_at) }} · {{ visits.length }} lica · {{ companies }} firmi · {{ vehicles }} vozila
            <span v-if="emergencyCount" class="font-semibold text-red-700"> · od toga {{ emergencyCount }} hitni ulaz</span>
          </p>
        </div>
        <div class="flex gap-2 print:hidden">
          <Link
            v-if="can_exit"
            :href="route('treca-lica.kapija')"
            class="rounded-xl bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-cyan-50"
          >
            ← Kapija
          </Link>
          <button type="button" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700" @click="print">
            Štampaj listu za evakuaciju
          </button>
        </div>
      </div>

      <div v-if="flash.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 print:hidden">
        {{ flash.success }}
      </div>
      <div v-if="errorList.length" class="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 print:hidden">
        <p v-for="(e, i) in errorList" :key="i">{{ e }}</p>
      </div>

      <input
        v-if="visits.length > 5"
        v-model="filter"
        type="search"
        placeholder="Filtriraj po imenu, firmi ili tablici"
        class="mb-4 w-full rounded-xl border-slate-300 text-sm focus:border-cyan-500 focus:ring-cyan-500 print:hidden"
      >

      <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm print:rounded-none print:border-0 print:shadow-none">
        <div v-if="visits.length === 0" class="px-6 py-10 text-center text-slate-500">Trenutno nema trećih lica u krugu.</div>
        <table v-else class="min-w-full divide-y divide-slate-200 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 print:bg-white print:text-black">
            <tr>
              <th class="px-4 py-3">#</th>
              <th class="px-4 py-3">Lice</th>
              <th class="px-4 py-3">Broj LK</th>
              <th class="px-4 py-3">Firma</th>
              <th class="px-4 py-3">Vozilo</th>
              <th class="px-4 py-3">Ulaz</th>
              <th class="hidden px-4 py-3 print:table-cell">Prisutan ✓</th>
              <th v-if="can_exit" class="px-4 py-3 print:hidden"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(v, i) in (filter ? filtered : visits)" :key="v.id" class="print:break-inside-avoid">
              <td class="px-4 py-3 text-slate-400">{{ i + 1 }}.</td>
              <td class="px-4 py-3 font-semibold text-slate-900">
                {{ v.full_name }}
                <span v-if="v.type === 'emergency'" class="ml-1 rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-700 print:border print:border-black print:bg-white print:text-black">HITNI ULAZ</span>
                <span v-if="v.overstayed" class="ml-1 rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white print:hidden">odobrenje je važilo samo na dan ulaza</span>
                <p v-if="v.type === 'emergency' && v.emergency_reason" class="mt-0.5 text-xs font-normal text-slate-500 print:hidden">Razlog: {{ v.emergency_reason }}</p>
              </td>
              <td class="px-4 py-3 font-mono">{{ v.id_card_number }}</td>
              <td class="px-4 py-3 text-slate-700">{{ v.company || '—' }}</td>
              <td class="px-4 py-3 font-mono text-slate-700">{{ v.vehicle || '—' }}</td>
              <td class="px-4 py-3 text-slate-700">{{ formatDateTime(v.entered_at) }}</td>
              <td class="hidden px-4 py-3 print:table-cell">☐</td>
              <td v-if="can_exit" class="px-4 py-3 text-right print:hidden">
                <button
                  type="button"
                  class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-50"
                  :disabled="busy === v.id"
                  @click="exit(v)"
                >
                  Upiši izlaz
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </AppLayout>
</template>
