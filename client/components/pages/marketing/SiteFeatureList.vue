<template>
  <ul class="space-y-3 text-sm leading-5 sm:space-y-4" :class="inverse ? 'text-white' : 'text-neutral-700'">
    <li v-for="feature in features" :key="feature" class="flex items-start gap-2.5">
      <UIcon name="i-heroicons-check-20-solid" class="size-5 shrink-0" :class="inverse ? 'text-blue-300' : 'text-emerald-600'" aria-hidden="true" />
      <span>{{ feature }}</span>
    </li>
  </ul>
</template>

<script setup>
defineProps({
  inverse: Boolean,
  features: { type: Array, required: true },
})
</script>
