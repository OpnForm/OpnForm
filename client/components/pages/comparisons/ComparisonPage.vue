<template>
  <div class="wrap-anywhere">
    <section class="bg-white">
      <div class="relative">
        <div class="py-9 sm:py-28 px-4 sm:px-8 lg:px-12 relative z-2">
          <SiteHero>
            <template #eyebrow>
              <div class="flex items-center justify-center gap-4">
                <div
                  class="size-12 sm:size-16 rounded-2xl bg-blue-500! shadow-sm flex items-center justify-center"
                >
                  <img
                    src="/img/logo.svg"
                    alt="OpnForm"
                    class="size-7 sm:size-9 filter-[sepia(1)_brightness(2)_saturate(0)]"
                  />
                </div>
                <div
                  class="text-xs leading-4 font-medium text-neutral-400 px-2 py-1"
                >
                  VS
                </div>
                <div
                  class="size-12 sm:size-16 rounded-2xl flex items-center justify-center"
                >
                  <Icon :name="competitorIcon" :class="competitorIconClass" class="size-12 sm:size-16" />
                </div>
              </div>
            </template>
            <template #title>{{ heroTitle }}</template>
            <template #description>
              <slot name="hero-subtitle">{{ publicCopy('comparisonHeroFreeForms') }}</slot>
            </template>
            <template #actions>
              <SiteButton
                :to="publicPath({
                  name: authenticated ? 'forms-create' : 'forms-create-guest',
                })"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
                :label="publicCopy('createFreeAccount')"
              />
              <SiteButton
                v-if="resolvedHeroSecondaryCtaTo"
                variant="outline"
                :to="resolvedHeroSecondaryCtaTo"
                :label="resolvedHeroSecondaryCtaLabel"
              />
            </template>
          </SiteHero>
        </div>
        <div
          class="pointer-events-none w-full h-full bg-linear-to-b from-white from-40% via-blue-50 via-65% to-white to-90% absolute inset-0"
        ></div>
      </div>
      <div class="relative">
        <div class="pt-1 pb-8 sm:pb-24 px-4 sm:px-8 lg:px-12 relative z-2">
          <div class="max-w-3xl mx-auto text-center">
            <h2
              class="text-2xl leading-8 font-semibold text-neutral-950"
            >
              {{ publicCopy('seeTheDifferenceTryItLive') }}
            </h2>
            <p
              class="mt-4 text-base font-medium leading-8 text-neutral-600"
            >
              {{ publicCopy('compareWithInteractiveDemo', { competitor: competitorName }) }}
            </p>
          </div>
          <LiveDemo
            class="mt-6 sm:mt-12"
            variant="comparison"
            :competitor-name="competitorName"
            :import-source="heroImportSource"
          />
        </div>
        <div
          class="pointer-events-none w-full h-full bg-linear-to-b from-white from-50% via-blue-50 via-70% to-white to-90% absolute inset-0"
        ></div>
      </div>
    </section>

    <SiteSection title-id="plan-comparison-title" :description="resolvedPlanComparisonSubtitle">
      <template #title>
        {{ resolvedPlanComparisonTitleLines[0] }}
        <br v-if="resolvedPlanComparisonTitleLines.length > 1" />
        {{ resolvedPlanComparisonTitleLines[1] }}
      </template>

      <ComparisonTable
        aria-labelledby="plan-comparison-title"
        :rows="freePlanComparison"
        :plans="[planLabel(opnformPlanLabel), planLabel(competitorPlanLabel)]"
        :competitor-name="competitorName"
        :competitor-icon="competitorIcon"
        :competitor-icon-class="competitorIconClass"
      />

      <div class="mt-7 flex items-center justify-center sm:mt-16">
        <SiteButton
          :to="publicPath({
            name: authenticated ? 'forms-create' : 'forms-create-guest',
          })"
          trailing-icon="i-heroicons-arrow-up-right-20-solid"
          :label="publicCopy('getStartedItSFree')"
        />
      </div>
    </SiteSection>

    <SiteSection>
      <template #title>{{ switchSectionTitle }}</template>
      <template #description>{{ competitorName }} {{ publicCopy('isBeautifulButOpnformIsPowerfulOpen') }}</template>

      <div class="grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        <SiteFeatureCard v-for="item in switchReasons" :key="item.title" v-bind="item" />
      </div>
    </SiteSection>

    <SiteSection
      title-id="comparison-features-title"
      :description="featureSectionSubtitle ?? publicCopy('comparisonFeatureSubtitle')"
    >
      <template #title>
        {{ publicCopy('featureByFeature') }}
        <br class="hidden sm:block" />
        {{ publicCopy('comparison') }}
      </template>

      <ComparisonTable
        aria-labelledby="comparison-features-title"
        :rows="featureComparison"
        :competitor-name="competitorName"
        :competitor-icon="competitorIcon"
        :competitor-icon-class="competitorIconClass"
      />
    </SiteSection>

    <SiteSection
      v-if="displayCompetitorPrice"
      :description="publicCopy('moveTheSliderToEstimateYourMonthly')"
    >
      <template #title>
        {{ publicCopy('seeTheRealCostAsYour') }}
        <br class="hidden sm:block" />
        {{ publicCopy('usageGrows') }}
      </template>

      <div class="max-w-3xl mx-auto">
        <div class="text-center text-xl leading-7 font-medium text-neutral-950">
          {{ publicCopy('expectedSubmissionsPerMonth') }}
        </div>

        <div class="mt-2 sm:mt-6">
          <input
            v-model.number="submissionsIndex"
            type="range"
            :aria-label="publicCopy('expectedSubmissionsPerMonth')"
            :aria-valuetext="formatSubmissionsLabel(submissionsPerMonth, submissionsIndex)"
            :min="0"
            :max="submissionOptions.length - 1"
            :step="1"
            class="block h-11 w-full cursor-pointer appearance-none rounded-full border-y-18 border-transparent bg-clip-padding sm:h-2 sm:border-0"
            :style="sliderStyle"
          />
        </div>

        <output class="block text-center text-lg font-semibold tabular-nums text-blue-700 sm:hidden">
          {{ formatSubmissionsLabel(submissionsPerMonth, submissionsIndex) }}
        </output>
        <div
          class="mt-2 hidden sm:grid grid-cols-11 gap-2 text-center text-xs sm:text-sm leading-5 font-medium text-neutral-600"
        >
          <div
            v-for="(val, idx) in submissionOptions"
            :key="val"
            class="flex flex-col items-center"
          >
            <div class="h-3 w-px bg-neutral-300" />
            <div class="mt-2 whitespace-nowrap">
              {{ formatSubmissionsLabel(val, idx) }}
            </div>
          </div>
        </div>
      </div>

      <div class="mt-5 sm:mt-12 grid grid-cols-2 gap-3 sm:gap-6 max-w-xl mx-auto">
        <div
          v-for="product in comparedPrices"
          :key="product.name"
          class="rounded-2xl border border-neutral-200 bg-neutral-50 px-2 py-4 text-center sm:rounded-3xl sm:p-6"
        >
          <div class="font-medium text-neutral-950 sm:text-2xl">{{ product.name }}</div>
          <div class="mt-2 text-xl font-semibold tracking-tight text-neutral-950 sm:text-4xl">
            {{ formatPublicUsd(product.price) }}
          </div>
        </div>
      </div>

      <div
        class="mt-6 text-center text-xl font-medium leading-7 text-neutral-950"
      >
        {{ publicCopy('youSave') }} {{ formatPublicUsd(monthlySavings) }} {{ publicCopy('perMonthWithOpnform') }}
      </div>
    </SiteSection>

    <SiteSection>
      <template #title>
        {{ publicCopy('integrationsThat') }}
        <br class="hidden sm:block" />
        {{ publicCopy('workForYou') }}
      </template>
      <template #description>
        {{ publicCopy('connectOpnformToYourFavoriteToolsIn') }}
        <span class="mt-4 block">
          {{ publicCopy('syncFormDataAutomaticallyWithEmailGoogle') }}
          <br class="hidden sm:block" />
          {{ publicCopy('viaWebhooksAndAutomationPlatforms') }}
        </span>
      </template>

      <SiteIntegrationLogos class="mx-auto" comparison />
    </SiteSection>

    <SiteSection
      id="data-residency"
      :description="publicCopy('builtForTeamsEnterprisesAndDevelopersWho')"
    >
      <template #title>
        {{ publicCopy('privacyFirstAnd') }}
        <br class="hidden sm:block" />
        {{ publicCopy('openByDesign') }}
      </template>

      <div class="grid gap-4 sm:gap-6 md:grid-cols-2">
        <SiteFeatureCard v-for="item in privacyFeatures" :key="item.title" v-bind="item" />
      </div>
    </SiteSection>

    <FaqSection
      :title="`${competitorName} Alternative FAQ`"
      :description="`Clear answers for teams comparing ${competitorName} and OpnForm.`"
      :faqs="resolvedComparisonFaqs"
      :show-contact="false"
      id-prefix="comparison-faq-answer"
    />

    <section class="sm:py-28 sm:px-8 lg:px-12 bg-white">
      <Testimonials />
    </section>

    <OpenFormFooter />
  </div>
