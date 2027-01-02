<template>
  <main class="min-w-0 flex-1 bg-white text-slate-900 wrap-anywhere">
    <MarketingHero
      :eyebrow="publicCopy('pillarOpenLabel')"
      :title="publicCopy('pillarOpenHeading')"
      :accent="publicCopy('pillarOpenAccent')"
      :description="publicCopy('pillarOpenSummary')"
    >
      <template #actions>
        <SiteButton :to="createFormTarget" :label="publicCopy('getStartedForFree')" trailing-icon="i-heroicons-arrow-right" />
        <PillarGithubBadge />
      </template>
      <template #visual>
        <PillarEditorDemo />
      </template>
    </MarketingHero>

    <div class="mx-auto w-[90%] max-w-[1092px]">
      <PillarHosting />
      <PillarSource />
      <MarketingProductShowcase id="product-showcase" />

      <PillarComparisonTable
        id="compare-builders"
        :eyebrow="publicCopy('pillarAlternatives')"
        :title="publicCopy('pillarCompareBuilders')"
        :description="publicCopy('pillarComparisonIntro')"
        :columns="openSourceCompetitors"
        :rows="getOpenSourceRows(publicCopy)"
        :sources="openSourceCompetitors"
        :note="publicCopy('pillarSources', { date: reviewedAt })"
      >
        <nav :aria-label="publicCopy('pillarDetailedComparisons')" class="mt-6">
          <h3 class="font-semibold">{{ publicCopy('pillarDetailedComparisons') }}</h3>
          <div class="mt-3 flex flex-wrap gap-2.5">
            <NuxtLink
              v-for="comparison in comparisons"
              :key="comparison.name"
              :to="publicPath({ name: comparison.name })"
              class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
            >
              {{ comparison.label }}
              <Icon name="i-heroicons-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
            </NuxtLink>
          </div>
        </nav>
      </PillarComparisonTable>

      <section id="enterprise-governance" class="grid scroll-mt-20 items-center gap-7 rounded-3xl bg-blue-50 p-5 sm:p-9 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16 lg:p-13">
        <div>
          <p class="mb-3 inline-flex items-center gap-2 font-medium text-blue-700">
            <Icon name="i-heroicons-shield-check" class="size-5" aria-hidden="true" />
            OpnForm Enterprise
          </p>
          <SiteSectionTitle compact>{{ publicCopy('pillarTeamAccess') }}</SiteSectionTitle>
          <p class="mt-4 leading-relaxed text-pretty text-slate-600">{{ publicCopy('pillarGovernance') }}</p>
          <SiteActions class="mt-5 sm:mt-7 sm:justify-start">
            <SiteButton :to="publicPath({ name: 'enterprise' })" :label="publicCopy('pillarExploreEnterprise')" trailing-icon="i-heroicons-arrow-right" />
            <NuxtLink :to="publicPath({ name: 'self-hosted-form-builder-license' })" class="inline-flex min-h-10 items-center gap-2 font-medium text-blue-700 hover:underline">
              {{ publicCopy('buyLicense') }}
              <Icon name="i-heroicons-arrow-right" class="size-4" aria-hidden="true" />
            </NuxtLink>
          </SiteActions>
        </div>
        <SiteFeatureList class="rounded-2xl bg-white p-5 shadow-sm shadow-blue-950/5 sm:p-7 sm:text-base" :features="benefits" />
      </section>
    </div>

    <FaqSection
      variant="split"
      :eyebrow="publicCopy('frequentlyAskedQuestions')"
      :title="publicCopy('openSourceSelfHosting')"
      :faqs="faqs"
      :default-open-index="-1"
      id-prefix="open-source-faq"
      @contact="openChat"
    />

    <MarketingCtaPanel
      soft
      :eyebrow="publicCopy('unlimitedFormsSubmissions')"
      :title="publicCopy('buildYourFirstFormToday')"
      :description="publicCopy('chooseManagedCloudHostingInFranceOr')"
    >
      <SiteButton :to="createFormTarget" :label="publicCopy('createAFreeForm')" trailing-icon="i-heroicons-arrow-right" />
      <SiteButton
        color="neutral"
        variant="outline"
        :to="opnformConfig.links.self_hosting"
        target="_blank"
        :label="publicCopy('viewSelfHostingDocs')"
        trailing-icon="i-heroicons-arrow-up-right"
      />
    </MarketingCtaPanel>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
import {
  detailedComparisons,
  getOpenSourceRows,
  openSourceCompetitors,
  saasComparisons,
} from '~/data/marketing/open-source-competitors'
import opnformConfig from '~/opnform.config.js'

definePageMeta({ layout: 'default' })
defineRouteRules({ swr: 3600 })

const { publicPath, publicCopy, publicFormatLocale } = usePublicSite()
const { isAuthenticated } = useIsAuthenticated()
const { openChat } = useCrisp()
// Cached HTML is shared by guests and signed-in visitors.
const mounted = useMounted()
const createFormTarget = computed(() => publicPath({ name: mounted.value && isAuthenticated.value ? 'forms-create' : 'forms-create-guest' }))
const title = publicCopy('pillarOpenTitle')
const description = publicCopy('pillarOpenIntro')
const comparisons = [...detailedComparisons, ...saasComparisons]
const benefits = ['advancedSsoSamlLdap', 'multiUserWithRolesPermissions', 'auditLogsComplianceFeatures', 'externalStorageSupport', 'prioritySupport'].map(key => publicCopy(key))
const reviewedAt = new Date('2026-08-23').toLocaleDateString(publicFormatLocale.value, { dateStyle: 'long', timeZone: 'UTC' })
const faqs = ['Source', 'Closest', 'Why', 'Free', 'Choice', 'Typeform', 'Check'].map(topic => ({
  question: publicCopy(`pillar${topic}Question`),
  answer: publicCopy(`pillar${topic}Answer`),
}))

useFormBuilderSeo({ title, description, faqs })
</script>
