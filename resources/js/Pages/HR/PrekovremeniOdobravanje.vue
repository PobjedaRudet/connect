<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import HrNav from '@/Components/HrNav.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({
  month: { type: String, required: true },
  pending: { type: Array, default: () => [] },
  decided: { type: Array, default: () => [] },
  stats: { type: Object, required: true },
})

const selectedMonth = ref(props.month)
const processingId = ref(null)
const showDecided = ref(true)

const changeMonth = () => {
  router.get(route('hr.prekovremeni.odobravanje'), { month: selectedMonth.value }, {
    preserveScroll: true,
    preserveState: true,
  })
}

const formatDate = (value) => {
  if (!value) return '—'
  const date = new Date(`${value}T00:00:00`)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('bs-BA', { dateStyle: 'short' }).format(date)
}

const formatDateTime = (value) => {
  if (!value) return '—'
  const date = new Date(String(value).replace(' ', 'T'))
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('bs-BA', {
    dateStyle: 'short',
    timeStyle: 'short',
    hour12: false,
  }).format(date)
}

const statusLabel = (status) => {
  if (status === 'approved') return 'Odobreno'
  if (status === 'rejected') return 'Odbijeno'
  return 'Na čekanju'
}

const statusClass = (status) => {
  if (status === 'approved') return 'bg-emerald-100 text-emerald-800'
  if (status === 'rejected') return 'bg-rose-100 text-rose-800'
  return 'bg-amber-100 text-amber-800'
}

const decide = (row, action) => {
  if (processingId.value) return
  processingId.value = row.id
  const routeName = action === 'approve' ? 'hr.prekovremeni.odobri' : 'hr.prekovremeni.odbij'
  router.post(route(routeName, { overtime: row.id }), {}, {
    preserveScroll: true,
    onFinish: () => { processingId.value = null },
  })
}

const pendingCount = computed(() => props.pending.length)
</script>

<template>
  <AppLayout title="Odobravanje prekovremenih">
    <Head title="Odobravanje prekovremenih" />
    <HrNav />

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-gray-800">Odobravanje prekovremenih sati</h1>
          <p class="text-sm text-gray-500">
            Prekovremeni ulaze u tabelu i saldo tek nakon odobrenja od osobe iz pass_approvers.
          </p>
        </div>
        <div>
          <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Mjesec</label>
          <input
            v-model="selectedMonth"
            type="month"
            class="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm"
            @change="changeMonth"
          >
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3">
          <div class="text-xs font-semibold uppercase tracking-wide text-amber-800">Na čekanju</div>
          <div class="mt-1 text-2xl font-semibold text-amber-950">{{ stats.pending_count }}</div>
          <div class="text-sm text-amber-900/80">{{ stats.pending_display }}</div>
        </div>
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3">
          <div class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Odobreno</div>
          <div class="mt-1 text-2xl font-semibold text-emerald-950">{{ stats.approved_count }}</div>
          <div class="text-sm text-emerald-900/80">{{ stats.approved_display }}</div>
        </div>
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3">
          <div class="text-xs font-semibold uppercase tracking-wide text-rose-800">Odbijeno</div>
          <div class="mt-1 text-2xl font-semibold text-rose-950">{{ stats.rejected_count }}</div>
          <div class="text-sm text-rose-900/80">{{ stats.rejected_display }}</div>
        </div>
      </div>

      <div class="bg-white shadow rounded-lg overflow-hidden border border-gray-200">
        <div class="px-6 py-4 border-b bg-amber-50/60 flex items-center justify-between">
          <div>
            <h2 class="text-lg font-semibold text-gray-800">Čekaju odobrenje</h2>
            <p class="text-sm text-gray-500">Ukupno: {{ pendingCount }}</p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr class="text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                <th class="px-4 py-3">Radnik</th>
                <th class="px-4 py-3">Datum</th>
                <th class="px-4 py-3">Period</th>
                <th class="px-4 py-3">Sati</th>
                <th class="px-4 py-3 text-right">Odluka</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
              <tr v-for="row in pending" :key="row.id" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-sm">
                  <div class="font-medium text-gray-800">{{ row.full_name }}</div>
                  <div class="text-xs text-gray-400">#{{ row.empID }} · zapis #{{ row.id }}</div>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700 whitespace-nowrap">
                  {{ formatDate(row.work_date) }}
                  <div v-if="row.shift_name" class="text-xs text-gray-500">{{ row.shift_name }}</div>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700 whitespace-nowrap">
                  <div>{{ formatDateTime(row.entry_time) }}</div>
                  <div class="text-xs text-gray-500">do {{ formatDateTime(row.exit_time) }}</div>
                </td>
                <td class="px-4 py-3 text-sm font-medium text-gray-900 whitespace-nowrap">
                  {{ row.overtime_display }}
                </td>
                <td class="px-4 py-3 text-sm">
                  <div class="flex items-center justify-end gap-2">
                    <button
                      type="button"
                      :disabled="processingId === row.id"
                      class="inline-flex items-center rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50"
                      @click="decide(row, 'approve')"
                    >
                      Prihvati
                    </button>
                    <button
                      type="button"
                      :disabled="processingId === row.id"
                      class="inline-flex items-center rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-rose-700 disabled:opacity-50"
                      @click="decide(row, 'reject')"
                    >
                      Odbij
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="pending.length === 0">
                <td colspan="5" class="px-4 py-10 text-center text-sm text-gray-500">
                  Nema prekovremenih koji čekaju odobrenje za odabrani mjesec.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white shadow rounded-lg overflow-hidden border border-gray-200">
        <div class="px-6 py-4 border-b bg-gray-50 flex items-center justify-between">
          <div>
            <h2 class="text-lg font-semibold text-gray-800">Odluke u mjesecu</h2>
            <p class="text-sm text-gray-500">Ukupno: {{ decided.length }}</p>
          </div>
          <button
            type="button"
            class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
            @click="showDecided = !showDecided"
          >
            {{ showDecided ? 'Sakrij' : 'Prikaži' }}
          </button>
        </div>

        <div v-if="showDecided" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr class="text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                <th class="px-4 py-3">Radnik</th>
                <th class="px-4 py-3">Datum</th>
                <th class="px-4 py-3">Sati</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Odluka</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
              <tr v-for="row in decided" :key="row.id" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-sm">
                  <div class="font-medium text-gray-800">{{ row.full_name }}</div>
                  <div class="text-xs text-gray-400">#{{ row.empID }}</div>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700 whitespace-nowrap">{{ formatDate(row.work_date) }}</td>
                <td class="px-4 py-3 text-sm text-gray-900 whitespace-nowrap">{{ row.overtime_display }}</td>
                <td class="px-4 py-3 text-sm">
                  <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="statusClass(row.status)">
                    {{ statusLabel(row.status) }}
                  </span>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700">
                  <div>{{ row.decided_by || '—' }}</div>
                  <div class="text-xs text-gray-500">{{ formatDateTime(row.decided_at) }}</div>
                </td>
              </tr>
              <tr v-if="decided.length === 0">
                <td colspan="5" class="px-4 py-10 text-center text-sm text-gray-500">
                  Nema odluka u odabranom mjesecu.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