</template>

<script setup>
import LiveDemo from "~/components/pages/welcome/LiveDemo.vue"
import Testimonials from "~/components/pages/welcome/Testimonials.vue"
import { useIsAuthenticated } from "~/composables/useIsAuthenticated.js"

const { publicCopy, publicPath, publicFormImportPath, formatPublicUsd, publicFormatLocale } = usePublicSite()

const props = defineProps({
  competitorName: {
    type: String,
    required: true,
  },
  competitorIcon: {
    type: String,
    required: true,
  },
  competitorIconClass: {
    type: String,
    default: null,
  },
  heroTitle: {
    type: String,
    required: true,
  },
  /** Overrides default: `Have a {competitor} URL? Import it now` */
  heroSecondaryCtaLabel: {
    type: String,
    default: null,
  },
  heroSecondaryCtaTo: {
    type: [String, Object],
    default: null,
  },
  heroImportSource: {
    type: String,
    default: null,
  },
  opnformPlanLabel: {
    type: String,
    default: "Free",
  },
  competitorPlanLabel: {
    type: String,
    default: "Free",
  },
  planComparisonTitle: {
    type: String,
    default: null,
  },
  planComparisonSubtitle: {
    type: String,
    default: null,
  },
  featureSectionSubtitle: {
    type: String,
    default: null,
  },
  freePlanComparison: {
    type: Array,
    required: true,
  },
  switchReasons: {
    type: Array,
    required: true,
  },
  featureComparison: {
    type: Array,
    required: true,
  },
  comparisonFaqs: {
    type: Array,
    default: null,
  },
  getCompetitorPrice: {
    type: Function,
    default: null,
  },
})

