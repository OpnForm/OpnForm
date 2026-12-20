<template>
  <section class="mx-auto max-w-[1092px] scroll-mt-20 border-t border-slate-200 py-10 sm:py-16 lg:py-[76px]">
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
      <div>
        <p class="mb-3 text-sm font-medium text-blue-600 sm:text-base">{{ publicCopy('pillarFormBuilder') }}</p>
        <SiteSectionTitle compact>{{ publicCopy('pillarShowcase') }}</SiteSectionTitle>
      </div>
      <NuxtLink
        :to="publicPath({ name: 'features' })"
        class="inline-flex min-h-10 items-center gap-2 text-sm font-medium text-blue-700 hover:underline sm:text-base"
      >
        {{ publicCopy('exploreAllFeatures') }}
        <Icon name="i-heroicons-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
      </NuxtLink>
    </div>
    <div class="mt-6 grid gap-6 sm:mt-9 lg:grid-cols-3 lg:gap-8">
      <NuxtLink
        v-for="feature in features"
        :key="feature.title"
        :to="publicPath('/features/' + feature.slug)"
        class="group border-t border-slate-200 pt-5 hover:no-underline"
      >
        <h3 class="flex items-center gap-2.5 text-xl leading-tight font-semibold tracking-tight text-slate-950 group-hover:text-blue-700">
          <SiteFeatureIcon :icon="feature.icon" :color="feature.color" class="size-9! rounded-xl! [&>span]:size-5!" />
          {{ publicCopy(feature.title) }}
        </h3>
        <p class="mt-3 text-base leading-relaxed text-pretty text-slate-600">{{ publicCopy(feature.description) }}</p>
      </NuxtLink>
    </div>
  </section>
</template>

<script setup>
const { publicCopy, publicPath } = usePublicSite()
const features = [
  { icon: 'i-heroicons-cursor-arrow-rays', color: 'blue', title: 'pillarNoCode', description: 'pillarBuilder', slug: 'no-code-form-builder' },
  { icon: 'i-heroicons-inbox-stack', color: 'emerald', title: 'unlimitedSubmissions079c80', description: 'pillarResponses', slug: 'unlimited-submissions' },
  { icon: 'i-heroicons-bolt', color: 'violet', title: 'automations', description: 'pillarAutomations', slug: 'webhooks' },
]
</script>
