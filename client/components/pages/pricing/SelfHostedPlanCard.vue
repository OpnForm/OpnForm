<template>
  <article
    class="grid min-w-0 rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm sm:rounded-3xl sm:p-7"
    :class="compact ? 'gap-3 sm:gap-5 md:row-span-4 md:grid-rows-subgrid' : 'gap-6 sm:gap-8 lg:grid-cols-2'"
  >
    <div class="min-w-0" :class="{ 'md:contents': compact }">
      <div>
        <h3 v-if="compact" class="flex items-center gap-2 text-xl font-semibold tracking-tight text-slate-950">
          <Icon :name="icon" class="size-6 shrink-0 text-blue-600" aria-hidden="true" />
          {{ title }}
        </h3>
        <SiteFeatureHeading v-else :icon="icon" color="blue">{{ title }}</SiteFeatureHeading>
        <p class="mt-3 text-[15px] leading-6 text-pretty text-neutral-600 sm:text-base sm:leading-7">
          {{ description }}
        </p>
      </div>
      <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1" :class="compact ? 'max-md:mt-5' : 'mt-5 sm:mt-6'">
        <span class="text-3xl font-medium tracking-tight text-neutral-950 sm:text-4xl">{{ price }}</span>
        <span v-if="period" class="text-neutral-600">{{ period }}</span>
      </p>
      <div :class="compact ? 'max-md:mt-5' : 'mt-5 sm:mt-6'">
        <slot />
      </div>
    </div>
    <div v-if="compact" class="border-t border-neutral-200 pt-2">
      <button
        type="button"
        class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-2 text-sm font-medium text-neutral-800 hover:text-blue-700"
        :aria-expanded="expanded"
        :aria-controls="featuresId"
        @click="expanded = !expanded"
      >
        {{ publicCopy('pillarIncludedCount', { count: features.length }) }}
        <UIcon name="i-heroicons-chevron-down" class="size-4" :class="{ 'rotate-180': expanded }" aria-hidden="true" />
      </button>
      <SiteFeatureList :id="featuresId" :features="features" class="pt-3" :class="{ 'hidden': !expanded }" />
      <div v-if="$slots.note" class="mt-3 text-sm leading-5 text-slate-600">
        <slot name="note" />
      </div>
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