const { isAuthenticated: authenticated } = useIsAuthenticated()
const route = useRoute()

const switchSectionTitle = computed(
  () => publicCopy('whySwitchToOpnform', { competitor: props.competitorName }),
)

const defaultComparisonFaqs = computed(() => [
  {
    question: "Is OpnForm open source?",
    answer:
      "Yes. OpnForm is an open-source form builder. You can use the managed cloud service or self-host the core product when you need more control.",
  },
  {
    question: "Can I self-host OpnForm?",
    answer:
      "Yes. OpnForm can be self-hosted. The Community self-hosted edition includes the core product, while self-hosted Enterprise unlocks advanced team, identity, and governance features.",
  },
  {
    question: `Is OpnForm a good alternative to ${props.competitorName}?`,
    answer:
      `OpnForm is a good alternative to ${props.competitorName} if you want unlimited submissions, open-source transparency, API/webhooks, and deployment control. ${props.competitorName} may still be a better fit if your team relies on its specific ecosystem or templates.`,
  },
  {
    question: `Can I migrate forms from ${props.competitorName} to OpnForm?`,
    answer:
      `You can recreate forms in OpnForm using templates, imports when available, or the form builder. Some ${props.competitorName}-specific logic or integrations may need to be configured manually.`,
  },
  {
    question: "Does OpnForm include unlimited submissions?",
    answer:
      "Yes. OpnForm includes unlimited submissions on all plans, including the Free plan.",
  },
])

