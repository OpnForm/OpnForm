<template>
  <main class="min-w-0 flex-1 bg-white text-slate-900">
    <section class="mx-auto w-[91%] max-w-280 pt-6 pb-16 wrap-anywhere sm:pt-8 sm:pb-21">
      <div class="mb-3 text-center">
        <h1 class="mb-2.5 text-[clamp(34px,4vw,52px)] leading-[1.08] font-semibold tracking-[-0.04em] text-balance">
          {{ title }}
        </h1>
        <p class="text-base leading-[1.6] text-[#526079] sm:text-[17px]">{{ description }}</p>
      </div>
      <div ref="directory">
        <div v-if="features.length > 6" class="sticky top-0 z-10 mb-4 bg-white py-3">
          <div class="mx-auto flex max-w-2xl flex-col gap-2.5 sm:flex-row">
            <UInput
              v-model="search"
              class="min-w-0 flex-1"
              size="xl"
              type="search"
              :aria-label="publicCopy('searchFeatures')"
              :placeholder="publicCopy('searchFeatures')"
              icon="i-heroicons-magnifying-glass"
              :ui="{ base: 'h-11 rounded-xl text-base sm:text-[15px]', leadingIcon: 'size-5' }"
            />
            <USelect
              v-model="selected"
              :items="categoryOptions"
              portal="#app"
              trailing-icon="i-heroicons-chevron-down-20-solid"
              :aria-label="publicCopy('featureCategory')"
              size="xl"
              class="h-11 w-full cursor-pointer rounded-xl text-[15px] font-medium sm:w-58"
              :content="{ align: 'end', position: 'popper', sideOffset: 6 }"
              :ui="{
                trailingIcon: 'size-4.5 text-toned transition-transform group-data-[state=open]:rotate-180',
                content: 'z-30 rounded-xl max-h-[min(31rem,var(--reka-select-content-available-height))]',
                item: 'cursor-pointer items-center py-2 text-sm/5 before:rounded-lg data-[state=checked]:text-primary',
                itemTrailingIcon: 'size-4 text-primary',
              }"
            />
          </div>
        </div>
        <div class="space-y-10 sm:space-y-12">
          <section v-for="group in groups" :key="group.category">
            <div class="mb-3.5 flex items-center gap-3">
              <h2 class="text-2xl leading-tight font-semibold tracking-[-0.035em] sm:text-[26px]">{{ group.category }}</h2>
              <span class="rounded-full bg-slate-100 px-2.5 text-sm/6 font-medium text-slate-600 tabular-nums">{{ group.items.length }}</span>
              <span class="h-px flex-1 bg-slate-200" />
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <NuxtLink
                v-for="feature in group.items"
                :key="feature.path"
                :to="feature.path"
                no-prefetch
                class="group flex min-w-0 scroll-mt-34 flex-col gap-2.5 rounded-2xl border border-[#e1e7ef] bg-white p-3 transition hover:border-blue-300 hover:no-underline hover:shadow-md hover:shadow-blue-900/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 sm:scroll-mt-20"
              >
                <div class="px-1.5 pt-1.5">
                  <h3 class="flex items-center gap-2 text-xl leading-6 font-semibold tracking-[-0.025em]">
                    <UIcon :name="feature.demo.icon" class="size-5 shrink-0 text-blue-600" />
                    {{ feature.title }}
                    <UIcon name="i-heroicons-arrow-right" class="ml-auto size-4.5 shrink-0 text-blue-600 transition-transform motion-safe:group-hover:translate-x-0.5" />
                  </h3>
                  <p class="mt-1.5 text-[15px]/5 text-[#526079]">{{ feature.benefit }}</p>
                </div>
                <FeatureThumbnail :demo="feature.demo" class="mt-auto" />
              </NuxtLink>
            </div>
          </section>
        </div>
        <div v-if="!groups.length" class="py-16 text-center" role="status">
          <p>{{ publicCopy('noFeaturesFound') }}</p>
          <button type="button" class="mt-4 cursor-pointer font-medium text-blue-600" @click="resetFilters">
            {{ publicCopy('allFeatures') }}
          </button>
        </div>
      </div>
    </section>
    <OpenFormFooter />
  </main>
</template>

<script setup>
import { getFeatureCollection } from '~/lib/public-site-routes.js'

const { publicCopy, publicPath, publicLocale } = usePublicSite()
const title = publicCopy('featuresHeading')
const description = publicCopy('featuresIntro')
const { data: features, error } = await useAsyncData(`features-${publicLocale.value}`, () =>
  queryCollection(getFeatureCollection(publicLocale.value))
    .select('title', 'path', 'category', 'benefit', 'demo')
    .order('order', 'ASC')
    .all(),
)
if (error.value) throw error.value

const directory = useTemplateRef('directory')
const categories = computed(() => [...new Set(features.value.map(feature => feature.category))].sort())
const categoryOptions = computed(() => [
  { value: '*', label: publicCopy('allFeatures') },
  ...categories.value.map(category => ({ value: category, label: category })),
])
const search = ref('')
const selected = ref('*')

// Keep the first match visible when the filters are pinned over a long list.
watch([search, selected], () => {
  if (directory.value?.getBoundingClientRect().top < 0) directory.value.scrollIntoView()
})

function searchWords(value) {
  return value.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '').match(/[\p{L}\p{N}]+/gu) ?? []
}

const groups = computed(() => {
  const terms = searchWords(search.value)
  const grouped = new Map()
  for (const feature of features.value) {
    const { category, title, benefit, path } = feature
    if (selected.value !== '*' && selected.value !== category) continue
    // Match word prefixes so a search for "API" doesn't also find "Zapier".
    if (terms.length) {
      const words = searchWords([title, benefit, category, path.split('/').at(-1)].join(' '))
      if (!terms.every(term => words.some(word => word.startsWith(term)))) continue
    }
    if (!grouped.has(category)) grouped.set(category, [])
    grouped.get(category).push(feature)
  }
  return Array.from(grouped, ([category, items]) => ({ category, items }))
})

function resetFilters() {
  search.value = ''
  selected.value = '*'
}

const path = publicPath({ name: 'features' })
useOpnSeoMeta({ title, description })
useJsonLd('features-schema', buildSchemaGraph([
  buildCollectionPageSchema({ name: title, description, path }),
  buildBreadcrumbSchema([
    { name: publicCopy('home'), path: publicPath({ name: 'index' }) },
    { name: title, path },
  ]),
  buildItemListSchema(groups.value.flatMap(group => group.items), { path, name: title }),
]))
</script>
