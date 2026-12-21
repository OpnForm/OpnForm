<template>
  <section>
    <div class="mb-7 flex flex-col gap-3 md:mb-9 md:flex-row md:items-end md:justify-between md:gap-8">
      <div>
        <small>{{ publicCopy('relatedFeatures') }}</small>
        <h2>{{ title }}</h2>
      </div>
      <NuxtLink :to="publicPath({ name: 'features' })" class="inline-flex shrink-0 items-center gap-1 pb-1 font-medium text-blue-600">
        {{ publicCopy('allFeatures') }}
        <UIcon name="i-heroicons-arrow-right" class="size-4.5" />
      </NuxtLink>
    </div>
    <div class="grid gap-6 md:grid-cols-2">
      <NuxtLink
        v-for="feature in related"
        :key="feature.path"
        :to="feature.path"
        class="group rounded-[20px] border border-[#e1e7ef] p-3.5 transition hover:border-blue-300 hover:no-underline hover:shadow-lg hover:shadow-blue-900/5 motion-safe:hover:-translate-y-0.5"
      >
        <FeatureThumbnail :demo="feature.demo" related class="group-even:bg-[#fff1dc]" />
        <div class="px-2.5 pt-5 pb-2.5">
          <h3 class="flex items-center justify-between gap-4 text-[23px] leading-[1.23] font-semibold tracking-[-0.03em]">
            {{ feature.title }}
            <UIcon name="i-heroicons-arrow-right" class="size-5 shrink-0 text-blue-600" />
          </h3>
          <p>{{ feature.reason }}</p>
        </div>
      </NuxtLink>
    </div>
  </section>
</template>

<script setup>
import { defaultPublicLocale, getFeatureCollection, getPublicLocalePrefix } from '~/lib/public-site-routes.js'

const props = defineProps({
  title: { type: String, required: true },
  items: { type: Array, required: true },
})

const { publicCopy, publicPath } = usePublicSite()
const paths = props.items.map(({ slug }) => publicPath({ name: 'features-slug', params: { slug } }))
const localeFor = path => getPublicLocalePrefix(path) || defaultPublicLocale
const locales = [...new Set(paths.map(localeFor))]

// A translated page can recommend a feature that is still only available in English.
const { data: features, error } = await useAsyncData(`related-${paths.join(',')}`, () =>
  Promise.all(locales.map(locale =>
    queryCollection(getFeatureCollection(locale))
      .where('path', 'IN', paths.filter(path => localeFor(path) === locale))
      .select('path', 'title', 'demo')
      .all(),
  )).then(results => results.flat()),
)
if (error.value) throw error.value

const related = computed(() => paths.map((path, index) => {
  const feature = features.value.find(item => item.path === path)
  return feature && { ...feature, reason: props.items[index].reason }
}).filter(Boolean))
</script>
