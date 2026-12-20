<template>
  <div v-if="demo.control === 'rating'" class="flex items-center gap-1">
    <span class="sr-only">{{ demo.after }}</span>
    <UIcon
      v-for="i in 5"
      :key="i"
      name="i-heroicons-star-solid"
      class="size-[1.65em]"
      :class="i * 20 <= demo.percent ? 'text-amber-400' : 'text-slate-200'"
    />
  </div>
  <div v-else-if="demo.control === 'scale'" class="flex gap-0.5">
    <span class="sr-only">{{ demo.after }}</span>
    <span
      v-for="i in 10"
      :key="i"
      aria-hidden="true"
      class="flex-1 rounded-sm border py-1.5 text-center text-xs"
      :class="i * 10 === demo.percent ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200'"
    >{{ i }}</span>
  </div>
  <div v-else-if="demo.control === 'slider' || demo.control === 'progress'" class="flex items-center gap-4 py-1.5">
    <div class="h-2 flex-1 rounded-full bg-blue-100">
      <div class="relative h-full rounded-full bg-blue-600" :style="{ width: demo.percent + '%' }">
        <span v-if="demo.control === 'slider'" class="absolute top-1/2 right-0 size-4 translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-blue-600 bg-white shadow-sm" />
      </div>
    </div>
    <span class="text-blue-700">{{ demo.after }}</span>
  </div>
  <div v-else-if="demo.control === 'signature'" class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-2.5 py-1">
    <svg viewBox="0 0 108 38" class="h-[2.4em] w-[5.5em] shrink-0" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M5 33C18 27 33-1 35 5c2 6-14 40-8 26S55-2 51 9c-6 15-22 26-18 17C46 5 64 16 53 21c-15 7-5-8 5-3 5 2-1 9 5 5l15-11m-14 1c6 19 14 2 22 4M15 27l87-3" />
    </svg>
    {{ demo.after }}
  </div>
  <div v-else-if="demo.control === 'upload'" class="flex items-center gap-2 rounded-lg border border-dashed border-blue-400 bg-blue-50 px-2.5 py-1.5 text-blue-700">
    <UIcon :name="demo.icon" class="size-[1.3em] shrink-0" />
    {{ demo.after }}
    <UIcon name="i-heroicons-check-circle-solid" class="ml-auto size-[1.2em] shrink-0 text-emerald-600" />
  </div>
  <div v-else-if="demo.control === 'button'" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-white">
    {{ demo.after }}
    <UIcon name="i-heroicons-arrow-right" class="size-[1.1em] shrink-0" />
  </div>
  <div v-else class="flex items-center gap-2 py-1.5">
    <span v-if="demo.control === 'switch'" class="flex w-[2.25em] shrink-0 justify-end rounded-full bg-blue-600 p-[0.2em]">
      <span class="size-[0.95em] rounded-full bg-white" />
    </span>
    <span v-else-if="demo.control === 'radio'" class="size-[1.25em] shrink-0 rounded-full border-[0.35em] border-blue-600" />
    <span v-else class="grid size-[1.3em] shrink-0 place-items-center rounded bg-blue-600 text-white">
      <UIcon name="i-heroicons-check" class="size-[1.1em]" />
    </span>
    {{ demo.after }}
  </div>
</template>

<script setup>
defineProps({ demo: { type: Object, required: true } })
</script>
