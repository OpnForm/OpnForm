<template>
  <div
    role="group"
    :aria-label="label"
    class="flex min-w-0 items-stretch gap-1 rounded-xl p-1"
    :class="inverse ? 'bg-white/10' : 'bg-slate-100'"
  >
    <button
      v-for="(option, index) in options"
      :key="option"
      type="button"
      :aria-pressed="model === index"
      class="flex min-h-8 flex-auto items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-center text-xs leading-snug font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-blue-500 sm:px-3 sm:text-sm"
      :class="inverse
        ? 'text-slate-100 hover:bg-white/10 aria-pressed:bg-blue-600 aria-pressed:text-white'
        : 'text-slate-600 hover:bg-white/60 aria-pressed:bg-white aria-pressed:text-blue-700 aria-pressed:shadow-sm'"
      @click="model = index"
    >
      <Icon v-if="icons[index]" :name="icons[index]" class="hidden size-4 shrink-0 sm:block" aria-hidden="true" />
      {{ option }}
    </button>
  </div>
</template>

<script setup>
const model = defineModel({ type: Number, required: true })
defineProps({
  label: { type: String, required: true },
  options: { type: Array, required: true },
  icons: { type: Array, default: () => [] },
  inverse: Boolean,
})
</script>
