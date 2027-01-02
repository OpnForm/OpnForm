<template>
  <div class="flex flex-wrap items-center justify-center gap-2">
    <div
      class="relative grid grid-cols-2 rounded-xl bg-neutral-200/90 p-1 ring-1 ring-inset ring-white/60"
      :class="{ 'w-full': block }"
    >
      <div
        class="pointer-events-none absolute inset-y-1 left-1 z-0 w-[calc(50%-0.25rem)] rounded-lg bg-white shadow-[0_8px_18px_-12px_rgba(15,23,42,0.18),0_1px_0_rgba(255,255,255,0.9)_inset] motion-safe:transition-transform motion-safe:duration-300 motion-safe:ease-out"
        :class="modelValue ? 'translate-x-full' : 'translate-x-0'"
      />

      <button
        v-for="yearly in [false, true]"
        :key="String(yearly)"
        type="button"
        class="relative z-10 block cursor-pointer rounded-lg px-3 py-1.5 text-sm font-medium transition-colors max-sm:min-h-11"
        :class="yearly === modelValue ? 'text-neutral-900' : 'text-neutral-600 hover:text-neutral-900'"
        :aria-pressed="yearly === modelValue"
        @click="$emit('update:modelValue', yearly)"
      >
        {{ publicCopy(yearly ? 'yearly' : 'monthly') }}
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
  block: { type: Boolean, default: false },
  showSavingsBadge: { type: Boolean, default: true },
})
defineEmits(['update:modelValue'])
</script>
