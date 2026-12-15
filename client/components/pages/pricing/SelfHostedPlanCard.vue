<template>
  <article class="grid min-w-0 gap-6 rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm sm:gap-8 sm:rounded-3xl sm:p-7 lg:grid-cols-2">
    <div class="min-w-0">
      <SiteFeatureHeading :icon="icon" color="blue">{{ title }}</SiteFeatureHeading>
      <p class="mt-3 text-[15px] leading-6 text-pretty text-neutral-600 sm:text-base sm:leading-7">
        {{ description }}
      </p>
      <p class="mt-5 flex flex-wrap items-baseline gap-x-2 gap-y-1 sm:mt-6">
        <span class="text-3xl font-medium tracking-tight text-neutral-950 sm:text-4xl">{{ price }}</span>
        <span v-if="period" class="text-neutral-600">{{ period }}</span>
      </p>
      <div class="mt-5 sm:mt-6">
        <slot />
      </div>
    </div>
    <SiteFeatureList :features="features" class="self-center" />
  </article>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  icon: { type: String, required: true },
  description: { type: String, required: true },
  price: { type: String, required: true },
  period: { type: String, default: '' },
  features: { type: Array, required: true },
})
</script>
