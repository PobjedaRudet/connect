<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import { statusClass, statusLabels } from '@/Components/TrecaLica/format.js'

const props = defineProps({
  announcement: { type: Object, default: null },
  companies: { type: Array, default: () => [] },
  defaultCompanyId: { type: Number, default: null },
})

const isEdit = computed(() => !!props.announcement)
const today = new Date().toISOString().slice(0, 10)

let rowKey = 0
const nextKey = () => ++rowKey

function emptyPerson() {
  return { key: nextKey(), id: null, last_name: '', first_name: '', job_description: '', id_card_number: '', id_card_issued_at: '', match: null }
}

function emptyVehicle() {
  return { key: nextKey(), id: null, description: '', registration: '', match: null }
}

const a = props.announcement

const form = useForm({
  external_company_id: a?.external_company_id ?? props.defaultCompanyId ?? '',
  form_number: a?.form_number ?? '',
  form_date: a?.form_date ?? today,
  service: a?.service ?? '',
  service_type_contract: a?.service_type_contract ?? '',
  valid_from: a?.valid_from ?? today,
  valid_to: a?.valid_to ?? '',
  persons: a?.persons?.length
    ? a.persons.map((p) => ({ ...emptyPerson(), ...p, job_description: p.job_description ?? '', id_card_issued_at: p.id_card_issued_at ?? '' }))
    : [emptyPerson(), emptyPerson(), emptyPerson()],
  vehicles: a?.vehicles?.length
    ? a.vehicles.map((v) => ({ ...emptyVehicle(), ...v, description: v.description ?? '' }))
    : [emptyVehicle()],
  scan: null,
  remove_scan: false,
})

const selectedCompany = computed(() => props.companies.find((c) => Number(c.id) === Number(form.external_company_id)))

function addPerson() {
  form.persons.push(emptyPerson())
}

function removePerson(index) {
  form.persons.splice(index, 1)
  if (form.persons.length === 0) addPerson()
}

function addVehicle() {
  form.vehicles.push(emptyVehicle())
}

function removeVehicle(index) {
  form.vehicles.splice(index, 1)
  if (form.vehicles.length === 0) addVehicle()
}

// ── Provjera postojećeg lica / vozila ──
function normalizeIdCard(value) {
  return String(value ?? '').replace(/\s+/g, '').toUpperCase()
}

function normalizeRegistration(value) {
  return String(value ?? '').replace(/[\s\-–]+/g, '').toUpperCase()
}

async function checkPerson(row) {
  const idCard = normalizeIdCard(row.id_card_number)
  row.match = null
  if (!idCard) {
    row.id = null
    return
  }

  try {
    const { data } = await axios.get(route('treca-lica.provjera.lice'), { params: { broj_lk: idCard } })
    const person = data?.person
    if (!person) {
      row.id = null
      return
    }
    if (row.id === person.id
      && row.last_name === person.last_name
      && row.first_name === person.first_name) {
      return
    }
    row.match = person
  } catch {
    // Provjera nije kritična; server svakako ne pravi duplikat.
  }
}

function useExistingPerson(row) {
  const p = row.match
  if (!p) return
  row.id = p.id
  row.last_name = p.last_name ?? ''
  row.first_name = p.first_name ?? ''
  row.job_description = row.job_description || p.job_description || ''
  row.id_card_number = p.id_card_number ?? row.id_card_number
  row.id_card_issued_at = row.id_card_issued_at || p.id_card_issued_at || ''
  row.match = null
}

async function checkVehicle(row) {
  const reg = normalizeRegistration(row.registration)
  row.match = null
  if (!reg) {
    row.id = null
    return
  }

  try {
    const { data } = await axios.get(route('treca-lica.provjera.vozilo'), { params: { tablica: reg } })
    const vehicle = data?.vehicle
    if (!vehicle) {
      row.id = null
      return
    }
    if (row.id === vehicle.id) return
    row.match = vehicle
  } catch {
    // Provjera nije kritična.
  }
}

