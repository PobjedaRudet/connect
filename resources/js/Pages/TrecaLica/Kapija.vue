<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import {
  PPZ_FUNKCIJE,
  emergencyStatusBadge,
  emergencyStatusLabels,
  formatDate,
  formatDateTime,
  gateStatusClass,
  gateStatusLabels,
  userCan,
} from '@/Components/TrecaLica/format.js'

const props = defineProps({
  filters: { type: Object, default: () => ({ q: '' }) },
  results: { type: Array, default: () => [] },
  training_groups: { type: [Object, Array], default: () => ({}) },
  pending_trainings: { type: Array, default: () => [] },
  highlight_training: { type: Number, default: null },
  training_validity_months: { type: Number, default: 12 },
  present_count: { type: Number, default: 0 },
  emergency_requests: { type: Array, default: () => [] },
  active_announcements: { type: Array, default: () => [] },
})

const page = usePage()
const isPpz = computed(() => userCan(page.props?.auth?.user, PPZ_FUNKCIJE))
const flash = computed(() => page.props?.flash ?? {})
const errorList = computed(() => Object.values(page.props?.errors ?? {}).filter(Boolean))

// ── Pretraga ───────────────────────────────────────────────────────────
const searchInput = ref(null)
const q = ref(props.filters?.q ?? '')
const searching = ref(false)
let timer = null

function focusSearch(select = true) {
  nextTick(() => {
    searchInput.value?.focus()
    if (select) searchInput.value?.select()
  })
}

function runSearch() {
  clearTimeout(timer)
  router.get(route('treca-lica.kapija'), q.value.trim() ? { q: q.value.trim() } : {}, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    only: ['results', 'training_groups', 'filters'],
    onStart: () => { searching.value = true },
    onFinish: () => { searching.value = false },
  })
}

watch(q, (value) => {
  clearTimeout(timer)
  const trimmed = value.trim()
  if (trimmed.length === 0 || trimmed.length >= 2) {
    timer = setTimeout(runSearch, 350)
  }
})

// ── Aktivne najave ────────────────────────────────────────────────────
const openAnnouncements = ref(new Set())

function toggleAnnouncement(id) {
  const next = new Set(openAnnouncements.value)
  next.has(id) ? next.delete(id) : next.add(id)
  openAnnouncements.value = next
}

function readyCount(a) {
  return a.persons.filter((p) => p.status === 'valid' || p.status === 'expiring').length
}

