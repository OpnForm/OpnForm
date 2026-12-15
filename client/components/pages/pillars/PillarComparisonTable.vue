<template>
  <SiteSection compact :description="description">
    <template #title>{{ title }}</template>
    <slot name="before" />
    <table class="w-full table-fixed border-separate border-spacing-0 rounded-2xl border border-neutral-200 text-left text-sm leading-5 text-neutral-700 shadow-xs wrap-anywhere max-lg:block">
      <caption class="sr-only">{{ title }}</caption>
      <thead class="sticky top-0 z-10 rounded-t-2xl bg-white max-lg:block">
        <tr class="max-lg:grid max-lg:grid-cols-2">
          <th scope="col" class="border-b border-neutral-200 px-3 text-neutral-950 max-lg:hidden">
            {{ publicCopy('features') }}
          </th>
          <th
            v-for="(column, index) in columns"
            :key="column.label"
            scope="col"
            class="flex min-h-16 items-center gap-2 border-b border-neutral-200 px-2 py-2 text-base font-semibold text-neutral-950 lg:table-cell lg:px-3 lg:py-5"
            :class="{
              'max-lg:hidden': index > 1,
              'max-lg:rounded-tl-2xl max-lg:pl-3': index === 0,
              'max-lg:rounded-tr-2xl': index === 1,
              'lg:rounded-tr-2xl': index === columns.length - 1,
              'lg:bg-blue-50': column.highlight,
              'max-lg:bg-blue-50': columns[index === 1 ? selection : index].highlight,
            }"
          >
            <span :class="{ 'max-lg:hidden': index > 0 }">{{ column.label }}</span>
            <div v-if="index === 1" class="relative w-full lg:hidden">
              <select
                v-model="selection"
                :aria-label="publicCopy('pillarCompareWith')"
                class="min-h-11 w-full appearance-none rounded-xl border border-neutral-300 bg-white pr-7 pl-2 text-base font-semibold text-neutral-950 focus-visible:outline-2 focus-visible:outline-blue-600"
              >
                <option v-for="(choice, i) in columns.slice(1)" :key="choice.label" :value="i + 1">
                  {{ choice.label }}
                </option>
              </select>
              <UIcon name="i-heroicons-chevron-down" class="pointer-events-none absolute top-3.5 right-2 size-4" aria-hidden="true" />
            </div>
          </th>
        </tr>
      </thead>
      <tbody class="max-lg:block">
        <tr
          v-for="row in rows"
          :key="row.label"
          class="max-lg:grid max-lg:grid-cols-2 last:[&>td]:border-b-0 lg:last:[&>th]:border-b-0"
        >
          <th
            scope="row"
            class="col-span-2 px-3 py-2 font-semibold text-neutral-950 max-lg:bg-neutral-50 max-lg:text-center max-lg:text-[13px] lg:border-b lg:border-neutral-200 lg:p-3 lg:align-top"
          >
            {{ row.label }}
          </th>
          <td
            v-for="(value, index) in row.values"
            :key="columns[index].label"
            class="border-b border-neutral-200 px-3 py-2.5 align-top lg:py-4"
            :class="{
              'bg-blue-50/60 text-blue-950': columns[index].highlight,
              'max-lg:hidden': index > 0 && index !== selection,
            }"
          >
            <span class="sr-only lg:hidden">{{ columns[index].label }}</span>
            {{ value }}
          </td>
        </tr>
      </tbody>
    </table>
    <div class="mt-4 text-sm leading-5 text-neutral-600 sm:mt-6">
      <p v-if="note" class="max-w-3xl text-pretty">{{ note }}</p>
      <div class="flex flex-wrap items-center gap-x-4">
        <a
          v-for="source in sources"
          :key="source.href"
          :href="source.href"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex min-h-11 items-center gap-1 font-medium text-neutral-700 hover:text-blue-700"
        >
          {{ source.label }}
          <UIcon name="i-heroicons-arrow-up-right" class="size-4" aria-hidden="true" />
        </a>
      </div>
    </div>
    <slot />
  </SiteSection>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, required: true },
  columns: { type: Array, required: true },
  rows: { type: Array, required: true },
  sources: { type: Array, required: true },
  note: { type: String, default: '' },
})

const { publicCopy } = usePublicSite()
const selection = ref(1)
</script>
