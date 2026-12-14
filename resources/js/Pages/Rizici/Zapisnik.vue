<script setup>
import { computed } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import RiziciNav from '@/Components/RiziciNav.vue'

const props = defineProps({
  assessment: { type: Object, required: true },
  department: { type: Object, required: true },
  item: { type: Object, default: null },
  standards: { type: Array, default: () => [] },
  processes: { type: Array, default: () => [] },
  matrix: { type: Object, required: true },
  conclusions: { type: Object, default: () => ({}) },
  izradio: { type: Object, required: true },
  routes: {
    type: Object,
    default: () => ({ odjel: 'rizici.odjel', store: 'rizici.items.store', update: 'rizici.items.update' }),
  },
})

const form = useForm({
  department_id: props.department.id,
  standard: props.item?.standard ?? '',
  process: props.item?.process ?? '',
  risk_description: props.item?.risk_description ?? '',
  probability: props.item?.probability ?? null,
  impact: props.item?.impact ?? null,
  has_opportunity: props.item?.has_opportunity ?? false,
  opportunity_action: props.item?.opportunity_action ?? '',
  planned_measures: props.item?.planned_measures ?? '',
  responsible_function: props.item?.responsible_function ?? '',
})

const ratingClass = {
  NR: 'bg-slate-200 text-slate-800',
  SR: 'bg-yellow-300 text-yellow-950',
  VR: 'bg-orange-400 text-orange-950',
  VVR: 'bg-red-600 text-white',
}

function levels(map, direction) {
  return Object.keys(map ?? {})
    .map((key) => ({ value: Number(key), label: map[key] }))
    .filter((level) => Number.isInteger(level.value))
    .sort((a, b) => (direction === 'desc' ? b.value - a.value : a.value - b.value))
}

const probabilityLevels = computed(() => levels(props.matrix?.probabilities, 'asc'))
const matrixRows = computed(() => levels(props.matrix?.probabilities, 'desc'))
const impactLevels = computed(() => levels(props.matrix?.impacts, 'asc'))

function ratingAt(probability, impact) {
  const ratings = props.matrix?.ratings ?? {}
  const row = ratings[probability] ?? ratings[String(probability)]
  if (!row) {
    return ''
  }

  return row[impact] ?? row[String(impact)] ?? ''
}

const selectedRating = computed(() => {
  if (!form.probability || !form.impact) {
    return ''
  }

  return ratingAt(form.probability, form.impact)
})

const selectedConclusion = computed(() => {
  if (!selectedRating.value) {
    return ''
  }

  return props.conclusions?.[selectedRating.value] ?? ''
})

function isSelected(probability, impact) {
  return Number(form.probability) === Number(probability) && Number(form.impact) === Number(impact)
}

function selectCell(probability, impact) {
  form.probability = probability
  form.impact = impact
}

function submit() {
  const params = [props.assessment.id, props.department.id]

  if (props.item) {
    form.put(route(props.routes.update, [...params, props.item.id]))
    return
  }

  form.post(route(props.routes.store, params))
}

const fieldClass = 'mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-sm text-slate-900 shadow-sm focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-200'
const labelClass = 'block text-xs font-medium uppercase tracking-wide text-slate-500'
</script>

