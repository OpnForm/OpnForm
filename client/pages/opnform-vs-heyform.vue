<template>
  <ComparisonPage
    competitor-name="HeyForm"
    competitor-icon="opnform:heyform"
    :hero-title="publicCopy('opnformTheOpenSourceHeyformAlternative')"
    competitor-plan-label="Basic"
    :plan-comparison-title="publicCopy('compareHeyformTitle')"
    :plan-comparison-subtitle="publicCopy('compareHeyformSubtitle')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparisonHeyformOverview') }}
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
  title: publicCopy('opnformVsHeyform'),
  description:
    publicCopy('aPowerfulHeyformAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('unlimitedSubmissions079c80'),
    cells: [publicCopy('unlimited'), publicCopy('5kMonthOnBasic')],
  },
  {
    label: publicCopy('unlimitedForms'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('unlimitedFieldsQuestions'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('multiPageConversationalForms'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('dragAndDropBuilder'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('embeddedForms'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('noCodeRequired'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('premium')],
  },
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "Y"],
  },
]

const switchReasons = [
  {
    icon: "i-ph-infinity-bold",
    title: publicCopy('unlimitedSubmissions079c80'),
    description: publicCopy('noMonthlyCaps'),
  },
  {
    icon: "i-heroicons-sparkles",
    title: publicCopy('aiPoweredFormCreation'),
    description: publicCopy('generateFormsFasterOnPaidPlans'),
  },
  {
    icon: "i-heroicons-adjustments-horizontal",
    title: publicCopy('advancedCustomizationControls'),
    description: publicCopy('deepControlOverLogicAndExports'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyIntegrations'),
    description: publicCopy('apiWebhooksAutomationReady'),
  },
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('flexibleHostingOptions'),
    description: publicCopy('selfHostOrCloudFullDataOwnership'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsBranding'),
    description: publicCopy('manageFormIdentityEasily'),
  },
]

const featureComparison = [
  {
    label: publicCopy('trueUnlimitedResponses'),
    cells: ["Y", publicCopy('businessCapEnterpriseCustom')],
  },
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('selfHostingAvailable'),
    cells: ["Y", publicCopy('yesComplex')],
  },
  {
    label: publicCopy('developerWorkflowsApiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('integrationsListed')],
  },
  {
    label: publicCopy('aiPoweredFormGeneration'),
    cells: [publicCopy('pro'), "N"],
  },
  {
    label: publicCopy('uniqueSubmissionIdentifiers'),
    cells: [publicCopy('pro'), "N"],
  },
  {
    label: publicCopy('hiddenFieldsAdvancedLogic'),
    cells: [publicCopy('logicFreeSecretFieldsPro'), "Y"],
  },
]

function getPrice(submissions) {
  if (submissions <= 5000) return 15
  if (submissions <= 20000) return 24
  if (submissions <= 150000) return 40
  return 40
}

</script>
