<template>
  <div class="flex items-center gap-2.5 rounded-xl bg-white py-1.5 pr-4 pl-1.5 text-sm leading-5 font-medium text-neutral-950 sm:rounded-full sm:border sm:border-neutral-200 sm:shadow-sm">
    <SiteFeatureIcon small :icon="icon" :color="color" />
    <span class="wrap-anywhere">{{ label }}</span>
  </div>
</template>

<script setup>
defineProps({
  label: { type: String, required: true },
  icon: { type: String, required: true },
  color: { type: String, default: 'blue' },
})
</script>
