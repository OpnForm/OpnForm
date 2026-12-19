<template>
  <div class="wrap-anywhere">
    <section class="relative">
      <div class="py-9 sm:py-28 px-4 sm:px-8 lg:px-12 relative z-2">
        <SiteHero>
          <template #eyebrow>
            <a
              href="#data-residency"
              class="inline-flex items-center gap-2 rounded-full border border-neutral-200 bg-white px-3 py-1.5 text-sm font-medium text-neutral-800 shadow-sm transition-colors hover:border-blue-300 hover:text-blue-700 max-[375px]:text-xs"
            >
              <img src="/img/pages/enterprise/eu.svg" width="21" height="14" alt="" class="rounded-xs" />
              {{ publicCopy('hostedInFrance') }}
              <Icon name="i-heroicons-arrow-down" class="size-4" aria-hidden="true" />
            </a>
          </template>
          <template #title>{{ publicCopy('secureFormsForTeamsThatNeedControl') }}</template>
          <template #description>{{ publicCopy('createFormsSurveysAndInternalWorkflowsWithout') }}</template>
          <template #actions>
            <SiteButton
              :to="opnformConfig.links.book_onboarding"
              target="_blank"
              :label="publicCopy('bookADemo')"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
            />
            <SiteButton
              :to="opnformConfig.links.self_hosting"
              target="_blank"
              :label="publicCopy('exploreSelfHosting')"
              variant="outline"
            />
          </template>
          <div class="mt-7 sm:mt-16">
            <div
              class="text-base leading-7 font-medium text-neutral-600"
            >
              {{ publicCopy('trustedByTeamsThatValueTransparencyFlexibility') }}
            </div>
            <SiteLogoStrip class="mt-5 sm:mt-6" />
          </div>
        </SiteHero>

        <div class="mx-auto mt-7 grid max-w-266 gap-4 sm:mt-16 sm:grid-cols-3 sm:gap-6">
          <SiteFeatureCard v-for="item in controlHighlights" :key="item.title" variant="raised" v-bind="item" />
        </div>
      </div>
      <div
        class="pointer-events-none w-full h-full bg-linear-to-b from-white from-35% via-blue-50 via-60% to-white to-85% absolute inset-0"
      ></div>
    </section>

    <section
      id="data-residency"
      class="scroll-mt-20 bg-white px-4 py-8 sm:py-12 sm:px-8 lg:px-12 sm:pb-24"
    >
      <div class="mx-auto max-w-266">
        <CloudDataResidency
          :title="publicCopy('franceDataResidency')"
          :description="publicCopy('enterpriseCloudLocation')"
        />

        <div class="mt-7 sm:mt-12 grid gap-4 sm:gap-6 md:grid-cols-3">
          <SiteFeatureCard v-for="item in securityFeatures" :key="item.title" v-bind="item" />
        </div>

        <div class="mt-7 sm:mt-16 flex justify-center">
          <SiteButton
            :to="opnformConfig.links.tech_docs"
            target="_blank"
            variant="outline"
            :label="publicCopy('learnAboutOpnformSecurity')"
            trailing-icon="i-heroicons-arrow-right-20-solid"
          />
        </div>
      </div>
    </section>

    <SiteSection :eyebrow="publicCopy('deploymentOptions')">
      <template #title>
        {{ publicCopy('chooseWhereYour') }}
        <br class="hidden sm:block" />
        {{ publicCopy('formDataLives') }}
      </template>

      <div class="grid gap-4 sm:gap-6 md:grid-cols-2">
        <SiteFeatureCard
          v-for="option in deploymentOptions"
          :key="option.title"
          :icon="option.icon"
          :title="option.title"
          :description="option.description"
        >
          <SiteFeatureList class="mt-6" :features="option.features" />
          <a v-if="option.selfHosted" href="#white-label" class="mt-4 inline-flex items-center gap-1 font-medium text-blue-700 hover:underline">
            {{ publicCopy('licenseBrandingDemo') }}
            <UIcon name="i-heroicons-arrow-down" class="size-4 shrink-0" />
          </a>
        </SiteFeatureCard>
      </div>
    </SiteSection>

    <WhiteLabelShowcase />

    <SiteSection
      :eyebrow="publicCopy('featuresForEnterpriseTeams')"
      :description="publicCopy('buildAutomateAndIntegrateSecureFormsAcross')"
    >
      <template #title>
        {{ publicCopy('formsBusinessTeamsCanUse') }}
        <br class="hidden sm:block" />
        {{ publicCopy('withControlsItCanTrust') }}
      </template>

      <div class="grid gap-4 sm:gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <SiteFeatureCard
          v-for="item in enterpriseFeatures"
          :key="item.title"
          v-bind="item"
        />
      </div>

      <div class="mt-7 sm:mt-16 flex justify-center">
        <SiteButton
          :to="publicPath({ name: 'index', hash: '#features' })"
          variant="outline"
          :label="publicCopy('exploreAllFeatures')"
          trailing-icon="i-heroicons-arrow-right-20-solid"
        />
      </div>
    </SiteSection>

    <SiteSection>
      <div
        class="grid grid-cols-1 lg:grid-cols-12 lg:gap-12 items-center gap-10"
      >
        <div class="lg:col-span-7">
          <SiteSectionTitle>
            {{ publicCopy('vipSupportAnd') }}
            <br />
            {{ publicCopy('accountManagement') }}
          </SiteSectionTitle>
          <p
            class="mt-4 text-base leading-7 font-normal text-neutral-600"
          >
            {{ publicCopy('getDirectAccessToDedicatedExpertsWho') }}
          </p>
        </div>
        <div class="grid gap-2 rounded-2xl bg-neutral-50 p-2 sm:mx-auto sm:flex sm:flex-col sm:items-start sm:gap-4 sm:rounded-3xl sm:border sm:border-neutral-200 sm:p-8 lg:col-span-5 lg:mx-0">
          <SiteFeaturePill v-for="badge in vipSupportBadges" :key="badge.label" v-bind="badge" />
        </div>
      </div>
    </SiteSection>

    <SiteIntegrations :title="publicCopy('worksWithYourStack')" />

    <SiteSection
      :eyebrow="publicCopy('whyEnterprise')"
      :description="publicCopy('keepTheBuilderSimpleForEveryTeam')"
    >
      <template #title>
        {{ publicCopy('controlWithoutSlowing') }}
        <br class="hidden sm:block" />
        {{ publicCopy('teamsDown') }}
      </template>

      <div class="grid gap-4 sm:gap-6 sm:grid-cols-2 lg:grid-cols-3">
        <SiteFeatureCard v-for="item in enterpriseProofBlocks" :key="item.title" v-bind="item" />
      </div>
    </SiteSection>

    <FaqSection
      :faqs="enterpriseFaqs"
      :title="publicCopy('enterpriseFaqTitle')"
      :description="publicCopy('clearAnswersForTeamsEvaluatingOpnformFor')"
      id-prefix="enterprise-faq-answer"
      @contact="openChat"
    />

    <section class="bg-white px-4 sm:px-8 lg:px-12 pb-9 sm:pb-28">
      <div
        class="mx-auto w-full max-w-336 rounded-3xl sm:rounded-4xl bg-neutral-950 shadow-2xl overflow-hidden py-8 sm:py-10 lg:py-14 px-5 sm:px-8 md:px-10 lg:px-14"
      >
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-center">
          <div class="lg:col-span-7">
            <div
              class="text-blue-400 text-base font-medium leading-7"
            >
              Enterprise
            </div>
            <SiteSectionTitle inverse class="mt-4">
              {{ publicCopy('bringSecureFormsToEveryTeam') }}
            </SiteSectionTitle>
            <p
              class="mt-4 max-w-2xl text-base sm:text-lg leading-7 font-normal text-neutral-400"
            >
              {{ publicCopy('talkWithUsAboutSsoDataResidency') }}
            </p>
          </div>

          <div class="lg:col-span-5">
            <SiteActions class="lg:justify-end">
              <SiteButton
                :to="opnformConfig.links.book_onboarding"
                target="_blank"
                :label="publicCopy('bookADemo')"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
              />
              <SiteButton
                :to="opnformConfig.links.self_hosting"
                target="_blank"
                :label="publicCopy('exploreSelfHosting')"
                variant="outline"
                color="neutral"
              />
            </SiteActions>

            <div
              class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm leading-5 font-medium text-neutral-300 lg:justify-end"
            >
              <span
                v-for="item in finalCtaProofs"
                :key="item"
                class="inline-flex items-center gap-2"
              >
                <UIcon
                  name="i-heroicons-check-20-solid"
                  class="h-5 w-5 text-emerald-400"
                />
                {{ item }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <OpenFormFooter :show-cta="false" />
  </div>
</template>

<script setup>
import CloudDataResidency from "~/components/pages/CloudDataResidency.vue"
import FaqSection from "~/components/pages/FaqSection.vue"
import opnformConfig from "~/opnform.config.js"

const { publicCopy, publicPath } = usePublicSite()
const { openChat } = useCrisp()

definePageMeta({
  layout: "default",
})

useOpnSeoMeta({
  title: publicCopy('secureFormBuilderForTeamsAndEnterprises'),
  description: publicCopy('buildSecureFormsSurveysAndWorkflowsWith'),
})

const controlHighlights = [
  {
    icon: "i-heroicons-lock-closed",
    color: "violet",
    title: publicCopy('accessControl'),
    description: publicCopy('manageSsoRolesPermissionsAndAuditVisibility'),
  },
  {
    icon: "i-heroicons-server-stack",
    color: "blue",
    title: publicCopy('dataOwnership'),
    description: publicCopy('chooseCloudHostingInFranceOrSelf'),
  },
  {
    icon: "i-heroicons-arrows-right-left",
    color: "emerald",
    title: publicCopy('teamWorkflows'),
    description: publicCopy('automateFormsSurveysApprovalsAndIntegrations'),
  },
]

const securityFeatures = [
  {
    icon: "i-heroicons-check-badge",
    title: publicCopy('granularAccessControl'),
    description:
      publicCopy('assignRolesAndPermissionsAcrossTeamsProjects'),
  },
  {
    icon: "i-heroicons-lock-closed",
    title: publicCopy('enterpriseSso'),
    description: publicCopy('upgradeEnterpriseSsoDetails'),
  },
  {
    icon: "i-heroicons-document-text",
    title: publicCopy('auditLogsSecuritySlas'),
    description: publicCopy('getVisibilityAndAccountabilityAtEveryStep'),
  },
]

const deploymentOptions = [
  {
    icon: "i-heroicons-cloud",
    title: "OpnForm Cloud",
    description: publicCopy('letOpnformHandleHostingUpdatesMonitoringAnd'),
    features: [publicCopy('hostedInFrance'), publicCopy('gdprFriendlyArchitecture'), publicCopy('liveChatSupport')],
  },
  {
    icon: "i-heroicons-server-stack",
    selfHosted: true,
    title: publicCopy('selfHostedOnPremise'),
    description:
      publicCopy('runOpnformOnYourOwnInfrastructureWhen'),
    features: [publicCopy('fullInfrastructureControl'), publicCopy('customBuilds'), publicCopy('selfHostingSupport')],
  },
]

const enterpriseFeatures = [
  {
    title: publicCopy('payments'),
    description:
      publicCopy('collectPaymentsSecurelyWithStripeOrPaypal'),
    image: { src: "/img/pages/enterprise/enterprise-1.png", width: 628, height: 344 },
  },
  {
    title: publicCopy('automations'),
    description:
      publicCopy('connectOpnformToYourExistingToolsSend'),
    image: { src: "/img/pages/enterprise/enterprise-2.png", width: 603, height: 274 },
  },
  {
    title: publicCopy('eSignatures'),
    description:
      publicCopy('captureLegallyBindingSignaturesDirectlyWithinYour'),
    image: { src: "/img/pages/enterprise/enterprise-3.png", width: 984, height: 564 },
  },
  {
    title: publicCopy('collaboration'),
    description:
      publicCopy('inviteYourEntireTeamManagePermissionsAnd'),
    image: { src: "/img/pages/enterprise/enterprise-4.png", width: 628, height: 336 },
  },
  {
    title: publicCopy('customBrandingThemes'),
    description: publicCopy('fullyWhiteLabelYourFormsToMatch'),
    image: { src: "/img/pages/enterprise/enterprise-5.png", width: 500, height: 292 },
  },
  {
    title: publicCopy('flexibleDeployment'),
    description:
      publicCopy('useOpnformCloudForSimplicityOrSelf'),
    image: { src: "/img/pages/enterprise/enterprise-6.png", width: 797, height: 406 },
  },
]

const vipSupportBadges = [
  {
    icon: "i-heroicons-lock-closed",
    label: publicCopy('migrationAssistance'),
    color: "violet",
  },
  {
    icon: "i-heroicons-wrench-screwdriver",
    label: publicCopy('selfHostingTechnicalSupport'),
    color: "orange",
  },
  {
    icon: "i-heroicons-user-circle",
    label: publicCopy('dedicatedCustomerSuccessManager'),
    color: "blue",
  },
]

const enterpriseProofBlocks = [
  {
    icon: "i-heroicons-arrows-pointing-out",
    title: publicCopy('noResponseCaps'),
    description:
      publicCopy('collectUnlimitedSubmissionsWithoutTurningEverySuccessful'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('openSourceAndAuditable'),
    description:
      publicCopy('reviewTheProductInspectTheCodeAnd'),
  },
  {
    icon: "i-heroicons-lock-closed",
    title: publicCopy('ssoAndPermissions'),
    description:
      publicCopy('useEnterpriseIdentityControlsAndWorkspaceRoles'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('ownYourDataPath'),
    description:
      publicCopy('chooseManagedCloudHostingInFranceOr'),
  },
  {
    icon: "i-heroicons-paint-brush",
    title: publicCopy('brandControl'),
    description:
      publicCopy('useCustomDomainsBrandingRemovalWhiteLabeling'),
  },
  {
    icon: "i-heroicons-user-circle",
    title: publicCopy('migrationSupport'),
    description:
      publicCopy('getHelpWithDeploymentMigrationAndSelf'),
  },
]

const enterpriseFaqs = [
  {
    question: publicCopy('canOpnformBeSelfHosted'),
    answer:
      publicCopy('yesOpnformCanBeDeployedOnYour'),
  },
  {
    question: publicCopy('doesOpnformSupportSso'),
    answer:
      publicCopy('yesOpnformSupportsSsoOptionsSuchAs'),
  },
  {
    question: publicCopy('whereIsFormDataHosted'),
    answer:
      publicCopy('hostedOpnformDataIsStoredInFrance'),
  },
  {
    question: publicCopy('canTeamsManageRolesAndPermissions'),
    answer:
      publicCopy('yesEnterpriseIsDesignedForMultiUser'),
  },
  {
    question: publicCopy('whatSupportIsIncludedWithEnterprise'),
    answer:
      publicCopy('enterpriseIncludesPrioritySupportForRolloutMigration'),
  },
]

const enterpriseFaqSchema = {
  "@context": "https://schema.org",
  "@type": "FAQPage",
  mainEntity: enterpriseFaqs.map((faq) => ({
    "@type": "Question",
    name: faq.question,
    acceptedAnswer: {
      "@type": "Answer",
      text: faq.answer,
    },
  })),
}

useHead({
  script: [
    {
      key: "enterprise-faq-schema",
      type: "application/ld+json",
      textContent: JSON.stringify(enterpriseFaqSchema),
    },
  ],
})

const finalCtaProofs = [publicCopy('ssoSaml'), publicCopy('hostedInFrance'), publicCopy('selfHostingSupport')]
</script>
