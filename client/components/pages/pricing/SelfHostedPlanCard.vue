<template>
  <article
    class="grid min-w-0 rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm sm:rounded-3xl sm:p-7"
    :class="compact ? 'gap-3 sm:gap-5' : 'gap-6 sm:gap-8 lg:grid-cols-2'"
  >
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
    <div v-if="compact" class="border-t border-neutral-200 pt-2">
      <button
        type="button"
        class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-2 text-sm font-medium text-neutral-800 hover:text-blue-700 lg:hidden"
        :aria-expanded="expanded"
        :aria-controls="featuresId"
        @click="expanded = !expanded"
      >
        {{ publicCopy('pillarIncludedCount', { count: features.length }) }}
        <UIcon name="i-heroicons-chevron-down" class="size-4" :class="{ 'rotate-180': expanded }" aria-hidden="true" />
      </button>
      <SiteFeatureList :id="featuresId" :features="features" class="pt-3" :class="{ 'max-lg:hidden': !expanded }" />
    </div>
    <SiteFeatureList v-else :features="features" class="self-center" />
  </article>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  compact: Boolean,
  icon: { type: String, required: true },
  description: { type: String, required: true },
  price: { type: String, required: true },
  period: { type: String, default: '' },
  features: { type: Array, required: true },
})

const { publicCopy } = usePublicSite()
const featuresId = useId()
const expanded = ref(false)
</script>
