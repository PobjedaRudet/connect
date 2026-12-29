<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  title: { type: String, required: true },
  assessment: { type: Object, required: true },
  groups: { type: Array, default: () => [] },
  prepared: { type: Object, required: true },
  approved: { type: Object, required: true },
  can_approve: { type: Boolean, default: false },
  can_revert: { type: Boolean, default: false },
})

const ratingClass = {
  NR: 'bg-slate-200 text-slate-700 ring-slate-300',
  SR: 'bg-yellow-100 text-yellow-900 ring-yellow-300',
  VR: 'bg-orange-100 text-orange-900 ring-orange-300',
  VVR: 'bg-red-100 text-red-800 ring-red-300',
}

function approve() {
  if (!confirm('Odobriti ovu procjenu?')) {
    return
  }

  router.post(route('rizici.odobri', props.assessment.id))
}

function revert() {
  if (!confirm('Vratiti procjenu u nacrt?')) {
    return
  }

  router.post(route('rizici.vrati', props.assessment.id))
}
</script>

<template>
  <AppLayout title="Procjena rizika">
    <Head :title="`Obrazac ${assessment.year}`" />
    <RiziciNav />

    <div class="mx-auto max-w-7xl px-4 pb-12 sm:px-6 lg:px-8">
      <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <Link
          :href="route('rizici.show', assessment.id)"
          class="text-sm font-semibold text-slate-600 hover:text-slate-900"
        >
          Nazad na godinu
        </Link>
        <div class="flex flex-wrap gap-3">
          <a
            :href="route('rizici.obrazac.docx', assessment.id)"
            :download="`Obrazac-6.1.01.2-rizici-${assessment.year}.docx`"
            class="rounded-xl px-5 py-2.5 text-sm font-semibold text-slate-800 ring-1 ring-slate-300 transition hover:bg-slate-50"
          >
            Preuzmi Word
          </a>
          <button
            v-if="can_approve"
            type="button"
            class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-slate-900/20 transition hover:bg-slate-800"
            @click="approve"
          >
            Odobri
          </button>
          <button
            v-if="can_revert"
            type="button"
            class="rounded-xl px-5 py-2.5 text-sm font-semibold text-slate-800 ring-1 ring-slate-300 transition hover:bg-slate-50"
            @click="revert"
          >
            Vrati u nacrt
          </button>
        </div>
      </div>

      <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl">
        <header class="border-b border-slate-200 px-6 py-8 sm:px-8">
          <p class="text-xs uppercase tracking-[0.22em] text-slate-500">Obrazac 6.1.01.2</p>
          <h1 class="mt-3 text-xl font-bold leading-snug text-slate-900 sm:text-2xl">{{ title }}</h1>
          <p class="mt-3 text-sm text-slate-600">{{ assessment.status_label }}</p>
        </header>

        <div class="overflow-x-auto">
          <table class="min-w-[72rem] w-full border-collapse text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-3 py-3 font-semibold">R.br.</th>
                <th class="px-3 py-3 font-semibold">Standard</th>
                <th class="px-3 py-3 font-semibold">Odjel</th>
                <th class="px-3 py-3 font-semibold">Proces</th>
                <th class="px-3 py-3 font-semibold">Mogući rizik</th>
                <th class="px-3 py-3 font-semibold">V</th>
                <th class="px-3 py-3 font-semibold">U</th>
                <th class="px-3 py-3 font-semibold">Ocjena</th>
                <th class="px-3 py-3 font-semibold">Utvrđena prilika</th>
                <th class="px-3 py-3 font-semibold">Planirane mjere</th>
                <th class="px-3 py-3 font-semibold">Odgovorna funkcija</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="group in groups" :key="group.standard">
                <tr class="border-t border-slate-200 bg-slate-100">
                  <td colspan="11" class="px-3 py-2 text-sm font-semibold text-slate-900">{{ group.standard }}</td>
                </tr>
                <tr v-if="group.rows.length === 0" class="border-t border-slate-100">
                  <td colspan="11" class="px-3 py-3 text-sm text-slate-500">Nema zapisa.</td>
                </tr>
                <tr v-for="row in group.rows" :key="row.number" class="border-t border-slate-100 align-top">
                  <td class="px-3 py-3 font-semibold text-slate-900">{{ row.number }}</td>
                  <td class="whitespace-nowrap px-3 py-3 text-slate-700">{{ row.standard }}</td>
                  <td class="whitespace-nowrap px-3 py-3 text-slate-700">{{ row.department }}</td>
                  <td class="px-3 py-3 text-slate-800">{{ row.process }}</td>
                  <td class="max-w-xs px-3 py-3 text-slate-700">{{ row.risk }}</td>
                  <td class="px-3 py-3 text-slate-900">{{ row.probability }}</td>
                  <td class="px-3 py-3 text-slate-900">{{ row.impact }}</td>
                  <td class="px-3 py-3">
                    <span
                      class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ring-1"
                      :class="ratingClass[row.rating] || 'bg-slate-100 text-slate-700 ring-slate-200'"
                    >
                      {{ row.rating }}
                    </span>
                  </td>
                  <td class="max-w-xs px-3 py-3 text-slate-700">{{ row.opportunity }}</td>
                  <td class="max-w-xs px-3 py-3 text-slate-700">{{ row.planned_measures }}</td>
                  <td class="px-3 py-3 text-slate-700">{{ row.responsible_function }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <footer class="grid gap-6 border-t border-slate-200 px-6 py-6 sm:grid-cols-2 sm:px-8">
          <section>
            <h2 class="text-xs font-medium uppercase tracking-wide text-slate-500">Izradio</h2>
            <p class="mt-2 font-semibold text-slate-900">{{ prepared.name || '—' }}</p>
            <p v-if="prepared.funkcija" class="text-sm text-slate-700">{{ prepared.funkcija }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ prepared.at || '—' }}</p>
          </section>
          <section>
            <h2 class="text-xs font-medium uppercase tracking-wide text-slate-500">Odobrio</h2>
            <p class="mt-2 font-semibold text-slate-900">{{ approved.name || '—' }}</p>
            <p v-if="approved.funkcija" class="text-sm text-slate-700">{{ approved.funkcija }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ approved.at || '—' }}</p>
          </section>
        </footer>
      </article>
    </div>
  </AppLayout>
</template>
