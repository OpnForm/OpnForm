<template>
  <section class="mx-auto max-w-[1092px] scroll-mt-20 border-t border-slate-200 py-10 sm:py-16 lg:py-[76px]">
    <p class="mb-3 font-medium text-blue-600">{{ eyebrow }}</p>
    <SiteSectionTitle compact>{{ title }}</SiteSectionTitle>
    <p class="mt-3 max-w-2xl text-base leading-relaxed text-pretty text-slate-600">{{ description }}</p>
    <slot name="before" />

    <PillarOptions
      v-model="selection"
      class="mt-6 hidden! w-fit md:flex!"
      :label="publicCopy('pillarCompareWith')"
      :options="choices.map(column => publicCopy('pillarVersus', { name: column.label }))"
    />
    <label class="mt-5 flex flex-wrap items-center gap-3 text-sm font-medium text-slate-700 md:hidden">
      {{ publicCopy('pillarCompareWith') }}
      <select v-model="selection" class="min-h-11 max-w-full rounded-lg border border-slate-300 bg-white px-2.5 text-base text-slate-950">
        <option v-for="(choice, i) in choices" :key="choice.label" :value="i">{{ choice.label }}</option>
      </select>
    </label>

    <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
      <table class="w-full table-fixed border-collapse text-left text-sm leading-5 text-slate-700 wrap-anywhere max-sm:block">
        <caption class="sr-only">{{ title }}</caption>
        <thead class="bg-slate-50 text-base text-slate-950 max-sm:block">
          <tr class="max-sm:grid max-sm:grid-cols-2">
            <th scope="col" class="hidden px-5 py-5 font-semibold sm:table-cell">{{ publicCopy('features') }}</th>
            <th
              v-for="(column, index) in columns"
              v-show="index === 0 || index === selection + 1"
              :key="column.label"
              scope="col"
              class="p-3 font-semibold sm:p-5 sm:text-lg"
              :class="{ 'bg-blue-100/70 text-blue-700': column.highlight }"
            >
              {{ column.label }}
            </th>
          </tr>
        </thead>
        <tbody class="max-sm:block">
          <tr
            v-for="row in rows"
            :key="row.label"
            class="border-t border-slate-200 max-sm:grid max-sm:grid-cols-2"
          >
            <th scope="row" class="col-span-2 px-3 py-2 align-top font-medium text-slate-950 max-sm:bg-slate-50 max-sm:text-center sm:p-5">
              {{ row.label }}
            </th>
            <td
              v-for="(value, index) in row.values"
              v-show="index === 0 || index === selection + 1"
              :key="columns[index].label"
              class="p-3 align-top sm:p-5"
              :class="{ 'bg-blue-50 text-blue-950': columns[index].highlight }"
            >
              <span class="sr-only sm:hidden">{{ columns[index].label }}</span>
              {{ value }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <details class="group mt-3 text-sm leading-5 text-slate-600">
      <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 font-medium hover:text-blue-700 [&::-webkit-details-marker]:hidden">
        {{ publicCopy('pillarDocumentation') }}
        <Icon name="i-heroicons-chevron-down" class="size-4 group-open:rotate-180" aria-hidden="true" />
      </summary>
      <p v-if="note" class="max-w-3xl text-pretty">{{ note }}</p>
      <div class="flex flex-wrap items-center gap-x-4">
        <a
          v-for="source in sources"
          :key="source.href"
          :href="source.href"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex min-h-11 items-center gap-1 font-medium text-blue-700 hover:underline"
        >
          {{ source.label }}
          <Icon name="i-heroicons-arrow-up-right" class="size-4 shrink-0" aria-hidden="true" />
        </a>
      </div>
    </details>
    <slot />
  </section>
</template>

<script setup>
const props = defineProps({
  eyebrow: { type: String, required: true },
  title: { type: String, required: true },
  description: { type: String, required: true },
  columns: { type: Array, required: true },
  rows: { type: Array, required: true },
  sources: { type: Array, required: true },
  note: { type: String, default: '' },
})

const { publicCopy } = usePublicSite()
const choices = computed(() => props.columns.slice(1))
const selection = ref(0)
</script>