function useExistingVehicle(row) {
  const v = row.match
  if (!v) return
  row.id = v.id
  row.registration = v.registration ?? row.registration
  row.description = row.description || v.description || ''
  row.match = null
}

function otherCompany(match) {
  return match && form.external_company_id && Number(match.company_id) !== Number(form.external_company_id)
}

// ── Sken ──
const scanInput = ref(null)

function onScanChange(event) {
  form.scan = event.target.files?.[0] ?? null
  if (form.scan) form.remove_scan = false
}

// ── Greške po redovima ──
function rowError(prefix, index, field) {
  return form.errors[`${prefix}.${index}.${field}`]
}

const rowErrorList = computed(() => Object.entries(form.errors)
  .filter(([key]) => key.startsWith('persons.') || key.startsWith('vehicles.'))
  .map(([, message]) => message))

function submit() {
  const payload = (data) => ({
    ...data,
    persons: data.persons.map(({ id, last_name, first_name, job_description, id_card_number, id_card_issued_at }) => ({
      id, last_name, first_name, job_description, id_card_number, id_card_issued_at,
    })),
    vehicles: data.vehicles.map(({ id, description, registration }) => ({ id, description, registration })),
    remove_scan: data.remove_scan ? 1 : 0,
    ...(isEdit.value ? { _method: 'put' } : {}),
  })

  const options = {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      form.scan = null
      form.remove_scan = false
      if (scanInput.value) scanInput.value.value = ''
    },
  }

  const url = isEdit.value
    ? route('treca-lica.najave.update', props.announcement.id)
    : route('treca-lica.najave.store')

  form.transform(payload).post(url, options)
}

function destroy() {
  if (!isEdit.value) return
  if (!window.confirm('Obrisati ovu najavu? Lica i vozila ostaju u registru.')) return
  router.delete(route('treca-lica.najave.destroy', props.announcement.id))
}

const cell = 'w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-sm focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-200'
const headerInput = 'rounded-md border-0 border-b border-dashed border-slate-400 bg-transparent px-1 py-1 text-sm font-medium text-slate-900 focus:border-cyan-500 focus:outline-none focus:ring-0'
</script>

