<template>
  <section class="flex flex-col items-start justify-between gap-8 md:flex-row md:py-[92px]!">
    <div>
      <small>FAQ</small>
      <h2>{{ publicCopy('featureQuestions') }}</h2>
    </div>
    <div class="w-full md:w-[58%]">
      <details v-for="item in items" :key="item.question" class="group border-b border-slate-200">
        <summary class="flex cursor-pointer list-none items-center gap-4 py-[23px] text-lg font-medium group-first:pt-0 group-open:text-blue-600 [&::-webkit-details-marker]:hidden">
          {{ item.question }}
          <UIcon name="i-heroicons-plus" class="ml-auto size-5 shrink-0 text-blue-600 group-open:hidden" />
          <UIcon name="i-heroicons-minus" class="ml-auto hidden size-5 shrink-0 text-blue-600 group-open:block" />
        </summary>
        <p class="mt-0! mb-5.5">{{ item.answer }}</p>
      </details>
    </div>
  </section>
</template>

<script setup>
const props = defineProps({ items: { type: Array, required: true } })
const { publicCopy } = usePublicSite()

useJsonLd('feature-faq', buildSchemaGraph([buildFaqSchema(props.items)]))
</script>