function pickPerson(person) {
  q.value = person.id_card_number
  clearTimeout(timer)
  runSearch()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function clearSearch() {
  q.value = ''
  runSearch()
  focusSearch(false)
}

onMounted(() => focusSearch())

const actionOptions = {
  preserveScroll: true,
  onFinish: () => focusSearch(),
}

// ── Ulaz / izlaz ───────────────────────────────────────────────────────
const vehicleChoice = ref({})
const busy = ref(null)

function enter(person) {
  busy.value = `in-${person.id}`
  router.post(route('treca-lica.posjete.ulaz', person.id), {
    vehicle_id: vehicleChoice.value[person.id] || null,
    q: q.value.trim() || null,
  }, { ...actionOptions, onFinish: () => { busy.value = null; focusSearch() } })
}

function exit(person) {
  if (!person.open_visit) return
  busy.value = `out-${person.id}`
  router.post(route('treca-lica.posjete.izlaz', person.open_visit.id), {}, {
    ...actionOptions,
    onFinish: () => { busy.value = null; focusSearch() },
  })
}

// ── Nova edukacija ─────────────────────────────────────────────────────
const trainingDialog = ref(null) // { announcement, selected: Set }
const trainingForm = useForm({ announcement_id: null, person_ids: [], q: null })

function openTraining(person) {
  const group = props.training_groups?.[person.announcement.id]
  trainingDialog.value = {
    group: group ?? {
      id: person.announcement.id,
      form_number: person.announcement.form_number,
      service: person.announcement.service,
      company: person.company,
      persons: [{ id: person.id, full_name: person.full_name, id_card_number: person.id_card_number, status: person.status }],
    },
  }
  trainingForm.clearErrors()
  trainingForm.announcement_id = person.announcement.id
  trainingForm.person_ids = [person.id]
}

function toggleAll() {
  const all = trainingDialog.value.group.persons.map((p) => p.id)
  trainingForm.person_ids = trainingForm.person_ids.length === all.length ? [] : all
}

function submitTraining() {
  trainingForm.q = q.value.trim() || null
  trainingForm.post(route('treca-lica.edukacije.store'), {
    preserveScroll: true,
    onSuccess: () => { trainingDialog.value = null },
  })
}

// ── Zaključi edukaciju ─────────────────────────────────────────────────
const closingId = ref(null)
const closeForm = useForm({ protocol_number: '', scan: null, q: null })
const protocolInput = ref(null)

function openClose(training) {
  closingId.value = training.id
  closeForm.reset()
  closeForm.clearErrors()
  nextTick(() => protocolInput.value?.[0]?.focus?.() ?? protocolInput.value?.focus?.())
}

function submitClose(training) {
  closeForm.q = q.value.trim() || null
  closeForm.post(route('treca-lica.edukacije.zakljuci', training.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { closingId.value = null; closeForm.reset() },
  })
}

function onScan(event) {
  closeForm.scan = event.target.files?.[0] ?? null
}

function statusHint(person) {
  if (person.status === 'not_announced') return 'Nema najave koja danas važi. Ulaz nije dozvoljen.'
  if (person.status === 'training_required') {
    return person.valid_until ? `Obuka je istekla ${formatDate(person.valid_until)}` : 'Lice nema zaključenu obuku.'
  }
  if (person.status === 'expiring') return `Obuka važi do ${formatDate(person.valid_until)} (još ${person.days_left} d.)`
  return `Obuka važi do ${formatDate(person.valid_until)}`
}

// ── Hitni ulaz (faza 3) ────────────────────────────────────────────────
const emergencyOpen = ref(false)
const emergencyForm = useForm({
  first_name: '',
  last_name: '',
  company_name: '',
  id_card_number: '',
  vehicle_registration: '',
  reason: '',
  q: null,
})
const firstNameInput = ref(null)

// Pretraga nije našla nijedno najavljeno lice → ponudi hitni ulaz.
const noAnnouncedResult = computed(() => Boolean(props.filters?.q)
  && !searching.value
  && !props.results.some((p) => p.status !== 'not_announced' || p.open_visit))

function openEmergency(person = null) {
  emergencyForm.reset()
  emergencyForm.clearErrors()

  if (person) {
    // Lice postoji u registru, ali nema najavu: prepiši podatke.
    const [last = '', ...rest] = String(person.full_name ?? '').split(' ')
    emergencyForm.last_name = last
    emergencyForm.first_name = rest.join(' ')
    emergencyForm.company_name = person.company ?? ''
    emergencyForm.id_card_number = person.id_card_number ?? ''
  } else {
    const term = q.value.trim()
    if (term) {
      if (/\d/.test(term) && !/\s/.test(term)) {
        emergencyForm.id_card_number = term
      } else {
        const parts = term.split(/\s+/)
        emergencyForm.first_name = parts.length > 1 ? parts.slice(1).join(' ') : ''
        emergencyForm.last_name = parts[0] ?? ''
      }
    }
  }

  emergencyOpen.value = true
  nextTick(() => firstNameInput.value?.focus())
}

function submitEmergency() {
  emergencyForm.q = q.value.trim() || null
  emergencyForm.post(route('treca-lica.hitni.store'), {
    preserveScroll: true,
    onSuccess: () => { emergencyOpen.value = false; emergencyForm.reset() },
  })
}

function enterEmergency(req) {
  busy.value = `em-${req.id}`
  router.post(route('treca-lica.hitni.ulaz', req.id), { q: q.value.trim() || null }, {
    preserveScroll: true,
    onFinish: () => { busy.value = null; focusSearch() },
  })
}

function exitEmergency(req) {
  if (!req.visit) return
  busy.value = `emout-${req.id}`
  router.post(route('treca-lica.posjete.izlaz', req.visit.id), {}, {
    preserveScroll: true,
    onFinish: () => { busy.value = null; focusSearch() },
  })
}

const hasPendingEmergency = computed(() => props.emergency_requests.some((r) => r.status === 'pending'))

// Polling: dok neki zahtjev čeka odobrenje svakih 10 s, inače svakih 60 s.
let pollTimer = null
let ticks = 0
onMounted(() => {
  pollTimer = setInterval(() => {
    ticks += 1
    if (emergencyOpen.value || trainingDialog.value || closingId.value || busy.value || searching.value) return
    if (!hasPendingEmergency.value && ticks % 6 !== 0) return
    router.reload({ only: ['emergency_requests', 'present_count'] })
  }, 10000)
})
onUnmounted(() => clearInterval(pollTimer))
</script>

<template>
  <AppLayout title="Kapija — treća lica">
    <Head title="Kapija — treća lica" />
    <PpzNav v-if="isPpz" />

    <div class="mx-auto max-w-6xl px-4 pb-12 pt-4 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
          <p class="text-xs uppercase tracking-[0.2em] text-cyan-700">Treća lica</p>
          <h1 class="text-2xl font-bold text-slate-900">Kapija</h1>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow hover:bg-red-700"
            @click="openEmergency()"
          >
            Hitni ulaz
          </button>
          <Link
            :href="route('treca-lica.u-krugu')"
            class="rounded-xl bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-cyan-50"
          >
            Trenutno u krugu: <span class="text-cyan-700">{{ present_count }}</span>
          </Link>
        </div>
      </div>

      <!-- Poruke -->
      <div v-if="flash.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
        {{ flash.success }}
      </div>
      <div v-if="flash.error" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
        {{ flash.error }}
      </div>
      <div v-if="errorList.length && !trainingDialog && !closingId && !emergencyOpen" class="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-base font-semibold text-red-800">
        <p v-for="(e, i) in errorList" :key="i">{{ e }}</p>
      </div>

      <!-- Hitni ulazi danas -->
      <section v-if="emergency_requests.length" class="mb-6 overflow-hidden rounded-2xl border border-red-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-red-100 bg-red-50 px-5 py-3">
          <h2 class="text-base font-semibold text-red-900">Hitni ulazi danas</h2>
          <span v-if="hasPendingEmergency" class="text-xs text-red-700">Osvježava se automatski dok zahtjev čeka odobrenje.</span>
        </div>
        <div class="divide-y divide-slate-100">
          <div v-for="r in emergency_requests" :key="r.id" class="flex flex-col gap-3 px-5 py-3 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0">
              <p class="font-semibold text-slate-900">
                {{ r.full_name }}
                <span class="ml-2 font-mono text-sm font-normal text-slate-500">{{ r.id_card_number }}</span>
                <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold ring-1" :class="emergencyStatusBadge(r.status)">{{ emergencyStatusLabels[r.status] }}</span>
              </p>
              <p class="text-sm text-slate-600">
                {{ r.company_name }}<span v-if="r.vehicle_registration"> · <span class="font-mono">{{ r.vehicle_registration }}</span></span>
                · zahtjev {{ formatDateTime(r.created_at) }}<span v-if="r.requested_by"> ({{ r.requested_by }})</span>
              </p>
              <p class="text-xs text-slate-500">Razlog: {{ r.reason }}</p>
              <p v-if="r.decided_at" class="text-xs" :class="r.status === 'rejected' ? 'text-red-700' : 'text-emerald-700'">
                {{ r.status === 'rejected' ? 'Odbio' : 'Odobrio' }}: {{ r.decided_by || '—' }}, {{ formatDateTime(r.decided_at) }}<span v-if="r.decision_note"> · „{{ r.decision_note }}”</span>
              </p>
            </div>
            <div class="flex shrink-0 flex-col gap-2 md:w-64">
              <button
                v-if="r.can_enter"
                type="button"
                class="rounded-xl bg-emerald-600 px-4 py-3 text-base font-bold text-white shadow hover:bg-emerald-700 disabled:opacity-50"
                :disabled="busy === `em-${r.id}`"
                @click="enterEmergency(r)"
              >
                Upiši hitni ulaz
              </button>
              <p v-else-if="r.status === 'pending'" class="rounded-xl bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 ring-1 ring-amber-200">
                Čeka odobrenje službe ZNR i PPZ. Ulaz nije dozvoljen.
              </p>
              <p v-else-if="r.status === 'rejected'" class="rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-800 ring-1 ring-red-200">
                Odbijeno. Ulaz nije dozvoljen.
              </p>
              <p v-else-if="r.expired" class="rounded-xl bg-slate-100 px-3 py-2 text-sm text-slate-600">
                Odobrenje je isteklo (važilo je samo na dan odobrenja).
              </p>
              <template v-else-if="r.visit">
                <p class="text-sm text-slate-600">Ušao {{ formatDateTime(r.visit.entered_at) }}<span v-if="r.visit.exited_at">, izašao {{ formatDateTime(r.visit.exited_at) }}</span></p>
                <button
                  v-if="!r.visit.exited_at"
                  type="button"
                  class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white shadow hover:bg-slate-700 disabled:opacity-50"
                  :disabled="busy === `emout-${r.id}`"
                  @click="exitEmergency(r)"
                >
                  Upiši izlaz
                </button>
              </template>
            </div>
          </div>
        </div>
      </section>

      <!-- Pretraga -->
      <form class="mb-6" @submit.prevent="runSearch">
        <label for="kapija-q" class="mb-1 block text-sm font-medium text-slate-600">Ime i prezime, broj lične karte ili registarska oznaka</label>
        <div class="flex gap-2">
          <input
            id="kapija-q"
            ref="searchInput"
            v-model="q"
            type="search"
            autocomplete="off"
            autofocus
            placeholder="npr. Hodžić, 1E2345678 ili A12-K-345"
            class="w-full rounded-2xl border-slate-300 px-5 py-4 text-xl shadow-sm focus:border-cyan-500 focus:ring-cyan-500"
          >
          <button type="submit" class="rounded-2xl bg-slate-900 px-6 text-base font-semibold text-white hover:bg-slate-700">Traži</button>
          <button v-if="q" type="button" class="rounded-2xl bg-white px-4 text-sm text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50" @click="clearSearch">Očisti</button>
        </div>
        <p class="mt-1 text-xs text-slate-500">
          Uzmite ličnu kartu na uvid i uporedite broj s brojem u sistemu. Obuka važi {{ training_validity_months }} mjeseci.
        </p>
      </form>

      <!-- Aktivne najave (kad nema pretrage) -->
      <section v-if="!filters.q" class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
          <div>
            <h2 class="text-lg font-semibold text-slate-900">Aktivne najave danas</h2>
            <p class="text-sm text-slate-500">Klik na najavu prikazuje lica; klik na lice otvara ga za edukaciju ili upis ulaza.</p>
          </div>
          <span class="rounded-full bg-cyan-50 px-3 py-1 text-sm font-semibold text-cyan-800 ring-1 ring-cyan-200">{{ active_announcements.length }}</span>
        </div>
        <div v-if="active_announcements.length === 0" class="px-5 py-6 text-center text-sm text-slate-500">Danas nema najava koje važe.</div>
        <div v-else class="divide-y divide-slate-100">
          <div v-for="a in active_announcements" :key="a.id">
            <button type="button" class="flex w-full flex-col gap-1 px-5 py-3 text-left hover:bg-cyan-50/50 md:flex-row md:items-center md:justify-between" @click="toggleAnnouncement(a.id)">
              <div class="min-w-0">
                <p class="font-semibold text-slate-900">
                  {{ a.company }}
                  <span class="font-normal text-slate-500">· {{ a.service }}</span>
                </p>
                <p class="text-xs text-slate-500">
                  <span v-if="a.form_number">Najava {{ a.form_number }} · </span>važi {{ formatDate(a.valid_from) }} – {{ formatDate(a.valid_to) }}
                  <span v-if="a.vehicles.length"> · vozila: {{ a.vehicles.join(', ') }}</span>
                </p>
              </div>
              <div class="flex shrink-0 items-center gap-2 text-xs">
                <span class="rounded-full bg-slate-100 px-2.5 py-1 font-semibold text-slate-700">{{ a.persons.length }} lica</span>
                <span class="rounded-full bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ readyCount(a) }} s važećom obukom</span>
                <span class="text-slate-400">{{ openAnnouncements.has(a.id) ? '▲' : '▼' }}</span>
              </div>
            </button>
            <ul v-if="openAnnouncements.has(a.id)" class="grid gap-2 bg-slate-50 px-5 py-3 sm:grid-cols-2">
              <li v-for="p in a.persons" :key="p.id">
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-left ring-1 ring-slate-200 hover:ring-cyan-300" @click="pickPerson(p)">
                  <span class="min-w-0">
                    <span class="block truncate font-medium text-slate-900">{{ p.full_name }}</span>
                    <span class="block font-mono text-xs text-slate-500">{{ p.id_card_number }}</span>
                  </span>
                  <span class="flex shrink-0 items-center gap-1">
                    <span v-if="p.in_premises" class="rounded-full bg-cyan-50 px-2 py-0.5 text-[11px] font-semibold text-cyan-800 ring-1 ring-cyan-200">u krugu</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="gateStatusClass(p.status)">{{ gateStatusLabels[p.status] ?? p.status }}</span>
                  </span>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </section>

      <!-- Rezultati -->
      <div v-if="filters.q && results.length === 0 && !searching" class="mb-6 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center text-slate-500">
        <p>Nema lica za „{{ filters.q }}”. Lice koje nije u registru nije najavljeno.</p>
        <p class="mt-1 text-sm">Ulaz je moguć samo kao hitni ulaz uz odobrenje službe ZNR i PPZ.</p>
        <button
          type="button"
          class="mt-4 rounded-xl bg-red-600 px-5 py-3 text-base font-bold text-white shadow hover:bg-red-700"
          @click="openEmergency()"
        >
          Zatraži hitni ulaz
        </button>
      </div>
      <div
        v-else-if="noAnnouncedResult && results.length"
        class="mb-4 flex flex-col gap-2 rounded-2xl border border-red-200 bg-red-50 px-5 py-3 text-sm text-red-900 sm:flex-row sm:items-center sm:justify-between"
      >
        <span>Nijedno pronađeno lice nema najavu koja danas važi. Ulaz je moguć samo kao hitni ulaz uz odobrenje službe ZNR i PPZ.</span>
        <button type="button" class="shrink-0 rounded-xl bg-red-600 px-4 py-2 font-semibold text-white hover:bg-red-700" @click="openEmergency()">
          Zatraži hitni ulaz
        </button>
      </div>

      <div class="space-y-4">
        <article
          v-for="person in results"
          :key="person.id"
          class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm sm:flex"
        >
          <!-- Veliki status -->
          <div class="flex shrink-0 flex-col justify-center px-5 py-4 sm:w-56" :class="gateStatusClass(person.status)">
            <p class="text-2xl font-extrabold leading-tight">{{ gateStatusLabels[person.status] }}</p>
            <p class="mt-1 text-sm opacity-90">{{ statusHint(person) }}</p>
            <p v-if="person.open_visit" class="mt-2 inline-flex w-fit rounded-full bg-white/90 px-2.5 py-0.5 text-xs font-bold text-slate-900">
              U krugu od {{ formatDateTime(person.open_visit.entered_at) }}
            </p>
          </div>

          <div class="flex-1 p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:justify-between">
              <div class="min-w-0">
                <h2 class="text-xl font-bold text-slate-900">{{ person.full_name }}</h2>
                <p class="text-sm text-slate-600">{{ person.company || '—' }}<span v-if="person.job_description"> · {{ person.job_description }}</span></p>

                <p class="mt-3 text-xs uppercase tracking-wide text-slate-500">Broj lične karte</p>
                <p class="font-mono text-3xl font-bold tracking-widest text-slate-900">{{ person.id_card_number }}</p>

                <p v-if="person.announcement" class="mt-3 text-sm text-slate-600">
                  Najava {{ person.announcement.form_number || 'bez broja' }} · {{ person.announcement.service }} ·
                  važi {{ formatDate(person.announcement.valid_from) }} – {{ formatDate(person.announcement.valid_to) }}
                </p>

                <div v-if="person.vehicles.length" class="mt-2 flex flex-wrap gap-2">
                  <span v-for="v in person.vehicles" :key="v.id" class="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-sm font-semibold text-slate-800">
                    {{ v.registration }}<span v-if="v.description" class="font-sans font-normal text-slate-500"> · {{ v.description }}</span>
                  </span>
                </div>
              </div>

              <!-- Akcije -->
              <div class="flex w-full shrink-0 flex-col gap-2 lg:w-72">
                <template v-if="person.can_enter">
                  <div v-if="person.vehicles.length" class="rounded-xl bg-slate-50 p-2 text-sm">
                    <p class="mb-1 text-xs font-medium text-slate-500">Vozilo (opcionalno)</p>
                    <label class="flex items-center gap-2 py-0.5">
                      <input v-model="vehicleChoice[person.id]" type="radio" :value="null" class="text-cyan-600">
                      Bez vozila
                    </label>
                    <label v-for="v in person.vehicles" :key="v.id" class="flex items-center gap-2 py-0.5">
                      <input v-model="vehicleChoice[person.id]" type="radio" :value="v.id" class="text-cyan-600">
                      <span class="font-mono">{{ v.registration }}</span>
                    </label>
                  </div>
                  <button
                    type="button"
                    class="rounded-xl bg-emerald-600 px-4 py-3 text-lg font-bold text-white shadow hover:bg-emerald-700 disabled:opacity-50"
                    :disabled="busy === `in-${person.id}`"
                    @click="enter(person)"
                  >
                    Upiši ulaz
                  </button>
                </template>

                <button
                  v-if="person.open_visit"
                  type="button"
                  class="rounded-xl bg-slate-900 px-4 py-3 text-lg font-bold text-white shadow hover:bg-slate-700 disabled:opacity-50"
                  :disabled="busy === `out-${person.id}`"
                  @click="exit(person)"
                >
                  Upiši izlaz
                </button>

                <button
                  v-if="person.needs_training"
                  type="button"
                  class="rounded-xl px-4 py-3 text-base font-bold shadow"
                  :class="person.status === 'training_required' ? 'bg-red-600 text-white hover:bg-red-700' : 'bg-amber-400 text-amber-950 hover:bg-amber-500'"
                  @click="openTraining(person)"
                >
                  Nova edukacija
                </button>

                <p v-if="person.pending_training_id" class="rounded-xl bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900 ring-1 ring-amber-200">
                  Edukacija čeka broj protokola (vidi listu ispod).
                </p>

                <template v-if="person.status === 'not_announced' && !person.open_visit">
                  <p class="rounded-xl bg-slate-100 px-3 py-2 text-sm text-slate-600">
                    Ulaz nije dozvoljen bez važeće najave.
                  </p>
                  <button
                    type="button"
                    class="rounded-xl bg-red-600 px-4 py-2 text-sm font-bold text-white shadow hover:bg-red-700"
                    @click="openEmergency(person)"
                  >
                    Zatraži hitni ulaz
                  </button>
                </template>
              </div>
            </div>
          </div>
        </article>
      </div>

      <!-- Edukacije koje čekaju broj protokola -->
      <section class="mt-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
          <h2 class="text-lg font-semibold text-slate-900">Edukacije koje čekaju zaključenje</h2>
          <p class="text-sm text-slate-500">Odštampajte Spisak, dajte ga na potpis, protokolišite i upišite broj protokola. Tek tada se može upisati ulaz.</p>
        </div>
        <div v-if="pending_trainings.length === 0" class="px-5 py-6 text-center text-sm text-slate-500">Nema otvorenih edukacija.</div>
        <div v-else class="divide-y divide-slate-100">
          <div
            v-for="t in pending_trainings"
            :key="t.id"
            class="px-5 py-4"
            :class="t.id === highlight_training ? 'bg-amber-50' : ''"
          >
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <div class="min-w-0">
                <p class="font-semibold text-slate-900">{{ t.company }} <span class="font-normal text-slate-500">· {{ formatDate(t.training_date) }}</span></p>
                <p v-if="t.announcement" class="text-xs text-slate-500">Najava: {{ t.announcement }}</p>
                <p class="mt-1 text-sm text-slate-700">{{ t.persons.join(', ') }}</p>
              </div>
              <div class="flex shrink-0 flex-wrap gap-2">
                <a
                  :href="route('treca-lica.edukacije.spisak', t.id)"
                  class="rounded-xl px-4 py-2 text-sm font-semibold shadow-sm"
                  :class="t.id === highlight_training ? 'bg-cyan-600 text-white hover:bg-cyan-700' : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50'"
                >
                  Štampaj Spisak (Word)
                </a>
                <button
                  v-if="closingId !== t.id"
                  type="button"
                  class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700"
                  @click="openClose(t)"
                >
                  Zaključi edukaciju
                </button>
              </div>
            </div>

            <form v-if="closingId === t.id" class="mt-3 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-[1fr_1fr_auto]" @submit.prevent="submitClose(t)">
              <div>
                <label class="block text-xs font-medium text-slate-600">Broj protokola *</label>
                <input
                  ref="protocolInput"
                  v-model="closeForm.protocol_number"
                  type="text"
                  required
                  maxlength="50"
                  class="mt-1 w-full rounded-lg border-slate-300 text-base focus:border-cyan-500 focus:ring-cyan-500"
                >
                <p v-if="closeForm.errors.protocol_number" class="mt-1 text-sm text-red-600">{{ closeForm.errors.protocol_number }}</p>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-600">Sken potpisanog spiska (opcionalno)</label>
                <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm" @change="onScan">
                <p v-if="closeForm.errors.scan" class="mt-1 text-sm text-red-600">{{ closeForm.errors.scan }}</p>
              </div>
              <div class="flex items-end gap-2">
                <button type="submit" :disabled="closeForm.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">Zaključi</button>
                <button type="button" class="rounded-lg bg-white px-3 py-2 text-sm text-slate-600 ring-1 ring-slate-200" @click="closingId = null">Odustani</button>
              </div>
              <p class="text-xs text-slate-500 md:col-span-3">Obuka će važiti {{ training_validity_months }} mjeseci od datuma edukacije ({{ formatDate(t.training_date) }}).</p>
            </form>
          </div>
        </div>
      </section>
    </div>

    <!-- Dijalog: Nova edukacija -->
    <div v-if="trainingDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" @click.self="trainingDialog = null">
      <form class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl" @submit.prevent="submitTraining">
        <h2 class="text-lg font-bold text-slate-900">Nova edukacija</h2>
        <p class="text-sm text-slate-500">
          {{ trainingDialog.group.company }} · najava {{ trainingDialog.group.form_number || 'bez broja' }} · {{ trainingDialog.group.service }}
        </p>
        <p class="mt-2 text-sm text-slate-600">Označite lica koja su prisutna i prolaze edukaciju sada.</p>

        <div class="mt-3 max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-xl ring-1 ring-slate-200">
          <label v-for="p in trainingDialog.group.persons" :key="p.id" class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-slate-50">
            <input v-model="trainingForm.person_ids" type="checkbox" :value="p.id" class="rounded text-cyan-600">
            <span class="flex-1">
              <span class="font-medium text-slate-900">{{ p.full_name }}</span>
              <span class="ml-2 font-mono text-xs text-slate-500">{{ p.id_card_number }}</span>
            </span>
            <span class="text-xs" :class="p.status === 'expiring' ? 'text-amber-700' : 'text-red-700'">{{ gateStatusLabels[p.status] }}</span>
          </label>
        </div>
        <button v-if="trainingDialog.group.persons.length > 1" type="button" class="mt-2 text-sm text-cyan-700 hover:underline" @click="toggleAll">
          {{ trainingForm.person_ids.length === trainingDialog.group.persons.length ? 'Poništi izbor' : 'Označi sve' }}
        </button>

        <p v-if="trainingForm.errors.person_ids" class="mt-2 text-sm text-red-600">{{ trainingForm.errors.person_ids }}</p>
        <p v-if="trainingForm.errors.announcement_id" class="mt-2 text-sm text-red-600">{{ trainingForm.errors.announcement_id }}</p>

        <div class="mt-5 flex justify-end gap-2">
          <button type="button" class="rounded-lg bg-white px-4 py-2 text-sm text-slate-600 ring-1 ring-slate-200" @click="trainingDialog = null">Odustani</button>
          <button type="submit" :disabled="trainingForm.processing || trainingForm.person_ids.length === 0" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-700 disabled:opacity-50">
            Kreiraj edukaciju ({{ trainingForm.person_ids.length }})
          </button>
        </div>
      </form>
    </div>

    <!-- Dijalog: Hitni ulaz -->
    <div v-if="emergencyOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" @click.self="emergencyOpen = false">
      <form class="max-h-full w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-xl" @submit.prevent="submitEmergency">
        <h2 class="text-lg font-bold text-red-700">Hitni ulaz — zahtjev za odobrenje</h2>
        <p class="mt-1 text-sm text-slate-600">
          Za nenajavljeno lice. Zahtjev ide mailom službi ZNR i PPZ. Ulaz se upisuje tek kad je odobren, važi samo danas
          i lice se ne upisuje u registar.
        </p>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <div>
            <label class="block text-xs font-medium text-slate-600">Ime *</label>
            <input ref="firstNameInput" v-model="emergencyForm.first_name" type="text" maxlength="100" required class="mt-1 w-full rounded-lg border-slate-300 focus:border-cyan-500 focus:ring-cyan-500">
            <p v-if="emergencyForm.errors.first_name" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.first_name }}</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600">Prezime *</label>
            <input v-model="emergencyForm.last_name" type="text" maxlength="100" required class="mt-1 w-full rounded-lg border-slate-300 focus:border-cyan-500 focus:ring-cyan-500">
            <p v-if="emergencyForm.errors.last_name" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.last_name }}</p>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600">Firma *</label>
            <input v-model="emergencyForm.company_name" type="text" maxlength="255" required class="mt-1 w-full rounded-lg border-slate-300 focus:border-cyan-500 focus:ring-cyan-500">
            <p v-if="emergencyForm.errors.company_name" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.company_name }}</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600">Broj lične karte *</label>
            <input v-model="emergencyForm.id_card_number" type="text" maxlength="30" required class="mt-1 w-full rounded-lg border-slate-300 font-mono uppercase focus:border-cyan-500 focus:ring-cyan-500">
            <p v-if="emergencyForm.errors.id_card_number" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.id_card_number }}</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600">Registarska oznaka vozila</label>
            <input v-model="emergencyForm.vehicle_registration" type="text" maxlength="30" placeholder="ako ulazi vozilom" class="mt-1 w-full rounded-lg border-slate-300 font-mono uppercase focus:border-cyan-500 focus:ring-cyan-500">
            <p v-if="emergencyForm.errors.vehicle_registration" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.vehicle_registration }}</p>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600">Razlog hitnog ulaza *</label>
            <textarea v-model="emergencyForm.reason" rows="3" maxlength="2000" required placeholder="npr. hitna intervencija na trafostanici, kvar…" class="mt-1 w-full rounded-lg border-slate-300 focus:border-cyan-500 focus:ring-cyan-500"></textarea>
            <p v-if="emergencyForm.errors.reason" class="mt-1 text-sm text-red-600">{{ emergencyForm.errors.reason }}</p>
          </div>
        </div>

        <div class="mt-5 flex justify-end gap-2">
          <button type="button" class="rounded-lg bg-white px-4 py-2 text-sm text-slate-600 ring-1 ring-slate-200" @click="emergencyOpen = false">Odustani</button>
          <button type="submit" :disabled="emergencyForm.processing" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50">
            Pošalji zahtjev ZNR i PPZ
          </button>
        </div>
      </form>
    </div>
  </AppLayout>
</template>
