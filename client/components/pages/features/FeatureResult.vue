<template>
  <div class="leading-snug font-medium wrap-anywhere">
    <template v-if="demo.variant === 'field'">
      <div class="mb-1.5">{{ demo.label }}</div>
      <FeatureControl v-if="demo.control && active" :demo="demo" />
      <div v-else class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5" :class="active ? 'border-blue-300 bg-blue-50/60 text-blue-700' : 'border-slate-200 text-slate-500'">
        <UIcon :name="demo.icon" class="size-[1.2em] shrink-0" />
        {{ value }}
      </div>
    </template>
    <div v-else-if="demo.variant === 'code'" class="rounded-lg bg-slate-900 px-3 py-2 font-mono text-[0.93em] text-white">
      <div class="flex items-center gap-2 text-blue-200">
        <UIcon name="i-heroicons-chevron-right" class="size-[1.1em] shrink-0" />
        {{ demo.label }}
      </div>
      <div class="mt-1 flex items-center gap-2">
        <UIcon :name="active ? 'i-heroicons-check' : 'i-heroicons-minus'" class="size-[1.1em] shrink-0" :class="active ? 'text-emerald-300' : 'text-slate-300'" />
        {{ value }}
      </div>
    </div>
    <div v-else class="flex items-center gap-3 rounded-xl px-3 py-2.5" :class="active ? 'bg-blue-50' : 'bg-slate-50'">
      <div class="grid size-[2.4em] shrink-0 place-items-center rounded-lg bg-white shadow-xs" :class="active ? 'text-blue-600' : 'text-slate-400'">
        <UIcon :name="demo.icon" class="size-[1.35em]" />
      </div>
      <div class="flex-1">
        <div class="text-[0.93em] text-slate-600">{{ demo.label }}</div>
        <div class="font-semibold" :class="{ 'text-[1.16em] text-blue-700': active && demo.variant === 'report' }">{{ value }}</div>
        <div v-if="active && demo.percent" class="mt-1 h-1.5 rounded-full bg-blue-100">
          <div class="h-full rounded-full bg-blue-600" :style="{ width: demo.percent + '%' }" />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
const props = defineProps({
  demo: { type: Object, required: true },
  active: { type: Boolean, default: true },
})

const value = computed(() => props.active ? props.demo.after : props.demo.before)
</script>