<template>
  <AppLayout title="Procjena rizika">
    <Head :title="item ? 'Izmjena rizika' : 'Novi rizik'" />
    <RiziciNav />

    <div class="mx-auto max-w-6xl px-4 pb-8 sm:px-6 lg:px-8">
      <form class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg" @submit.prevent="submit">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 bg-slate-900 px-4 py-3 text-white sm:px-5">
          <div>
            <p class="text-xs uppercase tracking-widest text-rose-200">Zapisnik — procjena rizika</p>
            <h1 class="mt-0.5 text-lg font-semibold leading-tight">{{ item ? 'Izmjena rizika' : 'Novi rizik' }}</h1>
          </div>
          <dl class="flex flex-wrap gap-2 text-sm">
            <div class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 ring-1 ring-white/15">
              <dt class="text-slate-300">Godina</dt>
              <dd class="font-semibold">{{ assessment.year }}</dd>
            </div>
            <div class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 ring-1 ring-white/15">
              <dt class="text-slate-300">Odjel</dt>
              <dd class="font-semibold">{{ department.name }}</dd>
            </div>
          </dl>
        </header>

        <div class="space-y-4 px-4 py-4 sm:px-5">
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label for="standard" :class="labelClass">Standard</label>
              <select id="standard" v-model="form.standard" required :class="fieldClass">
                <option value="" disabled>Odaberite standard</option>
                <option v-for="standard in standards" :key="standard" :value="standard">{{ standard }}</option>
              </select>
              <p v-if="form.errors.standard" class="mt-1 text-xs text-rose-600">{{ form.errors.standard }}</p>
            </div>

            <div>
              <label for="process" :class="labelClass">Proces</label>
              <select id="process" v-model="form.process" required :class="fieldClass">
                <option value="" disabled>Odaberite proces</option>
                <option v-for="process in processes" :key="process" :value="process">{{ process }}</option>
              </select>
              <p v-if="!processes.length" class="mt-1 text-xs text-amber-700">Ovaj odjel nema dodijeljenih procesa. Dodjeljuje ih Šef službe za SZOI u Postavkama.</p>
              <p v-if="form.errors.process" class="mt-1 text-xs text-rose-600">{{ form.errors.process }}</p>
            </div>
          </div>

          <div>
            <label for="risk_description" :class="labelClass">Opis rizika</label>
            <textarea id="risk_description" v-model="form.risk_description" required rows="2" :class="fieldClass" />
            <p v-if="form.errors.risk_description" class="mt-1 text-xs text-rose-600">{{ form.errors.risk_description }}</p>
          </div>

          <div class="grid items-start gap-3 xl:grid-cols-3">
            <div class="contents xl:col-span-2 xl:grid xl:grid-cols-2 xl:gap-3">
            <fieldset class="max-xl:order-1 rounded-xl border border-slate-200 px-2.5 py-2">
              <legend class="px-1 text-xs font-semibold text-slate-700">Vjerovatnoća (V)</legend>
              <div class="space-y-0.5">
                <label
                  v-for="level in probabilityLevels"
                  :key="`v-${level.value}`"
                  class="flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-slate-50"
                  :class="Number(form.probability) === level.value ? 'bg-rose-50 ring-1 ring-rose-200' : ''"
                >
                  <input
                    v-model.number="form.probability"
                    type="radio"
                    name="probability"
                    class="text-rose-600 focus:ring-rose-400"
                    :value="level.value"
                    required
                  />
                  <span class="w-4 shrink-0 font-semibold tabular-nums text-slate-900">{{ level.value }}</span>
                  <span class="leading-tight text-slate-600">{{ level.label }}</span>
                </label>
              </div>
              <p v-if="form.errors.probability" class="mt-1 text-xs text-rose-600">{{ form.errors.probability }}</p>
            </fieldset>

            <fieldset class="max-xl:order-2 rounded-xl border border-slate-200 px-2.5 py-2">
              <legend class="px-1 text-xs font-semibold text-slate-700">Uticaj (U)</legend>
              <div class="space-y-0.5">
                <label
                  v-for="level in impactLevels"
                  :key="`u-${level.value}`"
                  class="flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-slate-50"
                  :class="Number(form.impact) === level.value ? 'bg-rose-50 ring-1 ring-rose-200' : ''"
                >
                  <input
                    v-model.number="form.impact"
                    type="radio"
                    name="impact"
                    class="text-rose-600 focus:ring-rose-400"
                    :value="level.value"
                    required
                  />
                  <span class="w-4 shrink-0 font-semibold tabular-nums text-slate-900">{{ level.value }}</span>
                  <span class="leading-tight text-slate-600">{{ level.label }}</span>
                </label>
              </div>
              <p v-if="form.errors.impact" class="mt-1 text-xs text-rose-600">{{ form.errors.impact }}</p>
            </fieldset>

            <fieldset class="max-xl:order-4 rounded-xl border border-slate-200 px-3 py-2">
              <legend class="px-1 text-xs font-semibold text-slate-700">Prilika</legend>
              <div class="flex gap-4">
                <label class="inline-flex items-center gap-1.5 text-sm text-slate-800">
                  <input v-model="form.has_opportunity" type="radio" class="text-rose-600 focus:ring-rose-400" :value="true" />
                  Da
                </label>
                <label class="inline-flex items-center gap-1.5 text-sm text-slate-800">
                  <input v-model="form.has_opportunity" type="radio" class="text-rose-600 focus:ring-rose-400" :value="false" />
                  Ne
                </label>
              </div>
              <p v-if="form.errors.has_opportunity" class="mt-1 text-xs text-rose-600">{{ form.errors.has_opportunity }}</p>

              <div v-if="form.has_opportunity" class="mt-2">
                <label for="opportunity_action" :class="labelClass">Izvršiti…</label>
                <textarea id="opportunity_action" v-model="form.opportunity_action" rows="2" required :class="fieldClass" />
                <p v-if="form.errors.opportunity_action" class="mt-1 text-xs text-rose-600">{{ form.errors.opportunity_action }}</p>
              </div>
            </fieldset>

            <div class="grid content-start gap-3 max-xl:order-5">
              <div>
                <label for="planned_measures" :class="labelClass">Planirane mjere</label>
                <textarea id="planned_measures" v-model="form.planned_measures" rows="2" :class="fieldClass" />
                <p v-if="form.errors.planned_measures" class="mt-1 text-xs text-rose-600">{{ form.errors.planned_measures }}</p>
              </div>
              <div>
                <label for="responsible_function" :class="labelClass">Odgovorna funkcija</label>
                <input id="responsible_function" v-model="form.responsible_function" type="text" maxlength="255" :class="fieldClass" />
                <p v-if="form.errors.responsible_function" class="mt-1 text-xs text-rose-600">{{ form.errors.responsible_function }}</p>
              </div>
            </div>
            </div>

            <section class="max-xl:order-3 rounded-xl border border-slate-200 px-2.5 py-2">
              <h2 class="px-1 text-center text-xs font-semibold text-slate-700">Vrednovanje rizika</h2>
              <div class="mt-1.5 flex justify-center overflow-x-auto">
                <table class="border-separate border-spacing-0.5">
                  <thead>
                    <tr>
                      <th class="w-4 text-[11px] font-semibold text-slate-400">V/U</th>
                      <th
                        v-for="column in impactLevels"
                        :key="`uh-${column.value}`"
                        class="text-center text-[11px] font-semibold text-slate-500"
                        :title="column.label"
                      >
                        {{ column.value }}
                      </th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in matrixRows" :key="`vr-${row.value}`">
                      <th class="text-center text-[11px] font-semibold text-slate-500" :title="row.label">
                        {{ row.value }}
                      </th>
                      <td v-for="column in impactLevels" :key="`cell-${row.value}-${column.value}`" class="p-0">
                        <button
                          type="button"
                          class="flex h-7 w-7 items-center justify-center rounded text-[11px] font-bold"
                          :class="[
                            ratingClass[ratingAt(row.value, column.value)] || 'bg-slate-100 text-slate-700',
                            isSelected(row.value, column.value) ? 'ring-2 ring-slate-900' : '',
                          ]"
                          :aria-pressed="isSelected(row.value, column.value)"
                          :aria-label="`${row.label}, ${column.label}, ${ratingAt(row.value, column.value)}`"
                          @click="selectCell(row.value, column.value)"
                        >
                          {{ ratingAt(row.value, column.value) }}
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div class="mt-2 rounded-lg bg-slate-50 px-2.5 py-1.5 ring-1 ring-slate-200">
                <p class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Zaključak</p>
                <template v-if="selectedRating">
                  <p class="text-sm font-semibold leading-tight text-slate-900">{{ selectedRating }}</p>
                  <p class="text-sm leading-snug text-slate-700">{{ selectedConclusion }}</p>
                </template>
                <p v-else class="text-xs text-slate-500">Odaberite vjerovatnoću i uticaj.</p>
              </div>
            </section>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <footer class="min-w-0 text-sm text-slate-700">
              <p>
                <span class="text-xs font-medium uppercase tracking-wide text-slate-500">Izradio</span>
                <span class="ml-2 font-semibold text-slate-900">{{ izradio.name }}</span>
                <span v-if="izradio.funkcija"> · {{ izradio.funkcija }}</span>
                <span> · {{ izradio.date }}</span>
              </p>
              <p class="text-xs text-slate-500">Obrazac se ne potpisuje i ne štampa.</p>
            </footer>

            <div class="flex flex-wrap gap-2">
              <button
                type="submit"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800 disabled:opacity-60"
                :disabled="form.processing"
              >
                Snimi
              </button>
              <Link
                :href="route(routes.odjel, [assessment.id, department.id])"
                class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50"
              >
                Odustani
              </Link>
            </div>
          </div>

          <p v-if="form.errors.department_id" class="-mt-2 text-xs text-rose-600">{{ form.errors.department_id }}</p>
        </div>
      </form>
    </div>
  </AppLayout>
</template>
