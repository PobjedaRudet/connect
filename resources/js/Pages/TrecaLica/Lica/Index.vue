<script setup>
import { ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'
import Pagination from '@/Components/TrecaLica/Pagination.vue'

const props = defineProps({
  persons: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
})

const search = ref(props.filters.q ?? '')
let timer = null

function onSearch() {
  clearTimeout(timer)
  timer = setTimeout(() => {
    router.get(route('treca-lica.lica.index'), { q: search.value || undefined }, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    })
  }, 300)
}
</script>

<template>
  <AppLayout title="Treća lica — lica">
    <Head title="Treća lica — lica" />
    <PpzNav />

    <div class="mx-auto max-w-6xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
          <div>
            <h1 class="text-lg font-semibold text-slate-900">Lica</h1>
            <p class="text-sm text-slate-500">Radnici eksternih firmi iz svih najava. Jedno lice = jedan broj lične karte.</p>
          </div>
          <input
            v-model="search"
            type="search"
            placeholder="Pretraga: ime, prezime, broj LK, firma…"
            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm sm:w-80 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-200"
            @input="onSearch"
          />
        </div>

        <div v-if="persons.data.length === 0" class="px-6 py-10 text-center text-sm text-slate-500">
          Nema lica{{ filters.q ? ' za zadanu pretragu' : '' }}.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-5 py-3">Prezime i ime</th>
                <th class="px-5 py-3">Firma</th>
                <th class="px-5 py-3">Opis radnog mjesta</th>
                <th class="px-5 py-3">Broj LK</th>
                <th class="px-5 py-3 text-center">Najave</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="p in persons.data" :key="p.id" class="hover:bg-cyan-50/50">
                <td class="px-5 py-3">
                  <Link :href="route('treca-lica.lica.show', p.id)" class="font-semibold text-slate-900 hover:text-cyan-700">{{ p.full_name }}</Link>
                </td>
                <td class="px-5 py-3 text-slate-700">{{ p.company || '—' }}</td>
                <td class="px-5 py-3 text-slate-700">{{ p.job_description || '—' }}</td>
                <td class="px-5 py-3 font-mono text-slate-700">{{ p.id_card_number }}</td>
                <td class="px-5 py-3 text-center font-medium">{{ p.announcements_count }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination :links="persons.links" />
      </section>
    </div>
  </AppLayout>
</template>
