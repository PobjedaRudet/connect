<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import BackHomeNav from '@/Components/TrecaLica/BackHomeNav.vue'
import Pagination from '@/Components/TrecaLica/Pagination.vue'
import { emergencyStatusBadge, emergencyStatusLabels, formatDateTime } from '@/Components/TrecaLica/format.js'

const props = defineProps({
  pending: { type: Array, default: () => [] },
  history: { type: Object, default: () => ({ data: [], links: [] }) },
  highlight: { type: Number, default: null },
  link_valid_hours: { type: Number, default: 12 },
})

const page = usePage()
const flash = computed(() => page.props?.flash ?? {})
const errorList = computed(() => Object.values(page.props?.errors ?? {}).filter(Boolean))

// Napomena po zahtjevu (zasebno polje za svaki red).
const notes = ref({})
const form = useForm({ decision: null, decision_note: '' })
const busyId = ref(null)

function decide(req, decision) {
  if (decision === 'reject' && !(notes.value[req.id] ?? '').trim()) {
    if (!window.confirm(`Odbiti hitni ulaz za ${req.full_name} bez napomene?`)) return
  }
  busyId.value = req.id
  form.decision = decision
  form.decision_note = notes.value[req.id] ?? ''
  form.post(route('treca-lica.hitni.odluka', req.id), {
    preserveScroll: true,
    onSuccess: () => { delete notes.value[req.id] },
    onFinish: () => { busyId.value = null },
  })
}

function visitText(r) {
  if (r.status === 'rejected') return 'Ulaz nije dozvoljen'
  if (r.visit) {
    return `Ušao ${formatDateTime(r.visit.entered_at)}` + (r.visit.exited_at ? `, izašao ${formatDateTime(r.visit.exited_at)}` : ' · još u krugu')
  }
  if (r.expired) return 'Nije ušao (odobrenje isteklo)'
  return 'Čeka ulaz na kapiji (danas)'
}

// Osvježavanje liste na čekanju svakih 30 s.
let timer = null
onMounted(() => {
  timer = setInterval(() => {
    if (busyId.value === null && !Object.values(notes.value).some((n) => (n ?? '').trim())) {
      router.reload({ only: ['pending', 'history'] })
    }
  }, 30000)
})
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <AppLayout title="Hitni ulazi — treća lica">
    <Head title="Hitni ulazi — treća lica" />
    <PpzNav />

    <div class="mx-auto max-w-6xl px-4 pb-12 pt-4 sm:px-6 lg:px-8">
      <BackHomeNav :fallback="route('ppz.dashboard')" />
      <TrecaLicaNav />

      <div class="mb-4">
        <p class="text-xs uppercase tracking-[0.2em] text-cyan-700">Treća lica</p>
        <h1 class="text-2xl font-bold text-slate-900">Hitni ulazi</h1>
        <p class="text-sm text-slate-500">
          Nenajavljeno lice može ući samo uz odobrenje službe ZNR i PPZ. Odobrenje važi samo na dan odobrenja i za jedan ulaz.
          Linkovi u mailu važe {{ link_valid_hours }} sati.
        </p>
      </div>

      <div v-if="flash.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
        {{ flash.success }}
      </div>
      <div v-if="errorList.length" class="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">
        <p v-for="(e, i) in errorList" :key="i">{{ e }}</p>
      </div>

      <!-- Na čekanju -->
      <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-lg font-semibold text-slate-900">Na čekanju <span class="text-slate-400">({{ pending.length }})</span></h2>
        </div>
        <div v-if="pending.length === 0" class="px-5 py-8 text-center text-sm text-slate-500">Nema zahtjeva koji čekaju odluku.</div>
        <div v-else class="divide-y divide-slate-100">
          <div
            v-for="r in pending"
            :key="r.id"
            class="grid gap-4 px-5 py-4 lg:grid-cols-[1fr_22rem]"
            :class="r.id === highlight ? 'bg-amber-50' : ''"
          >
            <div class="min-w-0">
              <p class="text-lg font-bold text-slate-900">
                {{ r.full_name }}
                <span class="ml-2 font-mono text-sm font-semibold text-slate-600">{{ r.id_card_number }}</span>
              </p>
              <p class="text-sm text-slate-700">
                {{ r.company_name }}<span v-if="r.vehicle_registration"> · vozilo <span class="font-mono">{{ r.vehicle_registration }}</span></span>
              </p>
              <p class="mt-2 whitespace-pre-line rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-800">{{ r.reason }}</p>
              <p class="mt-1 text-xs text-slate-500">Zahtjev: {{ formatDateTime(r.created_at) }}<span v-if="r.requested_by">, {{ r.requested_by }}</span></p>
            </div>
            <div class="flex flex-col gap-2">
              <textarea
                v-model="notes[r.id]"
                rows="2"
                maxlength="1000"
                placeholder="Napomena (opcionalno), npr. uslovi, pratilac…"
                class="w-full rounded-lg border-slate-300 text-sm focus:border-cyan-500 focus:ring-cyan-500"
              ></textarea>
              <div class="flex gap-2">
                <button
                  type="button"
                  class="flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-emerald-700 disabled:opacity-50"
                  :disabled="busyId === r.id"
                  @click="decide(r, 'approve')"
                >
                  Odobri
                </button>
                <button
                  type="button"
                  class="flex-1 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-red-700 disabled:opacity-50"
                  :disabled="busyId === r.id"
                  @click="decide(r, 'reject')"
                >
                  Odbij
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Istorija -->
      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-lg font-semibold text-slate-900">Istorija</h2>
        </div>
        <div v-if="history.data.length === 0" class="px-5 py-8 text-center text-sm text-slate-500">Još nema riješenih zahtjeva.</div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-4 py-3">Lice</th>
                <th class="px-4 py-3">Firma</th>
                <th class="px-4 py-3">Razlog</th>
                <th class="px-4 py-3">Odluka</th>
                <th class="px-4 py-3">Ulaz</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="r in history.data" :key="r.id" :class="r.id === highlight ? 'bg-amber-50' : ''">
                <td class="px-4 py-3 align-top">
                  <p class="font-semibold text-slate-900">{{ r.full_name }}</p>
                  <p class="font-mono text-xs text-slate-500">{{ r.id_card_number }}</p>
                  <span class="mt-1 inline-block rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-700">hitni</span>
                </td>
                <td class="px-4 py-3 align-top text-slate-700">
                  {{ r.company_name }}
                  <p v-if="r.vehicle_registration" class="font-mono text-xs text-slate-500">{{ r.vehicle_registration }}</p>
                </td>
                <td class="max-w-xs px-4 py-3 align-top text-slate-700">
                  <p class="line-clamp-3 whitespace-pre-line">{{ r.reason }}</p>
                  <p class="text-xs text-slate-500">{{ formatDateTime(r.created_at) }}<span v-if="r.requested_by">, {{ r.requested_by }}</span></p>
                </td>
                <td class="px-4 py-3 align-top">
                  <span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1" :class="emergencyStatusBadge(r.status)">{{ emergencyStatusLabels[r.status] }}</span>
                  <p class="mt-1 text-xs text-slate-600">{{ r.decided_by || '—' }}, {{ formatDateTime(r.decided_at) }}</p>
                  <p v-if="r.decision_note" class="text-xs italic text-slate-500">„{{ r.decision_note }}”</p>
                </td>
                <td class="px-4 py-3 align-top text-xs text-slate-600">{{ visitText(r) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination :links="history.links ?? []" />
      </section>
    </div>
  </AppLayout>
</template>
