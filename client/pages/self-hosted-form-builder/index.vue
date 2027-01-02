<template>
  <main class="min-w-0 flex-1 bg-white text-slate-900 wrap-anywhere">
    <MarketingHero
      wide
      :eyebrow="publicCopy('pillarSelfTitle')"
      :title="publicCopy('pillarSelfHeading')"
      :accent="publicCopy('pillarSelfAccent')"
      :description="publicCopy('pillarSelfSummary')"
    >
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

    <div class="mx-auto w-[90%] max-w-[1092px]">
      <PillarHosting self-hosted />
      <PillarComparisonTable
        id="compare-editions"
        :eyebrow="publicCopy('pillarEditionLabel')"
        :title="publicCopy('pillarEditionTitle')"
        :description="publicCopy('pillarEditionIntro')"
        :columns="selfHostedColumns"
        :rows="getEditionRows(publicCopy)"
        :sources="getDeploymentDocs(publicCopy)"
      >
        <template #before>
          <SiteFeatureList
            :features="includedInAllEditions"
            class="mt-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:space-y-0!"
          />
        </template>
      </PillarComparisonTable>

      <section id="editions" class="scroll-mt-20 border-t border-slate-200 py-10 sm:py-16 lg:py-[76px]">
        <p class="mb-3 font-medium text-blue-600">{{ publicCopy('selfHostOpnform') }}</p>
        <SiteSectionTitle compact>{{ publicCopy('pillarChooseEdition') }}</SiteSectionTitle>
        <p class="mt-3 max-w-2xl leading-relaxed text-pretty text-slate-600">{{ publicCopy('pillarDeployIntro') }}</p>
        <SelfHostedPlans />
      </section>

      <MarketingProductShowcase id="features" />
    </div>

    <FaqSection
      variant="split"
      :eyebrow="publicCopy('frequentlyAskedQuestions')"
      :title="publicCopy('selfHostingOpenSourceb1f54a')"
      :faqs="faqs"
      :default-open-index="-1"
      id-prefix="self-hosted-faq"
      @contact="openChat"
    />

    <MarketingCtaPanel
      soft
      :eyebrow="publicCopy('pillarSelfTitle')"
      :title="publicCopy('pillarDeployTitle')"
      :description="publicCopy('pillarDeployPrompt')"
    >
      <SiteButton
        :to="opnformConfig.links.self_hosting"
        target="_blank"
        :label="publicCopy('pillarDocker')"
        trailing-icon="i-heroicons-arrow-up-right"
      />
      <SiteButton
        color="neutral"
        variant="outline"
        :to="publicPath({ name: 'self-hosted-form-builder-license' })"
        :label="publicCopy('buyLicense')"
        trailing-icon="i-heroicons-arrow-right"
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
