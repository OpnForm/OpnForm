<template>
  <div class="min-w-0 flex-1 wrap-anywhere">
    <section
      class="relative bg-linear-to-b from-white to-blue-50/60 py-9 sm:to-neutral-100 sm:py-16 lg:py-20 xl:py-24"
    >
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 hidden bg-[url('/img/pages/ai_form_builder/background-pattern.svg')] bg-cover bg-top sm:block"
      />

      <div class="px-4 sm:px-8 lg:px-12 max-w-7xl mx-auto relative">
        <SiteHero>
          <template #title>
            {{ publicCopy('sayGoodbyeToTediousFormBuildingWith') }}
            <span class="bg-linear-to-r from-blue-600 to-blue-400 bg-clip-text text-transparent lg:block">
              {{ publicCopy('aiPoweredFeature') }}
            </span>
          </template>
          <template #description>{{ publicCopy('easilyGenerateAFullyWorkingFormIn') }}</template>
          <template #actions>
            <SiteButton
              :to="createFormPath"
              trailing-icon="i-heroicons-arrow-right"
              :label="publicCopy('getStartedForFree')"
            />
          </template>
        </SiteHero>

        <div class="max-w-6xl mx-auto mt-7 sm:mt-16">
          <div class="rounded-xl bg-blue-900/5 p-1.5 ring ring-inset ring-blue-900/10 backdrop-blur-xs sm:-m-2 sm:p-2 lg:-m-4 lg:rounded-2xl lg:p-4">
            <video
              ref="demoVideo"
              class="aspect-video w-full rounded-lg shadow-xl shadow-blue-600/10 ring ring-blue-900/10"
              poster="/img/pages/ai_form_builder/demo.svg"
              preload="none"
              :aria-label="publicCopy('freeAiFormBuilder')"
              controls
              playsinline
              loop
              muted
            >
              <source
                src="/video/opnform-ai.mp4"
                type="video/mp4"
              >

              {{ publicCopy('thisBrowserDoesNotDisplayTheVideo') }}
            </video>
          </div>
        </div>

        <div class="mx-auto mt-7 grid max-w-lg gap-5 sm:mt-16 sm:gap-10 lg:max-w-5xl lg:grid-cols-3">
          <div v-for="benefit in benefits" :key="benefit.icon" class="flex items-start gap-4">
            <img class="size-10 shrink-0 sm:size-12" :src="benefit.icon" alt="">
            <div>
              <p class="font-semibold text-neutral-950">{{ benefit.title }}</p>
              <p class="mt-2 text-[15px] leading-6 text-neutral-600 sm:text-base sm:leading-7">{{ benefit.description }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <div class="px-4 sm:px-8 lg:px-12">
      <ChatgptPluginPromo />
    </div>

    <SiteSection
      :eyebrow="publicCopy('howDoesItWork')"
      :description="publicCopy('buildingFormsHasNeverBeenEasier')"
    >
      <template #title>{{ publicCopy('saveHoursInJustAFewClicks') }}</template>

      <ol class="mx-auto max-w-md space-y-9 text-center sm:space-y-16 lg:max-w-none lg:space-y-20 lg:text-left">
        <li
          v-for="(step, index) in steps"
          :key="step.title"
          class="flex flex-col gap-4 sm:gap-8 lg:flex-row lg:items-center lg:gap-12"
          :class="{ 'lg:flex-row-reverse': index % 2 }"
        >
          <img
            class="w-full min-w-0 rounded-2xl bg-neutral-100 shadow-xs ring ring-neutral-200 lg:flex-1"
            :src="step.image"
            width="528"
            height="396"
            alt=""
            loading="lazy"
            decoding="async"
          >
          <span
            aria-hidden="true"
            class="hidden size-16 place-items-center rounded-full border-2 border-blue-200 bg-blue-50 text-2xl font-semibold text-blue-600 xl:grid"
          >{{ index + 1 }}</span>
          <div class="min-w-0 lg:flex-1">
            <img class="hidden h-16 w-auto lg:block" width="49" height="48" :src="step.icon" alt="" loading="lazy">
            <h3 class="text-2xl font-semibold tracking-tight text-balance text-neutral-950 sm:text-3xl lg:mt-8 lg:text-4xl">
              {{ step.title }}
            </h3>
            <p class="mt-2 text-base leading-6 text-pretty text-neutral-600 sm:mt-4 sm:text-lg sm:leading-8">
              {{ step.description }}
            </p>
          </div>
        </li>
      </ol>
    </SiteSection>

    <section class="bg-linear-to-b from-neutral-100 to-white px-4 py-10 sm:px-8 sm:py-16 lg:px-12 lg:py-20">
      <div class="mx-auto max-w-3xl text-center">
        <div class="mb-8 flex justify-center gap-8 sm:mb-12">
          <img
            v-for="icon in ['email-input', 'radio-buttons', 'textarea']"
            :key="icon"
            width="48" height="48"
            :src="'/img/pages/ai_form_builder/icon-' + icon + '.svg'"
            loading="lazy"
            alt=""
          >
        </div>
        <SiteSectionTitle>
          {{ publicCopy('createBeautifulFormsAndShareThemAnywhere') }}
        </SiteSectionTitle>
        <p class="mt-4 text-base leading-7 text-pretty text-neutral-600 sm:text-xl sm:leading-8">
          {{ publicCopy('aiFormBuilderStartCopy') }}
          <span class="text-blue-600">{{ publicCopy('aiFormBuilderStartFree') }}</span>
        </p>
        <SiteButton
          class="mt-8"
          :to="createFormPath"
          trailing-icon="i-heroicons-arrow-right"
          :label="publicCopy('getStartedForFree')"
        />
        <ul class="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-4 text-sm font-medium text-neutral-900 sm:mt-12">
          <li v-for="item in ['noDesignSkillsRequired', 'setupInMinutes', 'freePlanAvailable']" :key="item" class="flex items-center gap-2">
            <UIcon name="i-heroicons-check-20-solid" class="size-5 shrink-0 text-emerald-600" aria-hidden="true" />
            {{ publicCopy(item) }}
          </li>
        </ul>
      </div>
    </section>

    <OpenFormFooter />
  </div>
</template>

<script setup>

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  middleware: ['root-redirect','self-hosted']
})
useOpnSeoMeta({
  title: publicCopy('freeAiFormBuilder'),
  description:
    publicCopy('transformYourIdeasIntoFullyFunctionalForms'),
})
defineRouteRules({
  swr: 3600,
})

