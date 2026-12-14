<script setup>
import { Link } from '@inertiajs/vue3'

const props = defineProps({
  // Kuda "Nazad" vodi ako stranica nije otvorena iz aplikacije (npr. link iz maila).
  fallback: { type: String, default: null },
})

function goBack() {
  const fromApp = document.referrer && new URL(document.referrer).origin === window.location.origin
  if (window.history.length > 1 && fromApp) {
    window.history.back()
    return
  }
  window.location.href = props.fallback || '/'
}
</script>

<template>
  <div class="mb-4 flex items-center gap-2 print:hidden">
    <Link
      href="/"
      class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-sm font-medium text-slate-600 ring-1 ring-slate-200 transition hover:bg-cyan-50 hover:text-cyan-700"
    >
      <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
      Početna
    </Link>
    <button
      type="button"
      class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-sm font-medium text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900"
      @click="goBack"
    >
      <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
      Nazad
    </button>
  </div>
</template>