<template>
  <AppLayout :title="isEdit ? 'Najava — izmjena' : 'Nova najava'">
    <Head :title="isEdit ? 'Najava — izmjena' : 'Nova najava'" />
    <PpzNav />

    <div class="mx-auto max-w-5xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <div v-if="$page.props.flash?.success" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ $page.props.flash.success }}
      </div>

      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <Link :href="route('treca-lica.najave.index')" class="text-sm text-slate-500 hover:text-slate-800">← Najave</Link>
          <span
            v-if="isEdit"
            class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1"
            :class="statusClass(announcement.status)"
          >{{ statusLabels[announcement.status] }}</span>
        </div>
        <p v-if="isEdit && announcement.created_by" class="text-xs text-slate-500">
          Unio: {{ announcement.created_by }}, {{ announcement.created_at }}
        </p>
      </div>

      <form class="rounded-sm border border-slate-300 bg-white shadow-sm" @submit.prevent="submit">
        <!-- ZAGLAVLJE OBRASCA -->
        <div class="grid border-b border-slate-300 sm:grid-cols-[1fr_auto]">
          <div class="flex items-center border-b border-slate-300 px-5 py-3 sm:border-b-0 sm:border-r">
            <p class="text-sm font-semibold tracking-wide text-slate-900">"POBJEDA RUDET" d.d. Goražde</p>
          </div>
          <div class="space-y-1 px-5 py-3 text-sm">
            <p class="font-semibold text-slate-900">Obrazac br. 8.4.01.5</p>
            <label class="flex items-center gap-2">
              <span class="w-14 text-slate-600">Broj:</span>
              <input v-model="form.form_number" type="text" :class="headerInput" class="w-36" />
            </label>
            <label class="flex items-center gap-2">
              <span class="w-14 text-slate-600">Datum:</span>
              <input v-model="form.form_date" type="date" required :class="headerInput" class="w-36" />
            </label>
            <p v-if="form.errors.form_number" class="text-xs text-rose-600">{{ form.errors.form_number }}</p>
            <p v-if="form.errors.form_date" class="text-xs text-rose-600">{{ form.errors.form_date }}</p>
          </div>
        </div>

        <div class="space-y-3 border-b border-slate-300 px-5 py-4 text-sm leading-8 text-slate-800">
          <p>
            <span class="font-semibold">PREDMET:</span> Obavijest o ulasku radnika i vozila firme
            <select v-model="form.external_company_id" required :class="headerInput" class="min-w-[14rem]">
              <option value="" disabled>— odaberite firmu —</option>
              <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}{{ c.active ? '' : ' (neaktivna)' }}</option>
            </select>
            , za uslugu
            <input v-model="form.service" type="text" required :class="headerInput" class="min-w-[16rem]" placeholder="npr. servis kotlovnice" />
          </p>
          <p v-if="form.errors.external_company_id" class="text-xs leading-4 text-rose-600">{{ form.errors.external_company_id }}</p>
          <p v-if="form.errors.service" class="text-xs leading-4 text-rose-600">{{ form.errors.service }}</p>
          <p v-if="companies.length === 0" class="text-xs leading-4 text-amber-700">
            Nema aktivnih firmi. Prvo dodajte firmu u
            <Link :href="route('treca-lica.firme.index')" class="underline">registru firmi</Link>.
          </p>

          <p>Investitor: "POBJEDA RUDET" d.d. Goražde</p>

          <p>
            Vrsta usluge i broj ugovora/narudžbe:
            <input v-model="form.service_type_contract" type="text" :class="headerInput" class="min-w-[18rem]" />
          </p>
          <p v-if="form.errors.service_type_contract" class="text-xs leading-4 text-rose-600">{{ form.errors.service_type_contract }}</p>

          <p>
            <span class="font-semibold">PERIOD VAŽENJA:</span>
            od <input v-model="form.valid_from" type="date" required :class="headerInput" />
            do <input v-model="form.valid_to" type="date" required :min="form.valid_from" :class="headerInput" />
          </p>
          <p v-if="form.errors.valid_from" class="text-xs leading-4 text-rose-600">{{ form.errors.valid_from }}</p>
          <p v-if="form.errors.valid_to" class="text-xs leading-4 text-rose-600">{{ form.errors.valid_to }}</p>
        </div>

        <!-- SPISAK RADNIKA -->
        <div class="border-b border-slate-300 px-5 py-4">
          <h2 class="mb-3 text-center text-sm font-bold tracking-wide text-slate-900">SPISAK RADNIKA</h2>
          <p v-if="form.errors.persons" class="mb-2 text-xs text-rose-600">{{ form.errors.persons }}</p>
          <div class="overflow-x-auto">
            <table class="min-w-full border border-slate-300 text-sm">
              <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th class="w-12 border border-slate-300 px-2 py-2">Red. br.</th>
                  <th class="border border-slate-300 px-2 py-2">Prezime i ime</th>
                  <th class="border border-slate-300 px-2 py-2">Opis radnog mjesta</th>
                  <th class="border border-slate-300 px-2 py-2">Broj L.K.</th>
                  <th class="border border-slate-300 px-2 py-2">Mjesto izdavanja</th>
                  <th class="w-10 border border-slate-300 px-2 py-2"></th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, i) in form.persons" :key="row.key">
                  <tr class="align-top">
                    <td class="border border-slate-300 px-2 py-2 text-center text-slate-600">{{ i + 1 }}.</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <div class="flex gap-1">
                        <input v-model="row.last_name" type="text" placeholder="Prezime" :class="cell" />
                        <input v-model="row.first_name" type="text" placeholder="Ime" :class="cell" />
                      </div>
                      <Link
                        v-if="isEdit && row.id"
                        :href="route('treca-lica.lica.show', row.id)"
                        class="mt-1 inline-block text-xs text-cyan-700 hover:underline"
                      >kartica lica →</Link>
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <input v-model="row.job_description" type="text" :class="cell" />
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <input v-model="row.id_card_number" type="text" :class="cell" class="uppercase" @blur="checkPerson(row)" />
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <input v-model="row.id_card_issued_at" type="text" :class="cell" />
                    </td>
                    <td class="border border-slate-300 px-1 py-1.5 text-center">
                      <button type="button" class="rounded p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Ukloni red" @click="removePerson(i)">✕</button>
                    </td>
                  </tr>
                  <tr v-if="row.match">
                    <td colspan="6" class="border border-slate-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                      Lice s brojem LK <strong>{{ row.match.id_card_number }}</strong> već postoji:
                      <strong>{{ row.match.last_name }} {{ row.match.first_name }}</strong>
                      <span v-if="row.match.company">({{ row.match.company }})</span>.
                      <span v-if="otherCompany(row.match)" class="font-semibold"> Lice je trenutno vezano za drugu firmu i biće prebačeno na odabranu.</span>
                      <button type="button" class="ml-2 rounded-md bg-amber-600 px-2 py-0.5 font-semibold text-white hover:bg-amber-700" @click="useExistingPerson(row)">
                        Koristi postojeće lice
                      </button>
                      <span class="ml-2 text-amber-700">Ako sačuvate bez ovoga, postojeće lice se ažurira podacima iz reda (bez duplikata).</span>
                    </td>
                  </tr>
                  <tr v-if="rowError('persons', i, 'last_name') || rowError('persons', i, 'first_name') || rowError('persons', i, 'id_card_number')">
                    <td colspan="6" class="border border-slate-300 px-3 py-1 text-xs text-rose-600">
                      {{ [rowError('persons', i, 'last_name'), rowError('persons', i, 'first_name'), rowError('persons', i, 'id_card_number')].filter(Boolean).join(' ') }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <button type="button" class="mt-2 text-sm font-medium text-cyan-700 hover:underline" @click="addPerson">+ Dodaj radnika</button>
        </div>

        <!-- SPISAK VOZILA FIRME -->
        <div class="border-b border-slate-300 px-5 py-4">
          <h2 class="mb-3 text-center text-sm font-bold tracking-wide text-slate-900">SPISAK VOZILA FIRME</h2>
          <div class="overflow-x-auto">
            <table class="min-w-full border border-slate-300 text-sm">
              <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                  <th class="w-12 border border-slate-300 px-2 py-2">Red. broj</th>
                  <th class="border border-slate-300 px-2 py-2">Opis vozila</th>
                  <th class="border border-slate-300 px-2 py-2">Registarska oznaka tablice</th>
                  <th class="w-10 border border-slate-300 px-2 py-2"></th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, i) in form.vehicles" :key="row.key">
                  <tr class="align-top">
                    <td class="border border-slate-300 px-2 py-2 text-center text-slate-600">{{ i + 1 }}.</td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <input v-model="row.description" type="text" placeholder="npr. teretno vozilo MAN" :class="cell" />
                    </td>
                    <td class="border border-slate-300 px-2 py-1.5">
                      <input v-model="row.registration" type="text" :class="cell" class="uppercase" @blur="checkVehicle(row)" />
                    </td>
                    <td class="border border-slate-300 px-1 py-1.5 text-center">
                      <button type="button" class="rounded p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Ukloni red" @click="removeVehicle(i)">✕</button>
                    </td>
                  </tr>
                  <tr v-if="row.match">
                    <td colspan="4" class="border border-slate-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                      Vozilo <strong>{{ row.match.registration }}</strong> već postoji
                      <span v-if="row.match.description">({{ row.match.description }}</span><span v-if="row.match.company">{{ row.match.description ? ', ' : ' (' }}{{ row.match.company }})</span><span v-else-if="row.match.description">)</span>.
                      <span v-if="otherCompany(row.match)" class="font-semibold"> Vozilo je trenutno vezano za drugu firmu i biće prebačeno na odabranu.</span>
                      <button type="button" class="ml-2 rounded-md bg-amber-600 px-2 py-0.5 font-semibold text-white hover:bg-amber-700" @click="useExistingVehicle(row)">
                        Koristi postojeće vozilo
                      </button>
                    </td>
                  </tr>
                  <tr v-if="rowError('vehicles', i, 'registration') || rowError('vehicles', i, 'registration_normalized') || rowError('vehicles', i, 'description')">
                    <td colspan="4" class="border border-slate-300 px-3 py-1 text-xs text-rose-600">
                      {{ [rowError('vehicles', i, 'registration'), rowError('vehicles', i, 'registration_normalized'), rowError('vehicles', i, 'description')].filter(Boolean).join(' ') }}
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <button type="button" class="mt-2 text-sm font-medium text-cyan-700 hover:underline" @click="addVehicle">+ Dodaj vozilo</button>
        </div>

        <div class="flex flex-col gap-1 border-b border-slate-300 px-5 py-3 text-sm text-slate-700">
          <p>Za (firmu): <span class="font-medium text-slate-900">{{ selectedCompany?.name ?? '________________' }}</span></p>
        </div>

        <!-- SKEN -->
        <div class="border-b border-slate-300 px-5 py-4 text-sm">
          <p class="mb-2 font-semibold text-slate-900">Sken popunjenog obrasca <span class="font-normal text-slate-500">(opcionalno, PDF/JPG/PNG, do 10 MB)</span></p>
          <div v-if="isEdit && announcement.has_scan" class="mb-2 flex flex-wrap items-center gap-3">
            <a :href="route('treca-lica.najave.sken', announcement.id)" target="_blank" class="font-medium text-cyan-700 hover:underline">Otvori priloženi sken</a>
            <label class="flex items-center gap-2 text-slate-600">
              <input v-model="form.remove_scan" type="checkbox" :disabled="!!form.scan" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500" />
              Ukloni sken
            </label>
          </div>
          <input ref="scanInput" type="file" accept=".pdf,.jpg,.jpeg,.png" class="text-sm" @change="onScanChange" />
          <p v-if="isEdit && announcement.has_scan && form.scan" class="mt-1 text-xs text-slate-500">Novi sken zamjenjuje postojeći.</p>
          <p v-if="form.errors.scan" class="mt-1 text-xs text-rose-600">{{ form.errors.scan }}</p>
          <div v-if="form.progress" class="mt-2 h-1.5 w-48 overflow-hidden rounded bg-slate-100">
            <div class="h-full bg-cyan-500" :style="{ width: form.progress.percentage + '%' }"></div>
          </div>
        </div>

        <div v-if="form.hasErrors" class="border-b border-slate-300 bg-rose-50 px-5 py-3 text-sm text-rose-700">
          Obrazac nije sačuvan. Provjerite označena polja.
          <ul v-if="rowErrorList.length" class="mt-1 list-disc pl-5 text-xs">
            <li v-for="(msg, i) in rowErrorList" :key="i">{{ msg }}</li>
          </ul>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
          <button
            v-if="isEdit"
            type="button"
            class="rounded-xl px-4 py-2 text-sm font-medium text-rose-600 hover:bg-rose-50"
            @click="destroy"
          >Obriši najavu</button>
          <span v-else></span>
          <div class="flex gap-2">
            <Link :href="route('treca-lica.najave.index')" class="rounded-xl px-4 py-2 text-sm text-slate-600 hover:bg-slate-100">Odustani</Link>
            <button
              type="submit"
              class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white shadow hover:bg-slate-800 disabled:opacity-60"
              :disabled="form.processing"
            >Sačuvaj najavu</button>
          </div>
        </div>
      </form>
    </div>
  </AppLayout>
</template>
