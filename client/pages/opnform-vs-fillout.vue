<template>
  <ComparisonPage
    competitor-name="Fillout"
    competitor-icon="opnform:fillout"
    hero-import-source="fillout"
    :hero-title="publicCopy('opnformTheOpenSourceFilloutAlternative')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFlexibleHosting') }}
      <br /><br />
      {{ publicCopy('comparisonFilloutOverview') }}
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
  title: publicCopy('opnformVsFillout'),
  description:
    publicCopy('aPowerfulFilloutAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlyResponses'),
    cells: [publicCopy('unlimitedSubmissionsPerMonth'), publicCopy('1000Month')],
  },
  {
    label: publicCopy('formsAllowed'),
    cells: [publicCopy('unlimitedForms'), publicCopy('unlimitedForms')],
  },
  {
    label: publicCopy('brandingRemoval'),
    cells: [publicCopy('pro'), publicCopy('filloutStarterOrHigher')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('multiPageForms99cc9d'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('pro')],
  },
  {
    label: publicCopy('apiAccess'),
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
    icon: "i-ph-infinity-bold",
    title: publicCopy('noMonthlySubmissionCaps'),
    description: publicCopy('freedomToScaleWithoutPaywalls'),
  },
  {
    icon: "i-heroicons-paint-brush",
    title: publicCopy('flexibleFormTypes'),
    description: publicCopy('leadCaptureRegistrationsApplicationsWorkflowsSurveys'),
  },
  {
    icon: "i-heroicons-command-line",
    title: publicCopy('advancedLogicBranching'),
    description: publicCopy('createDynamicIntelligentForms'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('openSourceSelfHosting'),
    description: publicCopy('fullControlOverDeploymentAndData'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFirstWorkflows'),
    description: publicCopy('apiWebhooksAndAutomationReady'),
  },
  {
    icon: "i-heroicons-user-group",
    title: publicCopy('brandingAndStylingControls'),
    description: publicCopy('removeBrandingOnProAndUseAdvanced'),
  },
]

const featureComparison = [
  {
    label: publicCopy('unlimitedResponses'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('logicJumpsBranching'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('fileUploads'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('calculations'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('customBranding'),
    cells: [publicCopy('pro'), publicCopy('paid')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('pro')],
  },
  {
    label: publicCopy('integrations'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('50Included')],
  },
  {
    label: publicCopy('analyticsDashboard'),
    cells: [publicCopy('pro'), publicCopy('summaryFreeAnalyticsPaid')],
  },
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHosting'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), "Y"],
  },
  {
    label: publicCopy('gdprCompliance'),
    cells: ["Y", "Y"],
  },
]

function getPrice(submissions) {
  if (submissions <= 1000) return 0
  if (submissions <= 2000) return 15
  if (submissions <= 5000) return 40
  return 100
}

</script>
