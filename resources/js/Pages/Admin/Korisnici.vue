<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({
  users: { type: Array, default: () => [] },
  funkcije: { type: Array, default: () => [] },
  currentUserId: { type: Number, required: true },
})

const page = usePage()
const success = computed(() => page.props.flash?.success || '')
const query = ref('')
const mode = ref(null)
const editing = ref(null)

const emptyUser = () => ({
  name: '',
  email: '',
  funkcija: '',
  isadmin: false,
  password: '',
  password_confirmation: '',
})

const createForm = useForm(emptyUser())
const editForm = useForm(emptyUser())
const passwordForm = useForm({
  password: '',
  password_confirmation: '',
})

const filteredUsers = computed(() => {
  const term = query.value.trim().toLowerCase()
  if (!term) return props.users
  return props.users.filter((user) => {
    const funkcija = `${user.funkcija || ''} ${funkcijaOpis(user.funkcija)}`.toLowerCase()
    return [user.name, user.email, funkcija].some((value) => String(value || '').toLowerCase().includes(term))
  })
})

const adminCount = computed(() => props.users.filter((user) => user.isadmin).length)

const activeForm = computed(() => (mode.value === 'edit' ? editForm : createForm))

const funkcijaOpis = (value) => {
  if (!value) return ''
  return props.funkcije.find((item) => item.value === value)?.opis || ''
}

const funkcijaText = (value) => {
  if (!value) return 'Bez funkcije'
  const opis = funkcijaOpis(value)
  return opis ? `${value} — ${opis}` : value
}

const openCreate = () => {
  editing.value = null
  createForm.clearErrors()
  createForm.reset()
  createForm.isadmin = false
  mode.value = 'create'
}

const openEdit = (user) => {
  editing.value = user
  editForm.clearErrors()
  editForm.name = user.name
  editForm.email = user.email
  editForm.funkcija = user.funkcija || ''
  editForm.isadmin = !!user.isadmin
  mode.value = 'edit'
}

const openPassword = (user) => {
  editing.value = user
  passwordForm.clearErrors()
  passwordForm.reset()
  mode.value = 'password'
}

const close = () => {
  mode.value = null
  editing.value = null
}

const submitCreate = () => {
  createForm.post(route('admin.korisnici.store'), {
    preserveScroll: true,
    onSuccess: () => {
      createForm.reset()
      close()
    },
  })
}

const submitEdit = () => {
  editForm.put(route('admin.korisnici.update', editing.value.id), {
    preserveScroll: true,
    onSuccess: close,
  })
}

const submitPassword = () => {
  passwordForm.put(route('admin.korisnici.lozinka', editing.value.id), {
    preserveScroll: true,
    onSuccess: () => {
      passwordForm.reset()
      close()
    },
  })
}
</script>

