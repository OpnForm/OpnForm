<template>
  <section id="setup" class="scroll-mt-12">
    <div class="mb-7 flex flex-col gap-3 md:mb-9 md:flex-row md:items-end md:justify-between md:gap-8">
      <div>
        <small>{{ publicCopy('howItWorks') }}</small>
        <h2>{{ title }}</h2>
      </div>
      <a v-if="guide" :href="guide" class="inline-flex shrink-0 items-center gap-1 pb-1 font-medium text-blue-600">
        {{ publicCopy('setupGuide') }}
        <UIcon name="i-heroicons-arrow-up-right" class="size-4.5" />
      </a>
    </div>
    <div class="grid gap-8 md:grid-cols-3 md:gap-4 lg:gap-6.5">
      <article v-for="(step, index) in steps" :key="step.title" class="min-w-0">
        <FeatureIllustration :panel="step.panel" :index="index" />
        <h3 class="mt-6 flex items-center gap-2.5 text-xl leading-[1.23] font-semibold tracking-[-0.03em] lg:text-[21px]">
          <span class="grid size-7.5 shrink-0 place-items-center rounded-full bg-blue-50 text-base text-blue-600">{{ index + 1 }}</span>
          {{ step.title }}
        </h3>
        <p>{{ step.text }}</p>
      </article>
    </div>
  </section>
</template>

<script setup>
const props = defineProps({
  title: { type: String, required: true },
  guide: { type: String, default: '' },
  steps: { type: Array, required: true },
})

const { publicCopy } = usePublicSite()
useJsonLd('feature-setup', buildSchemaGraph([buildHowToSchema({
  name: props.title,
  steps: props.steps.map(step => step.text),
  path: useRoute().path,
})]))
</script>
