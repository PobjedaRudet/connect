<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  processes: { type: Array, default: () => [] },
  departments: { type: Array, default: () => [] },
  accesses: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
})

const page = usePage()
const flash = computed(() => page.props?.flash ?? {})

const createForm = useForm({ name: '', department_id: '' })
const editForm = useForm({ name: '', department_id: '' })
const editingId = ref(null)
const confirmDeleteId = ref(null)
const filterDepartment = ref('')

const fieldClass = 'w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-200'

const unassignedCount = computed(() => props.processes.filter((p) => !p.department_id).length)

// Grupisano po odjelu; procesi bez odjela su prvi da se odmah vide.
const groups = computed(() => {
  const list = filterDepartment.value === ''
    ? props.processes
    : filterDepartment.value === 'none'
      ? props.processes.filter((p) => !p.department_id)
      : props.processes.filter((p) => String(p.department_id) === String(filterDepartment.value))

  const map = new Map()
  for (const process of list) {
    const key = process.department_id ?? 'none'
    if (!map.has(key)) {
      map.set(key, { key, name: process.department_name ?? 'Bez odjela', processes: [] })
    }
    map.get(key).processes.push(process)
  }

  return [...map.values()].sort((a, b) => {
    if (a.key === 'none') return -1
    if (b.key === 'none') return 1
    return a.name.localeCompare(b.name, 'bs')
  })
})

function addProcess() {
  createForm.post(route('rizici.postavke.procesi.store'), {
    preserveScroll: true,
    onSuccess: () => createForm.reset('name'),
  })
}

function startEdit(process) {
  confirmDeleteId.value = null
  editingId.value = process.id
  editForm.clearErrors()
  editForm.name = process.name
  editForm.department_id = process.department_id ?? ''
}

function cancelEdit() {
  editingId.value = null
  editForm.reset()
  editForm.clearErrors()
}

function saveEdit(process) {
  editForm.put(route('rizici.postavke.procesi.update', process.id), {
    preserveScroll: true,
    onSuccess: () => cancelEdit(),
  })
}

function askDelete(process) {
  editingId.value = null
  confirmDeleteId.value = process.id
}

function destroy(process) {
  router.delete(route('rizici.postavke.procesi.destroy', process.id), {
    preserveScroll: true,
    onFinish: () => { confirmDeleteId.value = null },
  })
}

// ---- Tabovi (pamte se u ?tab=pristup) ----
const tab = ref(new URLSearchParams((page.url || '').split('?')[1] || '').get('tab') === 'pristup' ? 'pristup' : 'procesi')

function setTab(value) {
  tab.value = value
  const url = new URL(window.location.href)
  if (value === 'pristup') url.searchParams.set('tab', 'pristup')
  else url.searchParams.delete('tab')
  window.history.replaceState(window.history.state, '', url)
}

// ---- Prava pristupa ----
const LEVEL_LABEL = { read: 'Čitanje', write: 'Unos' }
const levelBadge = { read: 'bg-sky-50 text-sky-700 ring-sky-200', write: 'bg-emerald-50 text-emerald-700 ring-emerald-200' }

const accessForm = useForm({ user_id: '', department_ids: [], level: 'write' })
const userSearch = ref('')
const accessFilterDepartment = ref('')
const accessSearch = ref('')
const confirmAccessDeleteId = ref(null)

const filteredUsers = computed(() => {
  const q = userSearch.value.trim().toLowerCase()
  const list = q
    ? props.users.filter((u) => `${u.name} ${u.funkcija ?? ''}`.toLowerCase().includes(q))
    : props.users
  // Odabrani korisnik ostaje u listi i kad ga pretraga ne pogađa.
  if (accessForm.user_id && !list.some((u) => u.id === accessForm.user_id)) {
    const selected = props.users.find((u) => u.id === accessForm.user_id)
    return selected ? [selected, ...list] : list
  }
  return list
})

const allDepartmentsSelected = computed(() => props.departments.length > 0 && accessForm.department_ids.length === props.departments.length)

function toggleAllDepartments() {
  accessForm.department_ids = allDepartmentsSelected.value ? [] : props.departments.map((d) => d.id)
}

function addAccess() {
  accessForm.post(route('rizici.postavke.pristup.store'), {
    preserveScroll: true,
    onSuccess: () => accessForm.reset('department_ids'),
  })
}

