<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  assessment: { type: Object, required: true },
  department: { type: Object, required: true },
  items: { type: Array, default: () => [] },
  // Imena ruta: iste stranice služe "Procjeni rizika" i "Unosu za odjel".
  routes: {
    type: Object,
    default: () => ({ odjel: 'rizici.odjel', create: 'rizici.items.create', edit: 'rizici.items.edit', destroy: 'rizici.items.destroy' }),
  },
  back: { type: Object, default: null },
  can_write: { type: Boolean, default: false },
})

const ratingClass = {
  NR: 'bg-slate-200 text-slate-700 ring-slate-300',
  SR: 'bg-yellow-100 text-yellow-900 ring-yellow-300',
  VR: 'bg-orange-100 text-orange-900 ring-orange-300',
  VVR: 'bg-red-100 text-red-800 ring-red-300',
}

function destroyItem(item) {
  if (!confirm('Obrisati ovaj rizik?')) {
    return
  }

  router.delete(route(props.routes.destroy, [props.assessment.id, props.department.id, item.id]))
}
</script>

<template>
  <AppLayout title="Procjena rizika">
    <Head :title="`Rizici ${assessment.year} — ${department.name}`" />
    <RiziciNav />

    <div class="mx-auto max-w-7xl px-4 pb-10 sm:px-6 lg:px-8">
      <header class="mb-4 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2 shadow-sm sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-3">
          <Link v-if="back" :href="back.url" class="text-xs font-semibold text-slate-500 hover:text-rose-700">&larr; {{ back.label }}</Link>
          <h1 class="text-lg font-semibold text-slate-900">{{ department.name }}</h1>
          <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-700 ring-1 ring-slate-200">
            {{ assessment.status_label }}
          </span>
          <span class="text-xs text-slate-500">{{ items.length }} rizika</span>
        </div>
        <Link
          v-if="can_write"
          :href="route(routes.create, [assessment.id, department.id])"
          class="w-fit rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700"
        >
          + Novi rizik
        </Link>
        <p v-else class="text-xs text-slate-500">{{ assessment.editable ? 'Imate pravo samo na pregled ovog odjela.' : 'Godina je zaključana.' }}</p>
      </header>

      <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div v-if="items.length === 0" class="px-4 py-6 text-center text-sm text-slate-500">
          Nema rizika za ovaj odjel.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-3 py-2 font-semibold">Proces</th>
                <th class="px-3 py-2 font-semibold">Standard</th>
                <th class="px-3 py-2 font-semibold">Opis</th>
                <th class="px-3 py-2 font-semibold">V</th>
                <th class="px-3 py-2 font-semibold">U</th>
                <th class="px-3 py-2 font-semibold">Ocjena</th>
                <th class="px-3 py-2 font-semibold">Prilika</th>
                <th class="px-3 py-2 font-semibold">Odgovorna funkcija</th>
                <th v-if="can_write" class="px-3 py-2 font-semibold">Akcije</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="item in items" :key="item.id" class="align-top">
                <td class="px-3 py-2 font-medium text-slate-900">{{ item.process }}</td>
                <td class="whitespace-nowrap px-3 py-2 text-slate-700">{{ item.standard }}</td>
                <td class="max-w-xs px-3 py-2 text-slate-700">
                  <p class="line-clamp-3">{{ item.risk_description }}</p>
                </td>
                <td class="px-3 py-2 text-slate-900">{{ item.probability }}</td>
                <td class="px-3 py-2 text-slate-900">{{ item.impact }}</td>
                <td class="px-3 py-2">
                  <span
                    class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-bold ring-1"
                    :class="ratingClass[item.rating] || 'bg-slate-100 text-slate-700 ring-slate-200'"
                  >
                    {{ item.rating }}
                  </span>
                </td>
                <td class="px-3 py-2 text-slate-700">{{ item.has_opportunity ? 'Da' : 'Ne' }}</td>
                <td class="px-3 py-2 text-slate-700">{{ item.responsible_function || '—' }}</td>
                <td v-if="can_write" class="whitespace-nowrap px-3 py-2">
                  <div class="flex items-center gap-3">
                    <Link
                      :href="route(routes.edit, [assessment.id, department.id, item.id])"
                      class="font-semibold text-slate-900 hover:text-rose-700"
                    >
                      Izmijeni
                    </Link>
                    <button
                      type="button"
                      class="font-semibold text-rose-700 hover:text-rose-900"
                      @click="destroyItem(item)"
                    >
                      Obriši
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </AppLayout>
</template>
