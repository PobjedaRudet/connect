<script setup>
import { reactive } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import Pagination from '@/Components/TrecaLica/Pagination.vue'
import { formatDate, statusClass, statusLabels } from '@/Components/TrecaLica/format.js'

const props = defineProps({
  announcements: { type: Object, required: true },
  companies: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
})

const filter = reactive({
  firma: props.filters.firma ?? '',
  status: props.filters.status ?? 'aktivne',
})

const statusOptions = [
  { value: 'aktivne', label: 'Aktivne' },
  { value: 'najavljene', label: 'Najavljene (počinju kasnije)' },
  { value: 'istekle', label: 'Istekle' },
  { value: 'sve', label: 'Sve' },
]

function applyFilters() {
  router.get(route('treca-lica.najave.index'), {
    firma: filter.firma || undefined,
    status: filter.status,
  }, { preserveState: true, preserveScroll: true, replace: true })
}
</script>

<template>
  <AppLayout title="Treća lica — najave">
    <Head title="Treća lica — najave" />
    <PpzNav />

    <div class="mx-auto max-w-6xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <div v-if="$page.props.flash?.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ $page.props.flash.success }}
      </div>

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 lg:flex-row lg:items-center lg:justify-between sm:px-6">
          <div>
            <h1 class="text-lg font-semibold text-slate-900">Najave ulaska (Obrazac 8.4.01.5)</h1>
            <p class="text-sm text-slate-500">Obavijesti o ulasku radnika i vozila eksternih firmi.</p>
          </div>
          <div class="flex flex-col gap-2 sm:flex-row">
            <select v-model="filter.firma" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm" @change="applyFilters">
              <option value="">Sve firme</option>
              <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}{{ c.active ? '' : ' (neaktivna)' }}</option>
            </select>
            <select v-model="filter.status" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm" @change="applyFilters">
              <option v-for="o in statusOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <Link
              :href="route('treca-lica.najave.create', filter.firma ? { firma: filter.firma } : {})"
              class="rounded-xl bg-slate-900 px-4 py-2 text-center text-sm font-semibold text-white shadow hover:bg-slate-800"
            >+ Nova najava</Link>
          </div>
        </div>

        <div v-if="announcements.data.length === 0" class="px-6 py-10 text-center text-sm text-slate-500">
          Nema najava za odabrani filter.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-5 py-3">Broj / datum</th>
                <th class="px-5 py-3">Firma i usluga</th>
                <th class="px-5 py-3">Period važenja</th>
                <th class="px-5 py-3 text-center">Radnici</th>
                <th class="px-5 py-3 text-center">Vozila</th>
                <th class="px-5 py-3">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="a in announcements.data"
                :key="a.id"
                class="cursor-pointer hover:bg-cyan-50/50"
                @click="router.visit(route('treca-lica.najave.edit', a.id))"
              >
                <td class="px-5 py-3">
                  <p class="font-semibold text-slate-900">{{ a.form_number || 'bez broja' }}</p>
                  <p class="text-xs text-slate-500">{{ formatDate(a.form_date) }}</p>
                </td>
                <td class="px-5 py-3">
                  <p class="font-medium text-slate-900">{{ a.company }}</p>
                  <p class="text-xs text-slate-500">{{ a.service }}</p>
                </td>
                <td class="whitespace-nowrap px-5 py-3 text-slate-700">{{ formatDate(a.valid_from) }} – {{ formatDate(a.valid_to) }}</td>
                <td class="px-5 py-3 text-center font-medium">{{ a.persons_count }}</td>
                <td class="px-5 py-3 text-center font-medium">{{ a.vehicles_count }}</td>
                <td class="px-5 py-3">
                  <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1" :class="statusClass(a.status)">
                    {{ statusLabels[a.status] }}
                  </span>
                  <span v-if="a.has_scan" class="ml-2 text-xs text-slate-500" title="Sken obrasca je priložen">📎</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination :links="announcements.links" />
      </section>
    </div>
  </AppLayout>
</template>