const { isAuthenticated: authenticated } = useIsAuthenticated()
const createFormPath = computed(() => publicPath({ name: authenticated.value ? 'forms-create' : 'forms-create-guest' }))
const demoVideo = useTemplateRef('demoVideo')

const benefits = [
  {
    icon: '/img/pages/ai_form_builder/icon-fast.svg',
    title: publicCopy('fasterThanEver'),
    description: publicCopy('saveTimeAndEffortByGeneratingA'),
  },
  {
    icon: '/img/pages/ai_form_builder/icon-customization.svg',
    title: publicCopy('customizations'),
    description: publicCopy('customizeYourFormToYourExactSpecifications'),
  },
  {
    icon: '/img/pages/ai_form_builder/icon-browser.svg',
    title: publicCopy('noCodingKnowledgeRequired'),
    description: publicCopy('noCodingKnowledgeRequiredAndItS'),
  },
]

const steps = [
  {
    image: '/img/pages/ai_form_builder/step-1.svg',
    icon: '/img/pages/ai_form_builder/icon-create.svg',
    title: publicCopy('buildingFormsMadeEasy'),
    description: publicCopy('opnformSEasyToUseOnlineForm'),
  },
  {
    image: '/img/pages/ai_form_builder/step-2.svg',
    icon: '/img/pages/ai_form_builder/icon-customization.svg',
    title: publicCopy('customizedFormsWorkWonders'),
    description: publicCopy('didYouKnowThatGoodLookingForms'),
  },
  {
    image: '/img/pages/ai_form_builder/step-3.svg',
    icon: '/img/pages/ai_form_builder/icon-share.svg',
    title: publicCopy('shareYourFormsAnywhere'),
    description: publicCopy('youCanShareYourFormsAnywhereUsing'),
  },
]

onMounted(() => {
  if (!window.matchMedia('(min-width: 640px) and (prefers-reduced-motion: no-preference)').matches) return
  demoVideo.value?.play().catch(() => {
    // Keep the poster and native controls available if the browser blocks playback.
  })
})
</script>
