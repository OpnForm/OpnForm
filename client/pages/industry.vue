<template>
  <div class="wrap-anywhere">
    <section class="bg-white relative">
      <div class="px-4 sm:px-8 lg:px-12 py-9 sm:py-28 relative z-2">
        <div class="max-w-266 mx-auto">
          <SiteHero>
            <template #eyebrow>
              <span class="text-sm font-medium text-blue-700">{{ publicCopy('495TrustedBy10000') }}</span>
            </template>
            <template #title>
              {{ publicCopy('transformFinancial') }}
              {{ publicCopy('operationsWithPowerful') }}
              {{ publicCopy('andSecureForms') }}
            </template>
            <template #description>{{ publicCopy('streamlineClientOnboardingComplianceChecksAndData') }}</template>
          </SiteHero>

          <div class="mt-7 sm:mt-16 relative">
            <h2
              class="text-center text-xl leading-7 font-semibold text-neutral-950"
            >
              {{ publicCopy('keyFeaturesForFinancialInstitutions') }}
            </h2>
            <div
              class="mt-4 grid gap-2 sm:mt-6 sm:flex sm:flex-wrap sm:justify-center sm:gap-4"
            >
              <SiteFeaturePill
                v-for="feature in keyFeatures"
                :key="feature.label"
                v-bind="feature"
              />
            </div>
          </div>
        </div>
      </div>
      <div
        class="pointer-events-none w-full h-full bg-linear-to-b from-white from-55% via-blue-50 via-75% to-white to-95% absolute inset-0"
      ></div>
    </section>

    <SiteSection :description="publicCopy('chooseHowAndWhereYouHostYour307fb5')">
      <template #title>
        {{ publicCopy('howFinancialTeams') }}
        <br class="hidden sm:block" />
        {{ publicCopy('useOpnform') }}
      </template>

      <div class="grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        <SiteFeatureCard v-for="useCase in financialUseCases" :key="useCase.title" v-bind="useCase" />
      </div>
    </SiteSection>

    <section id="data-residency" class="scroll-mt-20 bg-white px-4 py-8 sm:px-8 sm:py-12 lg:px-12">
      <CloudDataResidency
        class="mx-auto max-w-266"
        :title="publicCopy('industryHostingTitle')"
        :description="publicCopy('industryHostingDescription')"
      />
    </section>

    <SiteSection>
      <TemplatesSlider />
    </SiteSection>

    <SiteIntegrations :title="publicCopy('connectOpnformWithTheToolsYourTeam')" />

    <SiteSection>
      <template #title>
        {{ publicCopy('howOpnformImproves') }}
        <br class="hidden sm:block" />
        {{ publicCopy('financialProcesses') }}
      </template>
      <template #description>
        {{ publicCopy('chooseHowAndWhereYouHostYoure5a90b') }}
        <br class="hidden sm:block" />
        {{ publicCopy('gradeSecurity') }}
      </template>

      <div class="grid gap-4 sm:gap-6 md:grid-cols-2">
        <SiteFeatureCard v-for="item in financialImprovements" :key="item.title" v-bind="item" />
      </div>
    </SiteSection>

    <OpenFormFooter />
  </div>
</template>

<script setup>
import CloudDataResidency from "~/components/pages/CloudDataResidency.vue"
import TemplatesSlider from "~/components/pages/welcome/TemplatesSlider.vue"

const { publicCopy } = usePublicSite()

definePageMeta({
  layout: "default",
})

useOpnSeoMeta({
  title: publicCopy('industry'),
  description:
    publicCopy('transformFinancialOperationsWithPowerfulAndSecure'),
})

const financialUseCases = [
  {
    title: publicCopy('clientOnboarding'),
    description:
      publicCopy('createDigitalIntakeFormsToCollectKyc'),
    icon: "i-heroicons-identification",
  },
  {
    title: publicCopy('complianceAndAuditRequests'),
    description:
      publicCopy('buildInternalFormsToTrackApprovalsRisk'),
    icon: "i-heroicons-clipboard-document-check",
  },
  {
    title: publicCopy('loanApplications'),
    description:
      publicCopy('gatherBorrowerInformationAndDocumentationWithoutManual'),
    icon: "i-heroicons-banknotes",
  },
  {
    title: publicCopy('expenseAndReimbursementSubmissions'),
    description:
      publicCopy('simplifyFinancialWorkflowsWithAutomatedRoutingAnd'),
    icon: "i-heroicons-receipt-refund",
  },
  {
    title: publicCopy('customerFeedbackSurveys'),
    description:
      publicCopy('collectNpsSatisfactionOrPostServiceInsights'),
    icon: "i-heroicons-chat-bubble-left-right",
  },
]

const financialImprovements = [
  {
    title: publicCopy('reducesOperationalOverhead'),
    description:
      publicCopy('replaceManualPaperworkAndEmailChainsWith'),
    icon: "i-heroicons-document-duplicate",
  },
  {
    title: publicCopy('ensuresCompliance'),
    description:
      publicCopy('keepSensitiveDataWithinYourControlSelf'),
    icon: "i-heroicons-shield-check",
  },
  {
    title: publicCopy('acceleratesTurnaroundTimes'),
    description:
      publicCopy('automateApprovalsAndInstantlyRouteFormSubmissions'),
    icon: "i-heroicons-bolt",
  },
  {
    title: publicCopy('improvesDataAccuracy'),
    description:
      publicCopy('validateInputsStandardizeFormatsAndIntegrateDirectly'),
    icon: "i-heroicons-check-badge",
  },
  {
    title: publicCopy('enhancesClientExperience'),
    description:
      publicCopy('provideAProfessionalBrandedExperienceThatBuilds'),
    icon: "i-heroicons-sparkles",
  },
]

const keyFeatures = [
  {
    label: publicCopy('advancedPermissionsAndAccessRules'),
    icon: "i-heroicons-check-badge",
    color: "blue",
  },
  {
    label: publicCopy('customFormLogicAndConditionalWorkflows'),
    icon: "i-heroicons-arrows-right-left",
    color: "red",
  },
  {
    label: publicCopy('encryptedDataStorageAndSslByDefault'),
    icon: "i-heroicons-lock-closed",
    color: "pink",
  },
  {
    label: publicCopy('auditTrailsAndSubmissionTracking'),
    icon: "i-heroicons-clipboard-document-check",
    color: "violet",
  },
  {
    label: publicCopy('apiWebhookIntegrationsForAutomation'),
    icon: "i-heroicons-command-line",
    color: "sky",
  },
  {
    label: publicCopy('customBrandingAndWhiteLabeling'),
    icon: "i-heroicons-swatch",
    color: "orange",
  },
  {
    label: publicCopy('optionToSelfHostForFullData'),
    icon: "i-heroicons-server-stack",
    color: "fuchsia",
  },
]
</script>
