<template>
  <div class="mx-auto max-w-3xl text-center wrap-anywhere" :class="{ 'lg:mx-0 lg:text-left': split }">
    <div v-if="$slots.eyebrow" class="mb-4 sm:mb-5">
      <slot name="eyebrow" />
    </div>
    <h1 class="text-balance text-[clamp(1.875rem,8.5vw,2.5rem)] leading-[1.12] font-semibold tracking-tight text-neutral-950 sm:text-[56px] sm:leading-16">
      <slot name="title" />
    </h1>
    <p class="mt-4 text-pretty text-base leading-6 text-neutral-600 sm:text-xl sm:leading-8">
      <slot name="description" />
    </p>
    <SiteActions v-if="$slots.actions" class="mt-6 sm:mt-8" :class="{ 'lg:justify-start': split }">
      <slot name="actions" />
    </SiteActions>
    <slot />
  </div>
</template>

<script setup>
defineProps({ split: Boolean })
</script>
