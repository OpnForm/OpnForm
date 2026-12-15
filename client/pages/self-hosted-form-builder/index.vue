<template>
  <main class="min-w-0 flex-1 bg-white">
    <MarketingHero
      :title="publicCopy('pillarSelfHeading')"
      :accent="publicCopy('pillarSelfAccent')"
      :description="publicCopy('pillarSelfSummary')"
    >
      <template #eyebrow>
        <NuxtLink
          :to="publicPath({ name: 'open-source-form-builder' })"
          class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white px-3.5 py-2 text-sm font-medium text-blue-700 hover:border-blue-400"
        >
          <UIcon name="i-heroicons-code-bracket" class="size-4 shrink-0" aria-hidden="true" />
          {{ publicCopy('openSource6cc336') }} · AGPLv3
        </NuxtLink>
      </template>
      <template #actions>
        <SiteButton
          :to="opnformConfig.links.self_hosting"
          target="_blank"
          :label="publicCopy('pillarDocker')"
          trailing-icon="i-heroicons-arrow-up-right"
        />
        <SiteButton
          to="#compare-editions"
          color="neutral"
          variant="outline"
          :label="publicCopy('pillarEditions')"
          trailing-icon="i-heroicons-arrow-down"
        />
      </template>
      <template #visual>
        <PillarDockerQuickStart />
      </template>
    </MarketingHero>

    <PillarComparisonTable
      id="compare-editions"
      :title="publicCopy('pillarEditionTitle')"
      :description="publicCopy('pillarEditionIntro')"
      :columns="selfHostedColumns"
      :rows="getEditionRows(publicCopy)"
      :sources="getDeploymentDocs(publicCopy)"
    >
      <template #before>
        <SiteFeatureList
          :features="includedInAllEditions"
          class="mb-5 rounded-2xl bg-blue-50/60 p-4 sm:mb-8 sm:grid sm:grid-cols-3 sm:gap-4 sm:space-y-0! sm:p-6"
        />
      </template>
    </PillarComparisonTable>

    <SiteSection
      id="editions"
      muted
      compact
      :description="publicCopy('pillarDeployIntro')"
    >
      <template #title>{{ publicCopy('selfHostOpnform') }}</template>
      <SelfHostedPlans compact />
    </SiteSection>

    <MarketingProductShowcase id="features" />
    <PillarHosting self-hosted />

    <FaqSection
      variant="split"
      eyebrow="FAQ"
      :title="publicCopy('selfHostingOpenSourceb1f54a')"
      :faqs="faqs"
      id-prefix="self-hosted-faq"
      @contact="openChat"
    />

    <MarketingCtaPanel
      :eyebrow="publicCopy('selfHosting')"
      :title="publicCopy('selfHostAndControlYourInfrastructure')"
      :description="publicCopy('pillarDeployIntro')"
    >
      <SiteButton
        inverse
        :to="opnformConfig.links.self_hosting"
        target="_blank"
        :label="publicCopy('pillarDocker')"
        trailing-icon="i-heroicons-arrow-up-right"
      />
      <SiteButton
        color="neutral"
        :to="publicPath({ name: 'self-hosted-form-builder-license' })"
        :label="publicCopy('buyLicense')"
        class="bg-blue-950 text-white hover:bg-blue-900"
      />
    </MarketingCtaPanel>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
import { getDeploymentDocs, getEditionRows, selfHostedColumns } from '~/data/marketing/self-hosted-editions'
import opnformConfig from '~/opnform.config.js'

definePageMeta({ layout: 'default' })
defineRouteRules({ swr: 3600 })

const { publicPath, publicCopy } = usePublicSite()
const { openChat } = useCrisp()
const title = publicCopy('pillarSelfTitle')
const description = publicCopy('pillarSelfIntro')
const includedInAllEditions = [
  publicCopy('unlimitedFormsSubmissions'),
  publicCopy('pillarCoreFeatures'),
  publicCopy('pillarStandardIntegrations'),
]
const faqs = [
  { question: publicCopy('pillarHostFreeQuestion'), answer: publicCopy('pillarHostFreeAnswer') },
  { question: publicCopy('licenseCommunityQuestion'), answer: publicCopy('licenseCommunityAnswer') },
  { question: publicCopy('pillarHostWhyQuestion'), answer: publicCopy('pillarSelfIntro') },
  { question: publicCopy('pillarOperateQuestion'), answer: publicCopy('pillarOperator') },
  { question: publicCopy('pillarOidcQuestion'), answer: publicCopy('pillarOidcAnswer') },
  { question: publicCopy('pillarComplianceQuestion'), answer: publicCopy('pillarComplianceAnswer') },
  { question: publicCopy('licenseInstanceQuestion'), answer: publicCopy('licenseInstanceAnswer') },
]

useFormBuilderSeo({ title, description, faqs })
</script>
