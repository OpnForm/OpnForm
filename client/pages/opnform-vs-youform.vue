<template>
  <ComparisonPage
    competitor-name="Youform"
    competitor-icon="opnform:youform"
    :hero-title="publicCopy('opnformTheOpenSourceYouformAlternative')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFlexibleHosting') }}
      <br /><br />
      {{ publicCopy('comparisonYouformOverview') }}
    </template>
  </ComparisonPage>
</template>

<script setup>
import ComparisonPage from "~/components/pages/comparisons/ComparisonPage.vue"

const { publicCopy } = usePublicSite()

definePageMeta({
  layout: "default",
})

useOpnSeoMeta({
  title: publicCopy('opnformVsYouform'),
  description:
    publicCopy('aPowerfulYouformAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlySubmissions'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('formsAllowed'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('questionsPerForm'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('includedUpTo10mb')],
  },
  {
    label: publicCopy('customBranding'),
    cells: [publicCopy('pro'), "Pro"],
  },
  {
    label: publicCopy('customCssStyling'),
    cells: [publicCopy('business'), publicCopy('paid')],
  },
  {
    label: publicCopy('nativeIntegrations'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('notListed')],
  },
  {
    label: publicCopy('webhooks'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "N"],
  },
]

const switchReasons = [
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('selfHostingOption'),
    description: publicCopy('fullControlOfYourDataAndDeployment8e4c66'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('openSourceCodebase'),
    description: publicCopy('auditExtendAndAdaptThePlatform'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsAvailable'),
    description: publicCopy('useCustomDomainsOnPaidPlans'),
  },
  {
    icon: "i-heroicons-rectangle-stack",
    title: publicCopy('advancedWorkflowsAndLogic'),
    description: publicCopy('buildComplexFlowsEasily'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyAutomation'),
    description: publicCopy('apiWebhooksAndExtensibility'),
  },
  {
    icon: "i-heroicons-puzzle-piece",
    title: publicCopy('richIntegrationsEcosystem'),
    description: publicCopy('connectToToolsYouAlreadyUse'),
  },
]

const featureComparison = [
  {
    label: publicCopy('unlimitedUsageFormsResponses'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), "Pro"],
  },
  {
    label: publicCopy('openSourcePlatform'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('developerExtensibilityApiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('webhooksApiNotListed')],
  },
  {
    label: publicCopy('nativeIntegrationEcosystem'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('selectedIntegrations')],
  },
  {
    label: publicCopy('advancedLogicBranching'),
    cells: ["Y", publicCopy('moderate')],
  },
  {
    label: publicCopy('advancedAnalyticsDashboard019cbe'),
    cells: [publicCopy('pro'), publicCopy('basic')],
  },
  {
    label: publicCopy('reusableFormComponents'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('gdprComplianceControls'),
    cells: ["Y", "Y"],
  },
]

</script>
