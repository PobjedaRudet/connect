<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import HrNav from '@/Components/HrNav.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  month: { type: String, required: true },
  days: { type: Array, default: () => [] },
  employees: { type: Array, default: () => [] },
  grid: { type: Object, default: () => ({}) },
  canFilterByDepartment: { type: Boolean, default: false },
  departments: { type: Array, default: () => [] },
  filters: {
    type: Object,
    default: () => ({ department_id: '' }),
  },
  department_name: { type: String, default: '' },
})

const page = usePage()
const selectedMonth = ref(props.month)
const selectedDepartmentId = ref(props.filters?.department_id || '')
const search = ref('')
const onlyWithPasses = ref(true)
const selected = ref(null)

watch(() => props.month, (value) => {
  selectedMonth.value = value
})

watch(() => props.filters?.department_id, (value) => {
  selectedDepartmentId.value = value || ''
})

const query = () => {
  const params = { month: selectedMonth.value }
  if (props.canFilterByDepartment) {
    params.department_id = selectedDepartmentId.value || 'all'
  }
  return params
}

const reload = () => {
  router.get(route('hr.izlaznice.mjesec'), query(), { preserveScroll: true, preserveState: true })
}

const fraction = (approved, total) => {
  if (!total) return ''
  return `${approved}/${total}`
}

const formatDuration = (minutes) => {
  if (minutes === null || minutes === undefined || minutes === '') return ''
  const value = Math.max(0, Number(minutes) || 0)
  const hours = Math.floor(value / 60)
  const rest = value % 60
  return `${hours}:${String(rest).padStart(2, '0')}`
}

const bucketLabel = (approved, total, minutes, prefix) => {
  if (!total) return `${prefix} —`
  const time = formatDuration(minutes)
  return `${prefix} ${fraction(approved, total)}${time ? ` · ${time}` : ''}`
}

const dayCell = (employeeId, date) => props.grid?.[employeeId]?.[date] || null

const employeeTotals = (employeeId) => {
  const days = props.grid?.[employeeId] || {}
  const totals = {
    private_total: 0,
    private_approved: 0,
    private_minutes: null,
    business_total: 0,
    business_approved: 0,
    business_minutes: null,
  }
  Object.values(days).forEach((cell) => {
    totals.private_total += cell.private_total || 0
    totals.private_approved += cell.private_approved || 0
    totals.business_total += cell.business_total || 0
    totals.business_approved += cell.business_approved || 0
    if (cell.private_minutes != null) totals.private_minutes = (totals.private_minutes || 0) + cell.private_minutes
    if (cell.business_minutes != null) totals.business_minutes = (totals.business_minutes || 0) + cell.business_minutes
  })
  return totals
}

const hasPasses = (employeeId) => {
  const totals = employeeTotals(employeeId)
  return totals.private_total + totals.business_total > 0
}

const filteredEmployees = computed(() => {
  const term = search.value.trim().toLowerCase()
  return (props.employees || []).filter((employee) => {
    if (onlyWithPasses.value && !hasPasses(employee.id)) return false
    if (!term) return true
    return (employee.full_name || '').toLowerCase().includes(term)
  })
})

const lineClass = (approved, total, kind) => {
  if (!total) return 'text-gray-300'
  if (approved === total) return kind === 'private' ? 'text-amber-800 font-semibold' : 'text-sky-800 font-semibold'
  return kind === 'private' ? 'text-amber-600 font-semibold' : 'text-sky-600 font-semibold'
}

const cellClasses = (day, cell) => {
  const base = ['px-1.5', 'py-1', 'text-[11px] leading-4', 'text-center', 'border', 'border-gray-100', 'align-middle']
  if (day?.isWeekend) base.push('bg-gray-50')
  if (!cell) return base.join(' ')

  const approved = (cell.private_approved || 0) + (cell.business_approved || 0)
  const total = (cell.private_total || 0) + (cell.business_total || 0)
  if (total > 0 && approved === total) base.push('bg-emerald-50')
  else if (total > 0) base.push('bg-amber-50')
  base.push('cursor-pointer', 'hover:ring-2', 'hover:ring-teal-300', 'hover:z-[1]', 'relative')
  return base.join(' ')
}

const typeLabel = (type) => (type === 'službeni' || type === 'sluzbeni' ? 'Službena' : 'Privatna')

