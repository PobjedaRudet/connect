<script setup>
import { computed } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PpzNav from '@/Components/PpzNav.vue'
import TrecaLicaNav from '@/Components/TrecaLica/TrecaLicaNav.vue'

const props = defineProps({
  settings: { type: Object, required: true },
  limits: { type: Object, default: () => ({ min: 1, max: 60 }) },
})

const page = usePage()
const flash = computed(() => page.props?.flash ?? {})

const form = useForm({
  training_validity_months: props.settings.training_validity_months,
})

const changed = computed(() => Number(form.training_validity_months) !== Number(props.settings.training_validity_months))

function submit() {
  form.put(route('treca-lica.postavke.update'), { preserveScroll: true })
}
</script>

<template>
  <AppLayout title="Treća lica — postavke">
    <Head title="Treća lica — postavke" />
    <PpzNav />

    <div class="mx-auto max-w-3xl px-4 pb-12 sm:px-6 lg:px-8">
      <TrecaLicaNav />

      <div v-if="flash.success" class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200">{{ flash.success }}</div>

      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4">
          <h1 class="text-lg font-semibold text-slate-900">Postavke modula</h1>
          <p class="text-sm text-slate-500">Mijenjati može samo Šef PPZ (i administrator).</p>
        </div>

        <form class="space-y-5 px-6 py-6" @submit.prevent="submit">
          <div>
            <label for="validity" class="block text-sm font-medium text-slate-700">Važenje obuke o mjerama zaštite (mjeseci)</label>
            <div class="mt-2 flex items-center gap-3">
              <input
                id="validity"
                v-model.number="form.training_validity_months"
                type="number"
                :min="limits.min"
                :max="limits.max"
                step="1"
                class="w-32 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-200"
              />
              <span class="text-sm text-slate-500">od {{ limits.min }} do {{ limits.max }}</span>
            </div>
            <p v-if="form.errors.training_validity_months" class="mt-2 text-sm text-red-600">{{ form.errors.training_validity_months }}</p>
          </div>

          <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
            <p class="font-semibold">Promjena važi samo za nove edukacije.</p>
            <p class="mt-1">
              Novo važenje se primjenjuje na edukacije koje se zaključe (upiše broj protokola) nakon promjene, uključujući i one koje sada čekaju broj protokola.
              Lica koja su već prošla edukaciju zadržavaju datum važenja koji im je tada izračunat.
            </p>
          </div>

          <div class="flex justify-end">
            <button
              type="submit"
              :disabled="form.processing || !changed"
              class="rounded-xl bg-slate-900 px-5 py-2 text-sm font-semibold text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
            >
              Sačuvaj
            </button>
          </div>
        </form>
      </section>
    </div>
  </AppLayout>
</template>
