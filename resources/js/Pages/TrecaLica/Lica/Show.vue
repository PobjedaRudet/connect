<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import { formatDate, formatDateTime, gateStatusBadge, gateStatusLabels, statusClass, statusLabels } from '@/Components/TrecaLica/format.js'

defineProps({
  person: { type: Object, required: true },
  announcements: { type: Array, default: () => [] },
  has_active_announcement: { type: Boolean, default: false },
  trainings: { type: Array, default: () => [] },
  visits: { type: Array, default: () => [] },
  gate_status: { type: Object, default: null },
})
</script>

<template>
  <AppLayout :title="`${person.last_name} ${person.first_name}`">
    <Head :title="`${person.last_name} ${person.first_name}`" />
    <PpzNav />

    <div class="mx-auto max-w-5xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <Link :href="route('treca-lica.lica.index')" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-800">← Lica</Link>

      <!-- Podaci o licu -->
      <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div>
            <p class="text-xs uppercase tracking-[0.2em] text-cyan-700">Kartica lica</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ person.last_name }} {{ person.first_name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ person.job_description || 'Opis radnog mjesta nije unesen' }}</p>
          </div>
          <div class="flex flex-wrap gap-2 sm:justify-end">
            <span
              class="inline-flex w-fit rounded-full px-3 py-1 text-xs font-semibold ring-1"
              :class="has_active_announcement ? statusClass('aktivna') : statusClass('istekla')"
            >{{ has_active_announcement ? 'Ima aktivnu najavu' : 'Nema aktivnu najavu' }}</span>
            <span
              v-if="gate_status"
              class="inline-flex w-fit rounded-full px-3 py-1 text-xs font-semibold ring-1"
              :class="gateStatusBadge(gate_status.status)"
            >{{ gateStatusLabels[gate_status.status] }}<template v-if="gate_status.valid_until"> · do {{ formatDate(gate_status.valid_until) }}</template></span>
            <span v-if="gate_status?.in_premises" class="inline-flex w-fit rounded-full bg-cyan-600 px-3 py-1 text-xs font-semibold text-white">U krugu</span>
          </div>
        </div>

        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-3">
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Firma</dt>
            <dd class="mt-0.5 font-medium text-slate-900">{{ person.company?.name ?? '—' }}</dd>
            <dd v-if="person.company?.contact_person || person.company?.phone" class="text-xs text-slate-500">
              {{ [person.company?.contact_person, person.company?.phone].filter(Boolean).join(' · ') }}
            </dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Broj lične karte</dt>
            <dd class="mt-0.5 font-mono font-medium text-slate-900">{{ person.id_card_number }}</dd>
          </div>
          <div>
            <dt class="text-xs uppercase tracking-wide text-slate-500">Mjesto izdavanja LK</dt>
            <dd class="mt-0.5 font-medium text-slate-900">{{ person.id_card_issued_at || '—' }}</dd>
          </div>
        </dl>
      </section>

      <!-- Najave -->
      <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
          <h2 class="text-lg font-semibold text-slate-900">Najave</h2>
          <p class="text-sm text-slate-500">Obrasci 8.4.01.5 u kojima se lice nalazi.</p>
        </div>
        <div v-if="announcements.length === 0" class="px-6 py-8 text-center text-sm text-slate-500">Lice nije ni u jednoj najavi.</div>
        <div v-else class="divide-y divide-slate-100">
          <Link
            v-for="a in announcements"
            :key="a.id"
            :href="route('treca-lica.najave.edit', a.id)"
            class="flex flex-col gap-2 px-5 py-3 text-sm transition hover:bg-cyan-50/50 sm:flex-row sm:items-center sm:justify-between sm:px-6"
          >
            <div>
              <p class="font-medium text-slate-900">{{ a.company }} — {{ a.service }}</p>
              <p class="text-xs text-slate-500">
                Broj {{ a.form_number || 'bez broja' }} od {{ formatDate(a.form_date) }} · važi {{ formatDate(a.valid_from) }} – {{ formatDate(a.valid_to) }}
              </p>
            </div>
            <span class="inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1" :class="statusClass(a.status)">
              {{ statusLabels[a.status] }}
            </span>
          </Link>
        </div>
      </section>

      <!-- Obuke -->
      <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
          <h2 class="text-lg font-semibold text-slate-900">Obuke</h2>
          <p class="text-sm text-slate-500">Edukacije o mjerama zaštite (Spisak radnika koji su prošli edukaciju).</p>
        </div>
        <div v-if="trainings.length === 0" class="px-6 py-8 text-center text-sm text-slate-500">Lice još nije prošlo edukaciju.</div>
        <table v-else class="min-w-full divide-y divide-slate-100 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-5 py-2 sm:px-6">Datum</th>
              <th class="px-3 py-2">Broj protokola</th>
              <th class="px-3 py-2">Važi do</th>
              <th class="hidden px-3 py-2 md:table-cell">Firma</th>
              <th class="hidden px-3 py-2 md:table-cell">Proveo</th>
              <th class="px-5 py-2 text-right sm:px-6">Sken</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="t in trainings" :key="t.id">
              <td class="px-5 py-2 sm:px-6">{{ formatDate(t.training_date) }}</td>
              <td class="px-3 py-2">
                <span v-if="t.closed" class="font-medium text-slate-900">{{ t.protocol_number }}</span>
                <span v-else class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">čeka protokol</span>
              </td>
              <td class="px-3 py-2">{{ t.valid_until ? formatDate(t.valid_until) : '—' }}</td>
              <td class="hidden px-3 py-2 md:table-cell">{{ t.company || '—' }}</td>
              <td class="hidden px-3 py-2 md:table-cell">{{ t.conducted_by || '—' }}</td>
              <td class="px-5 py-2 text-right sm:px-6">
                <a v-if="t.has_scan" :href="route('treca-lica.edukacije.sken', t.id)" target="_blank" class="text-cyan-700 hover:underline">Preuzmi</a>
                <span v-else class="text-slate-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </section>

      <!-- Posjete -->
      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
          <h2 class="text-lg font-semibold text-slate-900">Posjete</h2>
          <p class="text-sm text-slate-500">Ulazi i izlazi upisani na kapiji (zadnjih 100).</p>
        </div>
        <div v-if="visits.length === 0" class="px-6 py-8 text-center text-sm text-slate-500">Nema upisanih posjeta.</div>
        <table v-else class="min-w-full divide-y divide-slate-100 text-sm">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
              <th class="px-5 py-2 sm:px-6">Ulaz</th>
              <th class="px-3 py-2">Izlaz</th>
              <th class="px-3 py-2">Vozilo</th>
              <th class="hidden px-3 py-2 md:table-cell">Najava</th>
              <th class="hidden px-3 py-2 lg:table-cell">Upisao</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="v in visits" :key="v.id">
              <td class="px-5 py-2 sm:px-6">
                {{ formatDateTime(v.entered_at) }}
                <span v-if="v.type === 'emergency'" class="ml-1 rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-700">hitni</span>
              </td>
              <td class="px-3 py-2">
                <span v-if="v.exited_at">{{ formatDateTime(v.exited_at) }}</span>
                <span v-else class="rounded-full bg-cyan-50 px-2 py-0.5 text-xs font-semibold text-cyan-700 ring-1 ring-cyan-200">u krugu</span>
              </td>
              <td class="px-3 py-2 font-mono">{{ v.vehicle || '—' }}</td>
              <td class="hidden px-3 py-2 md:table-cell">{{ v.announcement || '—' }}</td>
              <td class="hidden px-3 py-2 text-xs text-slate-500 lg:table-cell">
                {{ v.entered_by || '—' }}<template v-if="v.exited_by"> / {{ v.exited_by }}</template>
              </td>
            </tr>
          </tbody>
        </table>
      </section>
    </div>
  </AppLayout>
</template>
