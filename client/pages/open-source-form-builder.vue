<template>
  <main class="min-w-0 flex-1 bg-white">
    <MarketingHero
      :title="title"
      :description="description"
      image="/img/pages/open-source-form-builder/hero-open-source-builder-code-github"
      :widths="[512, 768, 1024]"
    >
      <template #eyebrow><PillarGithubBadge /></template>
      <template #actions>
        <SiteButton :to="createFormTarget" :label="publicCopy('createAFreeForm')" trailing-icon="i-heroicons-arrow-right" />
        <SiteButton
          color="neutral"
          variant="outline"
          :to="opnformConfig.links.github_url"
          target="_blank"
          icon="i-heroicons-code-bracket"
          :label="publicCopy('pillarSource')"
        />
      </template>
    </MarketingHero>

    <MarketingProductShowcase id="product-showcase" />
    <PillarHosting />

    <PillarComparisonTable
      id="compare-builders"
      :title="publicCopy('pillarCompareBuilders')"
      :description="publicCopy('pillarComparisonIntro')"
      :columns="openSourceCompetitors"
      :rows="getOpenSourceRows(publicCopy)"
      :sources="openSourceCompetitors"
      :note="publicCopy('pillarSources', { date: reviewedAt })"
    >
      <div class="mt-6 grid gap-3 sm:mt-10 sm:gap-5 lg:grid-cols-3">
        <SiteFeatureCard
          v-for="comparison in detailedComparisons"
          :key="comparison.name"
          :title="`OpnForm vs ${comparison.label}`"
          :description="publicCopy(comparison.description)"
          :to="publicPath({ name: comparison.name })"
          :icon="comparison.icon"
          color="blue"
        />
      </div>
      <nav :aria-label="publicCopy('featureComparison')" class="mt-5 flex flex-wrap justify-center gap-x-5 sm:mt-8">
        <NuxtLink
          v-for="comparison in saasComparisons"
          :key="comparison.name"
          :to="publicPath({ name: comparison.name })"
          class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-blue-700 hover:underline"
        >
          OpnForm vs {{ comparison.label }}
          <UIcon name="i-heroicons-arrow-right" class="size-4" aria-hidden="true" />
        </NuxtLink>
      </nav>
    </PillarComparisonTable>

    <section id="enterprise-governance" class="scroll-mt-20 bg-neutral-950 px-4 py-9 text-white sm:px-8 sm:py-16 lg:px-12">
      <div class="mx-auto grid max-w-266 items-center gap-8 lg:grid-cols-2">
        <div>
          <p class="mb-3 font-medium text-blue-300">OpnForm Enterprise</p>
          <SiteSectionTitle inverse>{{ publicCopy('featuresForEnterpriseTeams') }}</SiteSectionTitle>
          <p class="mt-4 leading-6 text-pretty text-neutral-300 sm:leading-7">{{ publicCopy('pillarGovernance') }}</p>
          <SiteFeatureList inverse class="mt-5 sm:text-base" :features="benefits" />
          <SiteActions class="mt-6 sm:mt-8 sm:justify-start">
            <SiteButton :to="publicPath({ name: 'enterprise' })" :label="publicCopy('enterprise')" trailing-icon="i-heroicons-arrow-right" />
            <SiteButton
              :to="publicPath({ name: 'self-hosted-form-builder-license' })"
              :label="publicCopy('buyLicense')"
              inverse
            />
          </SiteActions>
        </div>
        <img
          src="/img/pages/open-source-form-builder/enterprise-governance-960.webp"
          srcset="/img/pages/open-source-form-builder/enterprise-governance-640.webp 640w, /img/pages/open-source-form-builder/enterprise-governance-960.webp 960w, /img/pages/open-source-form-builder/enterprise-governance-1254.webp 1254w"
          sizes="(min-width: 1024px) 516px, 0px"
          alt=""
          width="1254"
          height="1254"
          loading="lazy"
          decoding="async"
          class="hidden w-full lg:block"
        />
      </div>
    </section>

    <FaqSection
      variant="split"
      eyebrow="FAQ"
      :title="publicCopy('openSourceSelfHosting')"
      :faqs="faqs"
      id-prefix="open-source-faq"
      @contact="openChat"
    />

    <MarketingCtaPanel
      :eyebrow="publicCopy('unlimitedFormsSubmissions')"
      :title="publicCopy('buildYourFirstFormToday')"
      :description="publicCopy('chooseManagedCloudHostingInFranceOr')"
    >
      <SiteButton inverse :to="createFormTarget" :label="publicCopy('createAFreeForm')" />
      <SiteButton
        color="neutral"
        :to="opnformConfig.links.self_hosting"
        target="_blank"
        :label="publicCopy('viewSelfHostingDocs')"
        trailing-icon="i-heroicons-arrow-up-right"
        class="bg-blue-950 text-white hover:bg-blue-900"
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
const createFormTarget = computed(() => publicPath({ name: isAuthenticated.value ? 'forms-create' : 'forms-create-guest' }))
const title = publicCopy('pillarOpenTitle')
const description = publicCopy('pillarOpenIntro')
const benefits = ['advancedSsoSamlLdap', 'multiUserWithRolesPermissions', 'auditLogsComplianceFeatures', 'externalStorageSupport', 'prioritySupport'].map(key => publicCopy(key))
const reviewedAt = new Date('2026-08-23').toLocaleDateString(publicFormatLocale.value, { dateStyle: 'long', timeZone: 'UTC' })
const faqs = ['Source', 'Closest', 'Why', 'Free', 'Choice', 'Typeform', 'Check'].map(topic => ({
  question: publicCopy(`pillar${topic}Question`),
  answer: publicCopy(`pillar${topic}Answer`),
}))

useFormBuilderSeo({ title, description, faqs })
</script>
