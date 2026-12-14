<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

const page = usePage()

const onHome = computed(() => (page.url || '').split('?')[0] === '/')

// Prava računa server (HandleInertiaRequests -> rizici.*), ne auth.user.isadmin.
const flags = computed(() => page.props?.rizici ?? {})

const links = computed(() => [
  { label: 'Početna', href: '/', home: true },
  ...(flags.value.can_manage
    ? [{ label: 'Procjena rizika', href: route('rizici.index'), route: 'rizici.*', exclude: ['rizici.postavke.*', 'rizici.unos.*'] }]
    : []),
  ...(flags.value.has_department_access || flags.value.can_manage
    ? [{ label: 'Unos za odjel', href: route('rizici.unos.index'), route: 'rizici.unos.*' }]
    : []),
  ...(flags.value.can_settings
    ? [{ label: 'Postavke', href: route('rizici.postavke.index'), route: 'rizici.postavke.*' }]
    : []),
])

function isActive(link) {
  if (link.home) {
    return onHome.value
  }

  try {
    if (link.exclude && [].concat(link.exclude).some((pattern) => route().current(pattern))) {
      return false
    }
    return route().current(link.route)
  } catch {
    return false
  }
}
</script>

<template>
  <nav class="relative mb-4 overflow-hidden border-b border-slate-200 bg-white">

    <div class="relative mx-auto max-w-7xl px-4 py-2 sm:px-6 lg:px-8">
      <div class="flex items-center gap-2 overflow-x-auto scrollbar-hide">
        <Link
          v-for="link in links"
          :key="link.label"
          :href="link.href"
          class="shrink-0 rounded-lg px-3 py-1.5 text-sm font-semibold transition"
          :class="isActive(link)
            ? 'bg-slate-900 text-white'
            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
        >
          {{ link.label }}
        </Link>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.scrollbar-hide::-webkit-scrollbar {
  display: none;
}

.scrollbar-hide {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