<template>
  <AppLayout title="Korisnici">
    <Head title="Korisnici" />

    <div class="max-w-6xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
      <div class="mb-6">
        <div class="text-sm text-gray-500 mb-1">
          <Link :href="route('admin.dashboard')" class="text-indigo-600 hover:text-indigo-800">Admin</Link>
          <span class="mx-1">/</span>
          <span>Korisnici</span>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
          <div>
            <h1 class="text-2xl font-semibold text-gray-800">Korisnici</h1>
            <p class="text-sm text-gray-500 mt-1">
              {{ users.length }} naloga, {{ adminCount }} sa admin pristupom.
            </p>
          </div>
          <button
            type="button"
            class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700"
            @click="openCreate"
          >
            Novi korisnik
          </button>
        </div>
      </div>

      <div v-if="success" class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ success }}
      </div>

      <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
        <div class="p-4 border-b border-gray-100">
          <label class="block text-xs font-medium text-gray-600 mb-1" for="korisnik-pretraga">Pretraga</label>
          <input
            id="korisnik-pretraga"
            v-model="query"
            type="search"
            placeholder="Ime, email ili funkcija"
            class="w-full sm:max-w-sm border-gray-300 rounded-md shadow-sm text-sm"
          />
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
              <tr>
                <th class="px-4 py-3">Korisnik</th>
                <th class="px-4 py-3">Funkcija</th>
                <th class="px-4 py-3">Pristup</th>
                <th class="px-4 py-3 text-right">Akcije</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-if="filteredUsers.length === 0">
                <td colspan="4" class="px-4 py-8 text-center text-gray-500">Nema korisnika za ovu pretragu.</td>
              </tr>
              <tr v-for="user in filteredUsers" :key="user.id" class="align-top">
                <td class="px-4 py-3">
                  <div class="font-medium text-gray-800">
                    {{ user.name }}
                    <span v-if="user.id === currentUserId" class="ml-1 text-xs font-normal text-indigo-600">vi</span>
                  </div>
                  <div class="text-gray-500">{{ user.email }}</div>
                </td>
                <td class="px-4 py-3 text-gray-700">{{ funkcijaText(user.funkcija) }}</td>
                <td class="px-4 py-3">
                  <span
                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                    :class="user.isadmin ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-600'"
                  >
                    {{ user.isadmin ? 'Admin' : 'Korisnik' }}
                  </span>
                </td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                  <button type="button" class="text-indigo-600 hover:text-indigo-800 font-medium" @click="openEdit(user)">
                    Uredi
                  </button>
                  <button type="button" class="ml-3 text-gray-600 hover:text-gray-900 font-medium" @click="openPassword(user)">
                    Lozinka
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div v-if="mode" class="fixed inset-0 z-40 flex items-center justify-center p-4">
      <button type="button" class="absolute inset-0 bg-gray-900/40" aria-label="Zatvori" @click="close" />

      <form
        v-if="mode === 'password'"
        class="relative w-full max-w-md bg-white rounded-xl shadow-xl border border-gray-200 p-5"
        @submit.prevent="submitPassword"
      >
        <h2 class="text-lg font-semibold text-gray-800">Nova lozinka</h2>
        <p class="text-sm text-gray-500 mt-1">{{ editing.name }} · {{ editing.email }}</p>

        <div class="mt-4">
          <label class="block text-sm font-medium text-gray-700" for="new-password">Lozinka</label>
          <input id="new-password" v-model="passwordForm.password" type="password" autocomplete="new-password" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
          <p v-if="passwordForm.errors.password" class="mt-1 text-sm text-red-600">{{ passwordForm.errors.password }}</p>
        </div>
        <div class="mt-3">
          <label class="block text-sm font-medium text-gray-700" for="new-password-confirmation">Potvrda lozinke</label>
          <input id="new-password-confirmation" v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
        </div>
        <p class="mt-2 text-xs text-gray-500">Najmanje 8 znakova. Korisnik se odjavljuje sa ostalih uređaja.</p>

        <div class="mt-5 flex justify-end gap-2">
          <button type="button" class="px-3 py-2 text-sm text-gray-700" @click="close">Otkaži</button>
          <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700 disabled:opacity-60" :disabled="passwordForm.processing">
            Sačuvaj lozinku
          </button>
        </div>
      </form>

      <form
        v-else
        class="relative w-full max-w-lg bg-white rounded-xl shadow-xl border border-gray-200 p-5"
        @submit.prevent="mode === 'edit' ? submitEdit() : submitCreate()"
      >
        <h2 class="text-lg font-semibold text-gray-800">{{ mode === 'edit' ? 'Uredi korisnika' : 'Novi korisnik' }}</h2>

        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-gray-700" for="user-name">Ime i prezime</label>
            <input id="user-name" v-model="activeForm.name" type="text" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
            <p v-if="activeForm.errors.name" class="mt-1 text-sm text-red-600">{{ activeForm.errors.name }}</p>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-gray-700" for="user-email">Email</label>
            <input id="user-email" v-model="activeForm.email" type="email" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
            <p v-if="activeForm.errors.email" class="mt-1 text-sm text-red-600">{{ activeForm.errors.email }}</p>
          </div>
          <div class="sm:col-span-2">
            <label class="block text-sm font-medium text-gray-700" for="user-funkcija">Funkcija</label>
            <select id="user-funkcija" v-model="activeForm.funkcija" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm">
              <option value="">Bez funkcije</option>
              <option v-for="item in funkcije" :key="item.value" :value="item.value">
                {{ item.opis ? `${item.value} — ${item.opis}` : item.value }}
              </option>
            </select>
            <p v-if="activeForm.errors.funkcija" class="mt-1 text-sm text-red-600">{{ activeForm.errors.funkcija }}</p>
            <p class="mt-1 text-xs text-gray-500">Funkcija određuje koje module korisnik vidi.</p>
          </div>
          <label class="sm:col-span-2 flex items-start gap-2 text-sm text-gray-700">
            <input v-model="activeForm.isadmin" type="checkbox" class="mt-1 rounded border-gray-300 text-indigo-600" :disabled="mode === 'edit' && editing?.id === currentUserId" />
            <span>
              Admin pristup
              <span class="block text-xs text-gray-500">Otvara admin panel. Sopstveni admin status se ne može ugasiti.</span>
            </span>
          </label>
          <p v-if="activeForm.errors.isadmin" class="sm:col-span-2 text-sm text-red-600">{{ activeForm.errors.isadmin }}</p>

          <template v-if="mode === 'create'">
            <div>
              <label class="block text-sm font-medium text-gray-700" for="user-password">Lozinka</label>
              <input id="user-password" v-model="createForm.password" type="password" autocomplete="new-password" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
              <p v-if="createForm.errors.password" class="mt-1 text-sm text-red-600">{{ createForm.errors.password }}</p>
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700" for="user-password-confirmation">Potvrda</label>
              <input id="user-password-confirmation" v-model="createForm.password_confirmation" type="password" autocomplete="new-password" class="mt-1 w-full border-gray-300 rounded-md shadow-sm text-sm" />
            </div>
          </template>
        </div>

        <div class="mt-5 flex justify-end gap-2">
          <button type="button" class="px-3 py-2 text-sm text-gray-700" @click="close">Otkaži</button>
          <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-md hover:bg-indigo-700 disabled:opacity-60" :disabled="activeForm.processing">
            {{ mode === 'edit' ? 'Sačuvaj' : 'Kreiraj korisnika' }}
          </button>
        </div>
      </form>
    </div>
  </AppLayout>
</template>
