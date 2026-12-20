<template>
  <section id="data-residency" class="mx-auto max-w-[1092px] scroll-mt-20 pt-9 pb-10 sm:pt-14 sm:pb-16">
    <CloudDataResidency
      compact
      :eyebrow="publicCopy('pillarDataResidency')"
      :title="publicCopy(selfHosted ? 'pillarRegionTitle' : 'pillarCloudTitle')"
      :description="publicCopy(selfHosted ? 'pillarRegionBody' : 'pillarCloudDescription')"
    >
      <p class="mt-4 text-sm leading-5 text-pretty text-slate-500">{{ publicCopy('pillarIntegrationNote') }}</p>
    </CloudDataResidency>
    <div class="mt-6 grid gap-6 sm:mt-8 sm:grid-cols-2 sm:gap-9">
      <div v-for="option in options" :key="option.title" class="border-t border-slate-200 pt-5">
        <Icon :name="option.icon" class="size-6" :class="option.color" aria-hidden="true" />
        <h3 class="mt-2 text-xl font-semibold tracking-tight text-slate-950">{{ option.title }}</h3>
        <p class="mt-2 max-w-lg text-base leading-relaxed text-pretty text-slate-600">{{ publicCopy(option.body) }}</p>
        <NuxtLink :to="option.to" class="mt-2 inline-flex min-h-10 items-center gap-1.5 font-medium text-blue-700 hover:underline">
          {{ publicCopy(option.link) }}
          <Icon name="i-heroicons-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
        </NuxtLink>
      </div>
    </div>
  </section>
</template>

<script setup>
const props = defineProps({ selfHosted: Boolean })
const { publicCopy, publicPath } = usePublicSite()
const options = computed(() => [
  {
    icon: 'i-heroicons-cloud',
    color: 'text-blue-600',
    title: 'OpnForm Cloud',
    body: 'pillarManagedDescription',
    link: 'pillarCloudPlans',
    to: publicPath({ name: 'pricing' }),
  },
  {
    icon: 'i-heroicons-server-stack',
    color: 'text-emerald-600',
    title: publicCopy('selfHosting'),
    body: 'pillarOperator',
    link: props.selfHosted ? 'pillarViewEditions' : 'exploreSelfHosting',
    to: props.selfHosted ? '#editions' : publicPath({ name: 'self-hosted-form-builder' }),
  },
])
</script>