const openCell = (employee, day) => {
  const cell = dayCell(employee.id, day.date)
  if (!cell) return
  selected.value = { employee, day, cell }
}

const closeCell = () => {
  selected.value = null
}

const exportGrid = () => {
  const params = new URLSearchParams()
  Object.entries(query()).forEach(([key, value]) => {
    if (value !== undefined && value !== null && String(value) !== '') {
      params.set(key, String(value))
    }
  })
  const term = search.value.trim()
  if (term) params.set('search', term)
  params.set('only_with', onlyWithPasses.value ? '1' : '0')
  window.location.href = `${route('hr.izlaznice.mjesec.export')}?${params.toString()}`
}
</script>

<template>
  <AppLayout title="Izlaznice po danima">
    <Head title="Izlaznice po danima" />
    <HrNav />

    <div class="max-w-[95rem] mx-auto py-8 px-4 sm:px-6 lg:px-8">
      <div class="mb-6 text-center">
        <h1 class="text-2xl font-semibold text-gray-800">Izlaznice po danima</h1>
        <p class="mt-2 text-sm text-gray-500 leading-relaxed max-w-3xl mx-auto">
          Broj je potvrđene/ukupno, a iza njega je trajanje. P je privatna, S je službena.
          Zelena ćelija znači da su sve izlaznice tog dana potvrđene.
        </p>
      </div>

      <div class="flex flex-col sm:flex-row sm:flex-wrap gap-3 sm:items-end sm:justify-end mb-4">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Mjesec</label>
          <input
            v-model="selectedMonth"
            type="month"
            class="border-gray-300 rounded-md shadow-sm focus:ring-teal-500 focus:border-teal-500"
            @change="reload"
          />
        </div>

        <div v-if="canFilterByDepartment">
          <label class="block text-xs font-medium text-gray-600 mb-1">Odjel</label>
          <select
            v-model="selectedDepartmentId"
            class="border-gray-300 rounded-md shadow-sm focus:ring-teal-500 focus:border-teal-500 min-w-[12rem]"
            @change="reload"
          >
            <option value="">Svi odjeli</option>
            <option v-for="department in departments" :key="department.id" :value="String(department.id)">
              {{ department.name }}
            </option>
          </select>
        </div>

        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Pretraga radnika</label>
          <input
            v-model="search"
            type="text"
            placeholder="Ime i prezime"
            class="border-gray-300 rounded-md shadow-sm focus:ring-teal-500 focus:border-teal-500"
          />
        </div>

        <label class="inline-flex items-center gap-2 text-sm text-gray-700 pb-2">
          <input v-model="onlyWithPasses" type="checkbox" class="rounded border-gray-300 text-teal-600 focus:ring-teal-500" />
          Samo sa izlaznicama
        </label>

        <button
          type="button"
          class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-md border border-gray-300 hover:bg-gray-50 transition shadow-sm"
          @click="exportGrid"
        >
          Izvoz
        </button>
      </div>

      <div
        v-if="page.props.flash?.error"
        class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
      >
        {{ page.props.flash.error }}
      </div>

      <div class="mb-3 flex flex-wrap gap-3 text-xs text-gray-600">
        <span class="inline-flex items-center gap-1"><span class="font-semibold text-amber-800">P 2/2 · 1:15</span> privatne, sve potvrđene, trajanje 1 sat i 15 minuta</span>
        <span class="inline-flex items-center gap-1"><span class="font-semibold text-sky-800">S 2/2 · 0:40</span> službene, sve potvrđene</span>
        <span class="inline-flex items-center gap-1"><span class="font-semibold text-amber-600">P 1/2 · 0:39</span> ima nepotvrđenih</span>
      </div>

      <div class="bg-white shadow rounded-lg border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
          <table class="min-w-full">
            <thead class="bg-gray-50">
              <tr class="text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                <th class="px-4 py-3 sticky left-0 bg-gray-50 z-10 border-r border-gray-200">Radnik</th>
                <th class="px-3 py-3 bg-gray-50 border-r border-gray-200">Ukupno</th>
                <th
                  v-for="day in days"
                  :key="day.date"
                  class="px-2 py-3 text-center border-l border-gray-200"
                  :class="day.isWeekend ? 'bg-gray-100' : ''"
                >
                  <div class="leading-4">
                    <div class="text-gray-700">{{ day.day }}</div>
                    <div class="text-[10px] text-gray-500 normal-case font-medium">{{ day.weekday }}</div>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
              <tr v-for="employee in filteredEmployees" :key="employee.id" class="hover:bg-gray-50">
                <td class="px-4 py-2 text-sm text-gray-800 font-medium sticky left-0 bg-white z-10 border-r border-gray-200">
                  <div class="flex flex-col">
                    <span>{{ employee.full_name }}</span>
                    <span class="text-xs text-gray-500">#{{ employee.empID }}</span>
                  </div>
                </td>
                <td class="px-3 py-2 text-[11px] leading-4 border-r border-gray-200 whitespace-nowrap">
                  <div :class="lineClass(employeeTotals(employee.id).private_approved, employeeTotals(employee.id).private_total, 'private')">
                    {{ bucketLabel(employeeTotals(employee.id).private_approved, employeeTotals(employee.id).private_total, employeeTotals(employee.id).private_minutes, 'P') }}
                  </div>
                  <div :class="lineClass(employeeTotals(employee.id).business_approved, employeeTotals(employee.id).business_total, 'business')">
                    {{ bucketLabel(employeeTotals(employee.id).business_approved, employeeTotals(employee.id).business_total, employeeTotals(employee.id).business_minutes, 'S') }}
                  </div>
                </td>
                <td
                  v-for="day in days"
                  :key="`${employee.id}-${day.date}`"
                  :class="cellClasses(day, dayCell(employee.id, day.date))"
                  @click="openCell(employee, day)"
                >
                  <template v-if="dayCell(employee.id, day.date)">
                    <div
                      v-if="dayCell(employee.id, day.date).private_total"
                      :class="lineClass(dayCell(employee.id, day.date).private_approved, dayCell(employee.id, day.date).private_total, 'private')"
                    >
                      {{ bucketLabel(dayCell(employee.id, day.date).private_approved, dayCell(employee.id, day.date).private_total, dayCell(employee.id, day.date).private_minutes, 'P') }}
                    </div>
                    <div
                      v-if="dayCell(employee.id, day.date).business_total"
                      :class="lineClass(dayCell(employee.id, day.date).business_approved, dayCell(employee.id, day.date).business_total, 'business')"
                    >
                      {{ bucketLabel(dayCell(employee.id, day.date).business_approved, dayCell(employee.id, day.date).business_total, dayCell(employee.id, day.date).business_minutes, 'S') }}
                    </div>
                  </template>
                  <span v-else class="text-gray-300">—</span>
                </td>
              </tr>
              <tr v-if="filteredEmployees.length === 0">
                <td :colspan="2 + days.length" class="px-4 py-6 text-center text-sm text-gray-500">
                  Nema izlaznica za odabrani mjesec.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div
      v-if="selected"
      class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
      @click.self="closeCell"
    >
      <div class="w-full max-w-lg rounded-lg bg-white shadow-xl">
        <div class="flex items-start justify-between border-b border-gray-200 px-4 py-3">
          <div>
            <h2 class="text-base font-semibold text-gray-800">{{ selected.employee.full_name }}</h2>
            <p class="text-sm text-gray-500">{{ selected.day.date }}</p>
          </div>
          <button type="button" class="text-sm text-gray-500 hover:text-gray-800" @click="closeCell">Zatvori</button>
        </div>
        <ul class="divide-y divide-gray-100 px-4 py-2">
          <li v-for="pass in selected.cell.passes" :key="pass.id" class="py-3 text-sm">
            <div class="flex items-center justify-between gap-3">
              <span class="font-medium" :class="pass.type === 'službeni' ? 'text-sky-800' : 'text-amber-800'">
                {{ typeLabel(pass.type) }}
              </span>
              <span
                class="rounded px-2 py-0.5 text-xs font-semibold"
                :class="pass.approved ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
              >
                {{ pass.approved ? 'Potvrđena' : 'Nije potvrđena' }}
              </span>
            </div>
            <p class="mt-1 text-gray-600">
              {{ pass.start || '—' }} – {{ pass.end || '—' }}
              <span v-if="pass.minutes != null"> · {{ formatDuration(pass.minutes) }}</span>
              <span v-if="pass.status"> · {{ pass.status }}</span>
            </p>
            <p v-if="pass.reason" class="mt-1 text-gray-500">{{ pass.reason }}</p>
          </li>
        </ul>
      </div>
    </div>
  </AppLayout>
</template>
