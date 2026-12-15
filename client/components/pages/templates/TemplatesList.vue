<template>
  <div>
    <section class="bg-white">
      <VForm
        size="md"
        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 relative z-20"
      >
        <div class="flex min-w-0 items-center gap-2">
          <div v-if="filterTypes" class="min-w-0 flex-1 sm:flex-none">
            <select-input
              accessible-label="Type"
              v-model="selectedType"
              name="type"
              :options="typesOptions"
              class="w-full sm:w-auto md:min-w-48"
            />
          </div>
          <div v-if="filterIndustries" class="min-w-0 flex-1 sm:flex-none">
            <select-input
              accessible-label="Industry"
              v-model="selectedIndustry"
              name="industry"
              :options="industriesOptions"
              class="w-full sm:w-auto md:min-w-48"
            />
          </div>
        </div>
        <div class="flex-1 w-full md:max-w-xs">
          <label for="search" class="sr-only">Search templates</label>
          <text-input
            v-model="search"
            autocomplete="off"
            name="search"
            placeholder="Search..."
          />
        </div>
      </VForm>

      <p
        v-if="!loading && !enrichedTemplates.length"
        class="my-6 rounded-2xl bg-neutral-50 px-4 py-6 text-center text-sm text-neutral-600"
      >
        No templates found.
      </p>
      <div
        v-else
        class="relative z-10 grid gap-5 sm:gap-8 sm:gap-y-12"
        :class="gridClasses"
        :aria-busy="loading"
      >
        <template v-if="loading">
          <TemplateCardSkeleton v-for="i in 8" :key="i" />
        </template>
        <template v-else>
          <SingleTemplate
            v-for="template in enrichedTemplates"
            :key="template.id"
            :template="template"
          />
        </template>
      </div>
    </section>

    <slot name="before-lists" />

    <section
      v-for="group in categoryGroups"
      :key="group.route"
      class="border-t border-neutral-200 bg-white py-7 sm:py-16"
    >
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-semibold tracking-tight text-neutral-950 sm:text-2xl">{{ group.title }}</h2>
        <UButton
          v-if="$route.name !== 'templates'"
          :to="{ name: 'templates' }"
          color="neutral"
          size="sm"
          trailing-icon="i-heroicons-arrow-right"
          label="View All Templates"
        />
      </div>
      <div class="mt-4 grid grid-cols-2 gap-2 sm:mt-8 sm:gap-x-8 sm:gap-y-4 lg:grid-cols-3 xl:grid-cols-4">
        <NuxtLink
          v-for="row in group.items"
          :key="row.slug"
          :to="{ params: { slug: row.slug }, name: group.route }"
          :title="row.name"
          class="text-neutral-600 transition-colors hover:text-blue-500 max-sm:flex max-sm:min-h-11 max-sm:items-center max-sm:rounded-xl max-sm:bg-neutral-50 max-sm:px-3 max-sm:py-2 max-sm:text-sm max-sm:wrap-anywhere dark:text-neutral-400"
        >
          {{ row.name }}
        </NuxtLink>
      </div>
    </section>
  </div>
</template>

<script setup>
import { useFuse } from '@vueuse/integrations/useFuse'
import SingleTemplate from "./SingleTemplate.vue"
import { refDebounced } from "@vueuse/core"
import { useTemplateMeta } from "~/composables/data/useTemplateMeta"

const props = defineProps({
  templates: {
    type: Array,
    default: () => [],
    required: true,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  showTypes: {
    type: Boolean,
    default: true,
  },
  filterTypes: {
    type: Boolean,
    default: true,
  },
  showIndustries: {
    type: Boolean,
    default: true,
  },
  filterIndustries: {
    type: Boolean,
    default: true,
  },
  gridClasses: {
    type: String,
    default: "grid-cols-1 mt-8 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4",
  },
})

const { industries: industriesMap, types: typesMap } = useTemplateMeta()

const industries = computed(() => [...industriesMap.values()])
const types = computed(() => [...typesMap.values()])

const search = ref("")
const debouncedSearch = refDebounced(search, 500)

const selectedType = ref("all")
const selectedIndustry = ref("all")

const categoryGroups = computed(() => [
  { title: "All Types", route: "templates-types-slug", items: types.value, show: props.showTypes },
  { title: "All Industries", route: "templates-industries-slug", items: industries.value, show: props.showIndustries },
].filter(group => group.show))

function filterOptions(label, items) {
  return [
    { name: label, value: "all" },
    ...items.map(item => ({ name: item.name, value: item.slug })),
  ]
}

const industriesOptions = computed(() => filterOptions("All Industries", industries.value))
const typesOptions = computed(() => filterOptions("All Types", types.value))

function matches(selected, categories) {
  return !selected || selected === "all" || categories?.includes(selected)
}

const filteredBase = computed(() => props.templates.filter(item =>
  (!props.filterTypes || matches(selectedType.value, item.types))
  && (!props.filterIndustries || matches(selectedIndustry.value, item.industries))
))

const { results: fuseResults } = useFuse(
  debouncedSearch,
  filteredBase,
  {
    fuseOptions: {
      keys: ["name", "slug", "description", "short_description"],
      threshold: 0.3,
      ignoreLocation: true,
      includeScore: false,
    },
    matchAllWhenSearchEmpty: true,
  }
)

const enrichedTemplates = computed(() => {
  const base = filteredBase.value
  const results = fuseResults.value
  return results && results.length > 0 ? results.map(r => r.item) : base
})
</script>
