<template>
  <div class="flex flex-wrap items-center justify-center gap-2">
    <div class="relative grid grid-cols-2 rounded-xl bg-slate-200/90 p-1 ring-1 ring-inset ring-white/60">
      <div
        class="pointer-events-none absolute inset-y-1 left-1 z-0 w-[calc(50%-0.25rem)] rounded-lg bg-white shadow-[0_8px_18px_-12px_rgba(15,23,42,0.18),0_1px_0_rgba(255,255,255,0.9)_inset] transform-gpu transition-transform duration-300 ease-out"
        :class="modelValue ? 'translate-x-full' : 'translate-x-0'"
      />

      <button
        type="button"
        class="relative z-10 block cursor-pointer rounded-lg px-3 py-1.5 text-sm font-medium transition-colors duration-200"
        :class="!modelValue ? 'text-slate-900' : 'text-slate-500 hover:text-slate-700'"
        :aria-pressed="!modelValue"
        @click="set(false)"
      >
        {{ publicCopy('monthly') }}
      </button>
      <button
        type="button"
        class="relative z-10 block cursor-pointer rounded-lg px-4 py-1.5 text-sm font-medium transition-colors duration-200"
        :class="modelValue ? 'text-slate-900' : 'text-slate-500 hover:text-slate-700'"
        :aria-pressed="modelValue"
        @click="set(true)"
      >
        {{ publicCopy('yearly') }}
      </button>
    </div>

    <div
      v-if="showSavingsBadge"
      class="hidden sm:block"
    >
      <div
        class="inline-flex items-center rounded-[7px] bg-purple-50 px-2 py-1 pr-2.5 text-center text-xs font-medium text-purple-600"
      >
        {{ publicCopy('saveWithYearlyBilling') }}
      </div>
    </div>
  </div>
</template>

<script setup>

const { publicCopy } = usePublicSite()

defineProps({
  modelValue: { type: Boolean, required: true },
  showSavingsBadge: { type: Boolean, default: true },
})
const emit = defineEmits(['update:modelValue'])

const set = (value) => {
  emit("update:modelValue", value)
}
</script>
