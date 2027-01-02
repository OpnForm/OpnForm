<template>
  <table class="w-full table-fixed border-separate border-spacing-0 rounded-2xl border border-neutral-200 bg-white max-md:block">
    <thead class="sticky top-0 z-10 rounded-t-2xl bg-white max-md:block">
      <tr class="max-md:grid max-md:grid-cols-2">
        <th class="w-[36%] border-b border-neutral-200 max-md:hidden" />
        <th
          v-for="(brand, index) in ['OpnForm', competitorName]"
          :key="brand"
          scope="col"
          class="border-b border-neutral-200 px-2 py-3 text-center text-sm font-semibold text-neutral-950 sm:py-5 sm:text-lg"
          :class="index === 0 ? 'border-b-2 border-blue-500' : ''"
        >
          <div class="flex items-center justify-center gap-2">
            <img v-if="index === 0" src="/img/logo.svg" alt="" class="size-5 shrink-0 sm:size-7" />
            <Icon v-else :name="competitorIcon" :class="competitorIconClass" class="size-5 shrink-0 sm:size-7" />
            <span class="min-w-0 wrap-anywhere">{{ brand }}</span>
          </div>
          <div v-if="plans" class="mt-1 text-xs font-medium text-neutral-600 sm:text-sm">
            {{ plans[index] }}
          </div>
        </th>
      </tr>
    </thead>
    <tbody class="max-md:block">
      <tr
        v-for="row in rows"
        :key="row.label"
        class="last:rounded-b-2xl even:bg-neutral-50 max-md:grid max-md:grid-cols-2 max-md:gap-y-2 max-md:py-3"
      >
        <th scope="row" class="col-span-full px-3 text-sm leading-5 font-semibold text-neutral-900 md:p-5 md:text-left md:text-base md:font-medium">
          {{ row.label }}
        </th>
        <td
          v-for="(value, index) in row.cells"
          :key="index"
          class="flex-none px-3 text-center text-sm leading-5 text-pretty text-neutral-700 md:p-5 md:text-base"
          :class="index === 1 ? 'border-l border-neutral-200' : ''"
        >
          <template v-if="typeof value === 'boolean' || value === 'Y' || value === 'N'">
            <span class="sr-only">{{ publicCopy(isIncluded(value) ? 'included' : 'notIncluded') }}</span>
            <UIcon
              :name="isIncluded(value) ? 'i-heroicons-check' : 'i-heroicons-x-mark'"
              class="mx-auto block size-5"
              :class="isIncluded(value) ? 'text-emerald-600' : 'text-neutral-400'"
              aria-hidden="true"
            />
          </template>
          <template v-else>{{ value }}</template>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
defineProps({
  rows: { type: Array, required: true },
  competitorName: { type: String, required: true },
  competitorIcon: { type: String, required: true },
  competitorIconClass: { type: String, default: null },
  plans: { type: Array, default: null },
})

const { publicCopy } = usePublicSite()

function isIncluded(value) {
  return value === true || value === 'Y'
}
</script>
