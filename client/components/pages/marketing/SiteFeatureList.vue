<template>
  <ul class="space-y-3 text-sm leading-5 text-neutral-700 sm:space-y-4">
    <li v-for="feature in features" :key="feature" class="flex items-start gap-2.5">
      <UIcon name="i-heroicons-check-20-solid" class="size-5 shrink-0 text-emerald-600" aria-hidden="true" />
      <span>{{ feature }}</span>
    </li>
  </ul>
</template>

<script setup>
defineProps({
  features: { type: Array, required: true },
})
</script>