const accessGroups = computed(() => {
  const q = accessSearch.value.trim().toLowerCase()
  const list = props.accesses.filter((a) => {
    if (accessFilterDepartment.value !== '' && String(a.department_id) !== String(accessFilterDepartment.value)) return false
    if (q && !`${a.user_name ?? ''} ${a.user_funkcija ?? ''}`.toLowerCase().includes(q)) return false
    return true
  })

  const map = new Map()
  for (const access of list) {
    if (!map.has(access.user_id)) {
      map.set(access.user_id, { user_id: access.user_id, name: access.user_name ?? '—', funkcija: access.user_funkcija, items: [] })
    }
    map.get(access.user_id).items.push(access)
  }

  return [...map.values()]
})

function changeLevel(access, level) {
  if (level === access.level) return
  router.put(route('rizici.postavke.pristup.update', access.id), { level }, { preserveScroll: true })
}

function destroyAccess(access) {
  router.delete(route('rizici.postavke.pristup.destroy', access.id), {
    preserveScroll: true,
    onFinish: () => { confirmAccessDeleteId.value = null },
  })
}
</script>

<template>
  <AppLayout title="Procjena rizika — postavke">
    <Head title="Procjena rizika — postavke" />
    <RiziciNav />

    <div class="mx-auto max-w-4xl px-4 pb-12 sm:px-6 lg:px-8">
      <div v-if="flash.success" class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200">{{ flash.success }}</div>
      <div v-if="flash.error" class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">{{ flash.error }}</div>

      <div class="mb-4 flex gap-1 rounded-lg bg-slate-100 p-1 text-sm font-semibold">
        <button type="button" class="flex-1 rounded-md px-3 py-1.5 transition" :class="tab === 'procesi' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'" @click="setTab('procesi')">
          Procesi
        </button>
        <button type="button" class="flex-1 rounded-md px-3 py-1.5 transition" :class="tab === 'pristup' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'" @click="setTab('pristup')">
          Prava pristupa <span class="ml-1 text-xs font-normal text-slate-500">{{ accesses.length }}</span>
        </button>
      </div>

      <template v-if="tab === 'procesi'">
      <div v-if="unassignedCount" class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
        {{ unassignedCount }} {{ unassignedCount === 1 ? 'proces nema' : 'procesa nema' }} odjel i ne nudi se ni u jednom odjelu. Kliknite Uredi i odaberite odjel.
      </div>

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4">
          <h1 class="text-lg font-semibold text-slate-900">Procesi po odjelima</h1>
          <p class="text-sm text-slate-500">
            Kod unosa rizika odjel bira samo svoje procese. Mijenjati može Šef službe za SZOI (i administrator).
          </p>
        </div>

        <form class="grid gap-3 border-b border-slate-100 px-6 py-5 sm:grid-cols-[1fr_1fr_auto] sm:items-start" @submit.prevent="addProcess">
          <div>
            <label for="new-department" class="sr-only">Odjel</label>
            <select id="new-department" v-model="createForm.department_id" required :class="fieldClass">
              <option value="" disabled>Odaberite odjel</option>
              <option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}</option>
            </select>
            <p v-if="createForm.errors.department_id" class="mt-1 text-xs text-rose-600">{{ createForm.errors.department_id }}</p>
          </div>
          <div>
            <label for="new-process" class="sr-only">Naziv procesa</label>
            <input id="new-process" v-model="createForm.name" type="text" maxlength="255" required placeholder="Naziv novog procesa" :class="fieldClass" />
            <p v-if="createForm.errors.name" class="mt-1 text-xs text-rose-600">{{ createForm.errors.name }}</p>
          </div>
          <button
            type="submit"
            :disabled="createForm.processing || !createForm.name.trim() || !createForm.department_id"
            class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
          >
            Dodaj proces
          </button>
        </form>

        <div v-if="processes.length" class="flex items-center gap-3 border-b border-slate-100 px-6 py-3">
          <label for="filter-department" class="text-xs font-medium uppercase tracking-wide text-slate-500">Prikaži</label>
          <select id="filter-department" v-model="filterDepartment" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm">
            <option value="">Svi odjeli</option>
            <option v-if="unassignedCount" value="none">Bez odjela</option>
            <option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}</option>
          </select>
        </div>

        <p v-if="!processes.length" class="px-6 py-8 text-center text-sm text-slate-500">Još nema unesenih procesa.</p>
        <p v-else-if="!groups.length" class="px-6 py-8 text-center text-sm text-slate-500">Ovaj odjel nema dodijeljenih procesa.</p>

        <div v-for="group in groups" :key="group.key">
          <h2
            class="bg-slate-50 px-6 py-2 text-xs font-semibold uppercase tracking-wide"
            :class="group.key === 'none' ? 'text-amber-700' : 'text-slate-500'"
          >
            {{ group.name }}
          </h2>

          <ul class="divide-y divide-slate-100">
            <li v-for="process in group.processes" :key="process.id" class="px-6 py-3">
              <form v-if="editingId === process.id" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-start" @submit.prevent="saveEdit(process)">
                <div>
                  <select v-model="editForm.department_id" required :class="fieldClass">
                    <option value="" disabled>Odaberite odjel</option>
                    <option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}</option>
                  </select>
                  <p v-if="editForm.errors.department_id" class="mt-1 text-xs text-rose-600">{{ editForm.errors.department_id }}</p>
                </div>
                <div>
                  <input v-model="editForm.name" type="text" maxlength="255" required :class="fieldClass" />
                  <p v-if="editForm.errors.name" class="mt-1 text-xs text-rose-600">{{ editForm.errors.name }}</p>
                </div>
                <div class="flex gap-2">
                  <button type="submit" :disabled="editForm.processing" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:opacity-40">Sačuvaj</button>
                  <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50" @click="cancelEdit">Odustani</button>
                </div>
                <p v-if="process.items_count" class="text-xs text-slate-500 sm:col-span-3">
                  Novi naziv se upisuje i u zapise ovog odjela u procjenama koje su još nacrt. Odobrene procjene zadržavaju stari naziv.
                </p>
              </form>

              <div v-else class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <p class="font-medium text-slate-900">{{ process.name }}</p>
                  <p class="text-xs text-slate-500">Korišten u {{ process.items_count }} zapisa</p>
                </div>

                <div v-if="confirmDeleteId === process.id" class="flex flex-wrap items-center gap-2">
                  <span class="text-xs text-slate-600">Obrisati? Postojeći zapisi zadržavaju naziv.</span>
                  <button type="button" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700" @click="destroy(process)">Obriši</button>
                  <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50" @click="confirmDeleteId = null">Odustani</button>
                </div>
                <div v-else class="flex gap-2">
                  <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 hover:bg-rose-50 hover:text-rose-700" @click="startEdit(process)">Uredi</button>
                  <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50" @click="askDelete(process)">Obriši</button>
                </div>
              </div>
            </li>
          </ul>
        </div>
      </section>
      </template>

      <template v-else>
        <div class="mb-4 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-700 ring-1 ring-slate-200">
          Admin i Šef službe za SZOI imaju puni pristup svim odjelima i ne trebaju dodjelu.
          <span class="text-slate-500">Čitanje: pregled rizika odjela. Unos: pregled, dodavanje i izmjena rizika odjela dok je godina u nacrtu.</span>
        </div>

        <section class="mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div class="border-b border-slate-100 px-6 py-4">
            <h2 class="text-lg font-semibold text-slate-900">Dodaj pravo</h2>
            <p class="text-sm text-slate-500">Ako korisnik već ima pravo na odabrani odjel, mijenja mu se nivo.</p>
          </div>

          <form class="space-y-4 px-6 py-5" @submit.prevent="addAccess">
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label for="access-user-search" class="block text-xs font-medium uppercase tracking-wide text-slate-500">Korisnik</label>
                <input id="access-user-search" v-model="userSearch" type="search" placeholder="Pretraži po imenu ili funkciji" :class="fieldClass" class="mt-1" />
                <select v-model="accessForm.user_id" required size="6" :class="fieldClass" class="mt-2">
                  <option v-for="u in filteredUsers" :key="u.id" :value="u.id">{{ u.name }}{{ u.funkcija ? ' — ' + u.funkcija : '' }}</option>
                </select>
                <p v-if="!filteredUsers.length" class="mt-1 text-xs text-slate-500">Nema korisnika za tu pretragu.</p>
                <p v-if="accessForm.errors.user_id" class="mt-1 text-xs text-rose-600">{{ accessForm.errors.user_id }}</p>
              </div>

              <div>
                <div class="flex items-center justify-between">
                  <span class="block text-xs font-medium uppercase tracking-wide text-slate-500">Odjeli</span>
                  <button type="button" class="text-xs font-semibold text-rose-700 hover:underline" @click="toggleAllDepartments">
                    {{ allDepartmentsSelected ? 'Poništi sve' : 'Odaberi sve' }}
                  </button>
                </div>
                <div class="mt-1 max-h-48 space-y-1 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                  <label v-for="department in departments" :key="department.id" class="flex items-center gap-2 text-sm text-slate-800">
                    <input v-model="accessForm.department_ids" type="checkbox" :value="department.id" class="rounded border-slate-300 text-rose-600 focus:ring-rose-300" />
                    {{ department.name }}
                  </label>
                </div>
                <p v-if="accessForm.errors.department_ids" class="mt-1 text-xs text-rose-600">{{ accessForm.errors.department_ids }}</p>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex gap-1 rounded-lg bg-slate-100 p-1 text-sm font-semibold">
                <button v-for="level in ['read', 'write']" :key="level" type="button" class="rounded-md px-3 py-1" :class="accessForm.level === level ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'" @click="accessForm.level = level">
                  {{ LEVEL_LABEL[level] }}
                </button>
              </div>
              <p v-if="accessForm.errors.level" class="text-xs text-rose-600">{{ accessForm.errors.level }}</p>
              <button
                type="submit"
                :disabled="accessForm.processing || !accessForm.user_id || !accessForm.department_ids.length"
                class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
              >
                Sačuvaj pravo
              </button>
            </div>
          </form>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div class="flex flex-col gap-3 border-b border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-lg font-semibold text-slate-900">Dodijeljena prava</h2>
            <div class="flex flex-wrap gap-2">
              <input v-model="accessSearch" type="search" placeholder="Pretraži korisnika" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm" />
              <select v-model="accessFilterDepartment" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-sm">
                <option value="">Svi odjeli</option>
                <option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}</option>
              </select>
            </div>
          </div>

          <p v-if="!accesses.length" class="px-6 py-8 text-center text-sm text-slate-500">Još nije dodijeljeno nijedno pravo.</p>
          <p v-else-if="!accessGroups.length" class="px-6 py-8 text-center text-sm text-slate-500">Nema prava za odabrani filter.</p>

          <div v-for="group in accessGroups" :key="group.user_id">
            <h3 class="bg-slate-50 px-6 py-2 text-sm font-semibold text-slate-800">
              {{ group.name }} <span v-if="group.funkcija" class="font-normal text-slate-500">· {{ group.funkcija }}</span>
            </h3>
            <ul class="divide-y divide-slate-100">
              <li v-for="access in group.items" :key="access.id" class="flex flex-col gap-2 px-6 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <p class="text-sm font-medium text-slate-900">{{ access.department_name }}</p>
                  <p class="text-xs text-slate-500">
                    <span v-if="access.granted_by_name">Dodijelio {{ access.granted_by_name }}, </span>{{ access.updated_at }}
                  </p>
                </div>

                <div v-if="confirmAccessDeleteId === access.id" class="flex flex-wrap items-center gap-2">
                  <span class="text-xs text-slate-600">Ukloniti pravo?</span>
                  <button type="button" class="rounded-xl bg-rose-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-rose-700" @click="destroyAccess(access)">Ukloni</button>
                  <button type="button" class="rounded-xl px-3 py-1.5 text-sm font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50" @click="confirmAccessDeleteId = null">Odustani</button>
                </div>
                <div v-else class="flex items-center gap-2">
                  <select :value="access.level" class="rounded-lg border-0 px-2 py-1 text-xs font-semibold ring-1" :class="levelBadge[access.level]" @change="changeLevel(access, $event.target.value)">
                    <option value="read">Čitanje</option>
                    <option value="write">Unos</option>
                  </select>
                  <button type="button" class="rounded-xl px-3 py-1.5 text-sm font-semibold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50" @click="confirmAccessDeleteId = access.id">Ukloni</button>
                </div>
              </li>
            </ul>
          </div>
        </section>
      </template>
    </div>
  </AppLayout>
</template>
