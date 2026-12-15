<template>
  <article
    class="min-w-0 rounded-2xl bg-white p-5 shadow-sm sm:rounded-3xl sm:p-6"
    :class="featured ? 'border-2 border-blue-500' : 'border border-neutral-200'"
  >
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
      <Icon :name="icon" class="size-5 text-blue-500" aria-hidden="true" />
      <h3 class="text-xl font-semibold text-neutral-950">{{ title }}</h3>
      <span v-if="featured" class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 ring-1 ring-blue-200">
        {{ publicCopy('popularPlanBadge') }}
      </span>
    </div>
    <p class="mt-3 text-pretty text-sm leading-5 text-neutral-600 sm:mt-4">
      {{ description }}
    </p>
    <p class="mt-5 flex items-baseline gap-1.5 whitespace-nowrap sm:mt-6">
      <span class="text-3xl font-medium tracking-tight text-neutral-950 md:text-[40px] md:leading-12 xl:text-[32px]">{{ price }}</span>
      <span v-if="monthly" class="text-base text-neutral-600">{{ publicCopy('mo') }}</span>
    </p>
    <SiteButton
      :to="to"
      :label="action"
      :color="featured ? 'primary' : 'neutral'"
      :variant="featured ? 'solid' : 'outline'"
      class="mt-5 w-full sm:mt-6"
      @click="$emit('select')"
    />
    <h4 class="mt-6 text-sm font-medium text-neutral-950">{{ includes }}</h4>
    <SiteFeatureList
      :id="listId"
      :features="features"
      class="mt-3 sm:mt-4"
      :class="{ 'max-sm:[&>li:nth-child(n+4)]:hidden': !expanded }"
    />
    <button
      v-if="features.length > 3"
      type="button"
      :aria-expanded="expanded"
      :aria-controls="listId"
      class="mt-2 flex min-h-11 w-full items-center justify-between gap-2 text-left text-sm font-medium text-blue-700 sm:hidden"
      @click="expanded = !expanded"
    >
      {{ publicCopy(expanded ? 'showFewerFeatures' : 'showAllFeatures') }}
      <UIcon name="i-heroicons-chevron-down" class="size-4 shrink-0" :class="{ 'rotate-180': expanded }" />
    </button>
  </article>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  icon: { type: String, required: true },
  description: { type: String, required: true },
  price: { type: String, required: true },
  monthly: Boolean,
  featured: Boolean,
  includes: { type: String, required: true },
  features: { type: Array, required: true },
  action: { type: String, required: true },
  to: { type: [String, Object], default: null },
})
defineEmits(['select'])

const { publicCopy } = usePublicSite()
const listId = useId()
const expanded = ref(false)
</script>
