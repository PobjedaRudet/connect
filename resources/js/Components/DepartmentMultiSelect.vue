<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  options: { type: Array, default: () => [] },
  emptyLabel: { type: String, default: 'Odaberite odjele' },
})

const emit = defineEmits(['update:modelValue', 'close'])

const root = ref(null)
const open = ref(false)

// Odabrani id-evi uvijek idu redom kao u listi odjela.
const selected = computed({
  get: () => props.modelValue.map(String),
  set: (ids) => {
    const picked = new Set(ids.map(String))
    emit('update:modelValue', props.options.map((option) => String(option.id)).filter((id) => picked.has(id)))
  },
})

const label = computed(() => {
  if (!selected.value.length) return props.emptyLabel
  if (selected.value.length === 1) {
    return props.options.find((option) => String(option.id) === selected.value[0])?.name || props.emptyLabel
  }
  return `${selected.value.length} odjela`
})

const allSelected = computed(() => props.options.length > 0 && selected.value.length === props.options.length)

const toggleAll = () => {
  selected.value = allSelected.value ? [] : props.options.map((option) => String(option.id))
}

const close = () => {
  if (!open.value) return
  open.value = false
  emit('close')
}

const toggle = () => {
  if (open.value) close()
  else open.value = true
}

const closeOnOutsideClick = (event) => {
  if (open.value && !root.value?.contains(event.target)) close()
}

onMounted(() => document.addEventListener('click', closeOnOutsideClick))
onBeforeUnmount(() => document.removeEventListener('click', closeOnOutsideClick))
</script>

<template>
  <div ref="root" class="relative">
    <button
      type="button"
      class="flex w-full sm:w-auto items-center justify-between gap-2 min-w-[12rem] max-w-[18rem] px-3 py-2 text-left text-gray-900 bg-white border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500"
      @click="toggle"
    >
      <span class="truncate">{{ label }}</span>
      <svg class="w-4 h-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </button>
    <div
      v-if="open"
      class="absolute left-0 sm:left-auto sm:right-0 z-20 mt-1 w-72 rounded-md border border-gray-200 bg-white p-2 shadow-lg"
    >
      <div class="flex items-center justify-between gap-2 px-1.5 pb-1.5 mb-1 border-b border-gray-100">
        <span class="text-xs text-gray-500">Jedan ili više odjela</span>
        <button type="button" class="text-xs font-medium text-indigo-600 hover:text-indigo-800" @click="toggleAll">
          {{ allSelected ? 'Poništi sve' : 'Označi sve' }}
        </button>
      </div>
      <div class="max-h-64 overflow-y-auto">
        <label
          v-for="option in options"
          :key="option.id"
          class="flex items-center gap-2 rounded px-1.5 py-1 text-sm text-gray-800 hover:bg-gray-50 cursor-pointer"
        >
          <input
            v-model="selected"
            type="checkbox"
            :value="String(option.id)"
            class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
          />
          <span class="flex-1">{{ option.name }}</span>
          <slot name="badge" :option="option" />
        </label>
      </div>
    </div>
  </div>
</template>
