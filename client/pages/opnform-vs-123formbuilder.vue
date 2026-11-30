<template>
  <ComparisonPage
    competitor-name="123FormBuilder"
    competitor-icon="opnform:123formbuilder"
    :hero-title="publicCopy('opnformTheOpenSource123formbuilderAlternative')"
    competitor-plan-label="Basic"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparison123formbuilderOverview') }}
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
  title: publicCopy('opnformVs123formbuilder'),
  description:
    publicCopy('aPowerful123formbuilderAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlySubmissions'),
    cells: [publicCopy('unlimitedSubmissions079c80'), publicCopy('limited100Month')],
  },
  {
    label: publicCopy('formsAllowed'),
    cells: [publicCopy('unlimitedForms'), publicCopy('limited5Forms')],
  },
  {
    label: publicCopy('fieldsPerForm'),
    cells: [publicCopy('unlimited'), publicCopy('limited10Fields')],
  },
  {
    label: publicCopy('multiPageForms99cc9d'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('paidPlan')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('included')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('100CallsDay')],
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
    icon: "i-ph-infinity-bold",
    title: publicCopy('unlimitedResponsesForms'),
    description: publicCopy('noSubmissionOrFormCountCaps'),
  },
  {
    icon: "i-heroicons-paint-brush",
    title: publicCopy('selfHostingOpenSource'),
    description: publicCopy('fullControlOfDeploymentAndData'),
  },
  {
    icon: "i-heroicons-command-line",
    title: publicCopy('developerFriendlyWorkflows'),
    description: publicCopy('apiWebhooksAndAutomationSupport'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('customDomainsBranding'),
    description: publicCopy('useCustomDomainsAndBrandingControlsOn'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('richIntegrations'),
    description: publicCopy('hundredsOfIntegrationsForModernWorkflows'),
  },
  {
    icon: "i-heroicons-user-group",
    title: publicCopy('extensibility'),
    description: publicCopy('buildComplexExperiencesAndEmbedAnywhere'),
  },
]

const featureComparison = [
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOptionee564f'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('unlimitedResponses'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), publicCopy('paidOnly')],
  },
  {
    label: publicCopy('advancedLogicBranching'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('calculations'),
    cells: ["Y", publicCopy('paid')],
  },
  {
    label: publicCopy('customBranding'),
    cells: [publicCopy('pro'), publicCopy('paid')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('available')],
  },
  {
    label: publicCopy('integrations'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('limited')],
  },
  {
    label: publicCopy('analyticsDashboard'),
    cells: [publicCopy('pro'), publicCopy('1ReportOnFree')],
  },    
  {
    label: publicCopy('gdprCompliance'),
    cells: ["Y", "Y"],
  },
]

function getPrice(submissions) {
  if (submissions <= 100) return 0
  if (submissions <= 5000) return 18.5
  if (submissions <= 20000) return 24.5
  if (submissions <= 100000) return 49.5
  return 25.5
}

</script>
