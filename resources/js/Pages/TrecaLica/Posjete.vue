<script setup>
import { computed, reactive } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import BackHomeNav from '@/Components/TrecaLica/BackHomeNav.vue'
import Pagination from '@/Components/TrecaLica/Pagination.vue'
import { PPZ_FUNKCIJE, formatDateTime, userCan } from '@/Components/TrecaLica/format.js'

const props = defineProps({
  visits: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  companies: { type: Array, default: () => [] },
  export_limit: { type: Number, default: 20000 },
})

const page = usePage()
const isPpz = computed(() => userCan(page.props?.auth?.user, PPZ_FUNKCIJE))
const errorList = computed(() => Object.values(page.props?.errors ?? {}).filter(Boolean))

const form = reactive({
  od: props.filters.od ?? '',
  do: props.filters.do ?? '',
  firma: props.filters.firma ?? '',
  lice: props.filters.lice ?? '',
  tip: props.filters.tip ?? 'sve',
})

function params() {
  return {
    od: form.od || undefined,
    do: form.do || undefined,
    firma: form.firma || undefined,
    lice: form.lice.trim() || undefined,
    tip: form.tip && form.tip !== 'sve' ? form.tip : undefined,
  }
}

function apply() {
  router.get(route('treca-lica.posjete.index'), params(), { preserveState: true, preserveScroll: true, replace: true })
}

function reset() {
  form.od = ''
  form.do = ''
  form.firma = ''
  form.lice = ''
  form.tip = 'sve'
  router.get(route('treca-lica.posjete.index'), {}, { preserveScroll: true, replace: true })
}

const exportUrl = computed(() => route('treca-lica.posjete.export', params()))
</script>

<template>
  <AppLayout title="Treća lica — evidencija posjeta">
    <Head title="Treća lica — evidencija posjeta" />
    <PpzNav v-if="isPpz" />

    <div class="mx-auto max-w-7xl px-4 pb-12 sm:px-6 lg:px-8" :class="{ 'pt-6': !isPpz }">
      <BackHomeNav />
      <TrecaLicaNav />

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
          <div>
            <h1 class="text-lg font-semibold text-slate-900">Evidencija posjeta</h1>
            <p class="text-sm text-slate-500">Svi ulazi i izlazi trećih lica, redovni i hitni. Ukupno u periodu: <strong>{{ visits.total }}</strong>.</p>
          </div>
          <a
            :href="exportUrl"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow hover:bg-emerald-700"
          >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3" /></svg>
            Excel
          </a>
        </div>

        <form class="grid grid-cols-1 gap-3 border-b border-slate-100 bg-slate-50/60 px-5 py-4 sm:grid-cols-2 lg:grid-cols-6 sm:px-6" @submit.prevent="apply">
          <label class="text-xs font-medium text-slate-600">
            Od
            <input v-model="form.od" type="date" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" />
          </label>
          <label class="text-xs font-medium text-slate-600">
            Do
            <input v-model="form.do" type="date" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" />
          </label>
          <label class="text-xs font-medium text-slate-600">
            Firma
            <select v-model="form.firma" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
              <option value="">Sve firme</option>
              <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </label>
          <label class="text-xs font-medium text-slate-600">
            Lice
            <input v-model="form.lice" type="search" placeholder="Prezime, ime ili broj LK" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" />
          </label>
          <label class="text-xs font-medium text-slate-600">
            Tip
            <select v-model="form.tip" class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
              <option value="sve">Svi</option>
              <option value="redovan">Redovan</option>
              <option value="hitni">Hitni</option>
            </select>
          </label>
          <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Prikaži</button>
            <button type="button" class="rounded-xl px-3 py-2 text-sm text-slate-600 ring-1 ring-slate-200 hover:bg-white" @click="reset">Poništi</button>
          </div>
        </form>

        <div v-if="errorList.length" class="border-b border-red-100 bg-red-50 px-6 py-3 text-sm text-red-700">
          <div v-for="(e, i) in errorList" :key="i">{{ e }}</div>
        </div>

        <div v-if="visits.data.length === 0" class="px-6 py-10 text-center text-sm text-slate-500">
          Nema posjeta za zadane filtere.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-4 py-3">Lice</th>
                <th class="px-4 py-3">Firma</th>
                <th class="px-4 py-3">Vozilo</th>
                <th class="px-4 py-3">Ulaz</th>
                <th class="px-4 py-3">Izlaz</th>
                <th class="px-4 py-3">Trajanje</th>
                <th class="px-4 py-3">Čuvar</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="v in visits.data" :key="v.id" class="align-top hover:bg-cyan-50/40">
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <Link v-if="v.person_id && isPpz" :href="route('treca-lica.lica.show', v.person_id)" class="font-semibold text-slate-900 hover:text-cyan-700">{{ v.full_name }}</Link>
                    <span v-else class="font-semibold text-slate-900">{{ v.full_name || '—' }}</span>
                    <span v-if="v.type === 'emergency'" class="rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-semibold text-red-700 ring-1 ring-red-200">HITNI</span>
                  </div>
                  <div class="font-mono text-xs text-slate-500">{{ v.id_card_number }}</div>
                  <div v-if="v.type === 'emergency' && v.note" class="mt-1 text-xs text-slate-500">Razlog: {{ v.note }}</div>
                </td>
                <td class="px-4 py-3 text-slate-700">{{ v.company || '—' }}</td>
                <td class="px-4 py-3 text-slate-700">{{ v.vehicle || '—' }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ formatDateTime(v.entered_at) }}</td>
                <td class="whitespace-nowrap px-4 py-3 text-slate-700">
                  <span v-if="v.exited_at">{{ formatDateTime(v.exited_at) }}</span>
                  <span v-else class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">u krugu</span>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ v.exited_at ? v.duration_label : '—' }}</td>
                <td class="px-4 py-3 text-xs text-slate-600">
                  <div>ulaz: {{ v.entered_by || '—' }}</div>
                  <div v-if="v.exited_at">izlaz: {{ v.exited_by || '—' }}</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination :links="visits.links" />
        <p class="px-6 pb-4 text-xs text-slate-400">Excel sadrži sve posjete po zadanim filterima (najviše {{ export_limit.toLocaleString('bs') }} redova).</p>
      </section>
    </div>
  </AppLayout>
</template>
