<template>
  <div class="flex min-w-0 items-center gap-3 sm:block">
    <SiteFeatureIcon v-if="icon || $slots.icon" :icon="icon" :color="color" class="sm:mb-5">
      <template v-if="$slots.icon" #default><slot name="icon" /></template>
    </SiteFeatureIcon>
    <h3 class="min-w-0 text-lg leading-6 font-semibold tracking-tight text-pretty text-neutral-950 wrap-anywhere sm:text-xl">
      <slot />
    </h3>
  </div>
</template>

<script setup>
defineProps({
  icon: { type: String, default: '' },
  color: { type: String, default: '' },
})
</script>