const resolvedComparisonFaqs = computed(() =>
  props.comparisonFaqs && props.comparisonFaqs.length > 0
    ? props.comparisonFaqs
    : defaultComparisonFaqs.value,
)

const comparisonSchema = computed(() => buildSchemaGraph([
  buildWebPageSchema({
    name: props.heroTitle,
    description: `Compare OpnForm and ${props.competitorName} for pricing, features, integrations, privacy, and open-source deployment control.`,
    path: route.path,
  }),
  buildBreadcrumbSchema([
    { name: "Home", path: "/" },
    { name: props.heroTitle, path: route.path },
  ]),
  buildFaqSchema(resolvedComparisonFaqs.value),
]))

useJsonLd("comparison-schema", comparisonSchema)

const resolvedPlanComparisonTitle = computed(
  () =>
    props.planComparisonTitle ??
    publicCopy('compareFreePlans', { competitor: props.competitorName }),
)

const resolvedPlanComparisonTitleLines = computed(() =>
  resolvedPlanComparisonTitle.value.split("\n"),
)

const resolvedPlanComparisonSubtitle = computed(
  () =>
    props.planComparisonSubtitle ??
    publicCopy('defaultPlanComparisonSubtitle'),
)

const resolvedHeroSecondaryCtaLabel = computed(
  () =>
    props.heroSecondaryCtaLabel ??
    publicCopy('importCompetitorForm', { competitor: props.competitorName }),
)

const planTranslations = { Free: 'freePlanName', 'Self-hosted': 'selfHostedPlanName' }
const planLabel = label => planTranslations[label] ? publicCopy(planTranslations[label]) : label

const resolvedHeroSecondaryCtaTo = computed(() => {
  if (props.heroSecondaryCtaTo) {
    return props.heroSecondaryCtaTo
  }

  if (!props.heroImportSource) {
    return null
  }

  return publicFormImportPath(props.heroImportSource, authenticated.value)
})

const privacyFeatures = [
  {
    icon: "i-heroicons-globe-europe-africa",
    title: publicCopy('hostedInFrance'),
    description: publicCopy('enterpriseCloudLocation'),
    to: publicPath({ name: 'enterprise', hash: '#data-residency' }),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('openSource650fab'),
    description:
      publicCopy('selfHostOpnformOrUseOurManaged'),
  },
  {
    icon: "i-heroicons-check-badge",
    title: publicCopy('enterpriseReady'),
    description:
      publicCopy('ssoApiAccessCustomSlasAndAdvanced'),
  },
  {
    icon: "i-heroicons-shield-check",
    title: publicCopy('transparency'),
    description:
      publicCopy('noTrackingPixelsNoHiddenAnalyticsJust'),
  },
]


const displayCompetitorPrice = computed(() => Boolean(props.getCompetitorPrice))

const submissionOptions = [
  100, 250, 500, 1000, 2500, 5000, 7500, 10000, 15000, 20000, 25000,
]
const submissionsIndex = ref(7)

const submissionsPerMonth = computed(
  () => submissionOptions[submissionsIndex.value] ?? 10000,
)
const sliderPercent = computed(
  () => (submissionsIndex.value / (submissionOptions.length - 1)) * 100,
)
const sliderStyle = computed(() => ({
  backgroundImage: `linear-gradient(to right, #2563eb 0%, #2563eb ${sliderPercent.value}%, #f3f4f6 ${sliderPercent.value}%, #f3f4f6 100%)`,
}))

function formatSubmissionsLabel(value, idx) {
  const formatted = new Intl.NumberFormat(publicFormatLocale.value).format(value)
  return idx === submissionOptions.length - 1 ? `${formatted}+` : formatted
}

const opnformPrice = computed(() => 0)
const competitorPrice = computed(() =>
  props.getCompetitorPrice(submissionsPerMonth.value),
)
const comparedPrices = computed(() => [
  { name: 'OpnForm', price: opnformPrice.value },
  { name: props.competitorName, price: competitorPrice.value },
])
const monthlySavings = computed(() =>
  Math.max(0, competitorPrice.value - opnformPrice.value),
)
</script>
