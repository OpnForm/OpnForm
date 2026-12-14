<template>
  <ComparisonPage
    competitor-name="JotForm"
    competitor-icon="opnform:jotform"
    :hero-title="publicCopy('opnformTheOpenSourceJotformAlternative')"
    competitor-plan-label="Starter"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparisonJotformOverview') }}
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
  title: publicCopy('opnformVsJotform'),
  description:
    publicCopy('aPowerfulJotformAlternativeWithUnlimitedResponses'),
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
    label: publicCopy('formViews'),
    cells: [publicCopy('unlimited'), publicCopy('limited10000Month')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), publicCopy('notListed')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('basic')],
  },
  {
    label: publicCopy('webhooks'),
    cells: [publicCopy('included'), publicCopy('available')],
  },
  {
    label: publicCopy('storageSpace'),
    cells: [publicCopy('dependsOnPlan'), publicCopy('limited')],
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
    description: publicCopy('noPerMonthCapsLikeJotformS'),
  },
  {
    icon: "i-heroicons-paint-brush",
    title: publicCopy('selfHostingOpenSource'),
    description: publicCopy('fullControlOfYourDeploymentAndData'),
  },
  {
    icon: "i-heroicons-command-line",
    title: publicCopy('noBrandingPaywalls'),
    description: publicCopy('unlimitedUsageOnFreeWithBrandingControls'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('developerWorkflows'),
    description: publicCopy('fullApiWebhookSupportForAutomation'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendly'),
    description: publicCopy('restApiWebhooksAndAutomationReady'),
  },
  {
    icon: "i-heroicons-user-group",
    title: publicCopy('scalesWithYou'),
    description: publicCopy('buildFormsWorkflowsAndAppsOnOne'),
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
    cells: ["Y", publicCopy('onlyWithPaidPlan')],
  },
  {
    label: publicCopy('advancedWorkflowUseCases'),
    cells: [publicCopy('leadFormsAppsWorkflows'), publicCopy('formCentric')],
  },
  {
    label: publicCopy('developerExtensibility'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('moderate')],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), publicCopy('paidEnterpriseOptions')],
  },
  {
    label: publicCopy('gdprCompliance'),
    cells: ["Y", "Y"],
  },
]

function getPrice(submissions) {
  if (submissions <= 100) return 0
  if (submissions <= 1000) return 39
  if (submissions <= 2500) return 49
  if (submissions <= 10000) return 129
  return 199
}

</script>
