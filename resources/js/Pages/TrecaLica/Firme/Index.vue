<script setup>
import { ref } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import DialogModal from '@/Components/DialogModal.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import Pagination from '@/Components/TrecaLica/Pagination.vue'

const props = defineProps({
  companies: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
})

const search = ref(props.filters.q ?? '')
let searchTimer = null

function onSearch() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    router.get(route('treca-lica.firme.index'), { q: search.value || undefined }, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    })
  }, 300)
}

const showModal = ref(false)
const editingId = ref(null)

const form = useForm({
  name: '',
  contact_person: '',
  phone: '',
  email: '',
  jib: '',
  note: '',
  active: true,
})

function openCreate() {
  editingId.value = null
  form.reset()
  form.clearErrors()
  form.active = true
  showModal.value = true
}

function openEdit(company) {
  editingId.value = company.id
  form.clearErrors()
  form.name = company.name ?? ''
  form.contact_person = company.contact_person ?? ''
  form.phone = company.phone ?? ''
  form.email = company.email ?? ''
  form.jib = company.jib ?? ''
  form.note = company.note ?? ''
  form.active = !!company.active
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

function save() {
  const options = {
    preserveScroll: true,
    onSuccess: () => closeModal(),
  }

  if (editingId.value) {
    form.put(route('treca-lica.firme.update', editingId.value), options)
  } else {
    form.post(route('treca-lica.firme.store'), options)
  }
}

const inputClass = 'mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-200'
</script>

<template>
  <AppLayout title="Treća lica — firme">
    <Head title="Treća lica — firme" />
    <PpzNav />

    <div class="mx-auto max-w-6xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <div v-if="$page.props.flash?.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ $page.props.flash.success }}
      </div>

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
          <div>
            <h1 class="text-lg font-semibold text-slate-900">Eksterne firme</h1>
            <p class="text-sm text-slate-500">Registar firmi čiji radnici i vozila ulaze u krug.</p>
          </div>
          <div class="flex flex-col gap-2 sm:flex-row">
            <input
              v-model="search"
              type="search"
              placeholder="Pretraga: naziv, kontakt, JIB…"
              class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm sm:w-72 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-200"
              @input="onSearch"
            />
            <button
              type="button"
              class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow hover:bg-slate-800"
              @click="openCreate"
            >
              + Nova firma
            </button>
          </div>
        </div>

        <div v-if="companies.data.length === 0" class="px-6 py-10 text-center text-sm text-slate-500">
          Nema firmi{{ filters.q ? ' za zadanu pretragu' : '' }}.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-5 py-3">Naziv</th>
                <th class="px-5 py-3">Kontakt</th>
                <th class="px-5 py-3">JIB</th>
                <th class="px-5 py-3 text-center">Lica</th>
                <th class="px-5 py-3 text-center">Vozila</th>
                <th class="px-5 py-3 text-center">Najave</th>
                <th class="px-5 py-3"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="company in companies.data" :key="company.id" :class="company.active ? '' : 'opacity-60'">
                <td class="px-5 py-3">
                  <p class="font-semibold text-slate-900">{{ company.name }}</p>
                  <p v-if="!company.active" class="text-xs text-slate-500">neaktivna</p>
                  <p v-if="company.note" class="mt-0.5 max-w-xs truncate text-xs text-slate-500" :title="company.note">{{ company.note }}</p>
                </td>
                <td class="px-5 py-3 text-slate-700">
                  <p>{{ company.contact_person || '—' }}</p>
                  <p class="text-xs text-slate-500">{{ [company.phone, company.email].filter(Boolean).join(' · ') }}</p>
                </td>
                <td class="px-5 py-3 text-slate-700">{{ company.jib || '—' }}</td>
                <td class="px-5 py-3 text-center font-medium">{{ company.persons_count }}</td>
                <td class="px-5 py-3 text-center font-medium">{{ company.vehicles_count }}</td>
                <td class="px-5 py-3 text-center">
                  <Link
                    :href="route('treca-lica.najave.index', { firma: company.id, status: 'sve' })"
                    class="font-medium text-cyan-700 hover:underline"
                  >{{ company.announcements_count }}</Link>
                </td>
                <td class="whitespace-nowrap px-5 py-3 text-right">
                  <Link
                    v-if="company.active"
                    :href="route('treca-lica.najave.create', { firma: company.id })"
                    class="mr-3 text-sm font-medium text-cyan-700 hover:underline"
                  >Nova najava</Link>
                  <button type="button" class="text-sm font-medium text-slate-600 hover:text-slate-900" @click="openEdit(company)">
                    Izmijeni
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination :links="companies.links" />
      </section>
    </div>

    <DialogModal :show="showModal" max-width="lg" @close="closeModal">
      <template #title>{{ editingId ? 'Izmjena firme' : 'Nova firma' }}</template>
      <template #content>
        <form class="space-y-3" @submit.prevent="save">
          <div>
            <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Naziv *</label>
            <input v-model="form.name" type="text" :class="inputClass" required autofocus />
            <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Kontakt osoba</label>
              <input v-model="form.contact_person" type="text" :class="inputClass" />
              <p v-if="form.errors.contact_person" class="mt-1 text-xs text-rose-600">{{ form.errors.contact_person }}</p>
            </div>
            <div>
              <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Telefon</label>
              <input v-model="form.phone" type="text" :class="inputClass" />
              <p v-if="form.errors.phone" class="mt-1 text-xs text-rose-600">{{ form.errors.phone }}</p>
            </div>
            <div>
              <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Email</label>
              <input v-model="form.email" type="email" :class="inputClass" />
              <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
            </div>
            <div>
              <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">JIB (nije obavezan)</label>
              <input v-model="form.jib" type="text" :class="inputClass" />
              <p v-if="form.errors.jib" class="mt-1 text-xs text-rose-600">{{ form.errors.jib }}</p>
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Napomena</label>
            <textarea v-model="form.note" rows="2" :class="inputClass"></textarea>
            <p v-if="form.errors.note" class="mt-1 text-xs text-rose-600">{{ form.errors.note }}</p>
          </div>
          <label class="flex items-center gap-2 text-sm text-slate-700">
            <input v-model="form.active" type="checkbox" class="rounded border-slate-300 text-cyan-600 focus:ring-cyan-500" />
            Aktivna (može se birati u novim najavama)
          </label>
        </form>
      </template>
      <template #footer>
        <button type="button" class="mr-3 rounded-xl px-4 py-2 text-sm text-slate-600 hover:bg-slate-200" @click="closeModal">Odustani</button>
        <button
          type="button"
          class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
          :disabled="form.processing"
          @click="save"
        >Sačuvaj</button>
      </template>
    </DialogModal>
  </AppLayout>
</template>
