<template>
  <ComparisonPage
    competitor-name="Typeform"
    competitor-icon="opnform:typeform"
    hero-import-source="typeform"
    :hero-title="publicCopy('opnformThePowerfulTypeformAlternative')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparisonTypeformOverview') }}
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
  title: publicCopy('opnformVsTypeform'),
  description:
    publicCopy('aPowerfulTypeformAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlySubmissions'),
    cells: [publicCopy('unlimited'), publicCopy('10MonthCap')],
  },
  {
    label: publicCopy('formsAllowed'),
    cells: [publicCopy('unlimited'), publicCopy('unlimited')],
  },
  {
    label: publicCopy('questionsPerForm'),
    cells: [publicCopy('unlimited'), publicCopy('manyQuestionTypes')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('paidPlan')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('customBranding'),
    cells: [publicCopy('pro'), publicCopy('paidPlan')],
  },
  {
    label: publicCopy('customCssStyling'),
    cells: [publicCopy('business'), publicCopy('notSupported')],
  },
  {
    label: publicCopy('nativeIntegrations'),
    cells: [publicCopy('included'), publicCopy('someIntegrations')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('developerToolsIncluded')],
  },
  {
    label: publicCopy('webhooks'),
    cells: [publicCopy('included'), publicCopy('available')],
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
    description: publicCopy('noArtificialCapsLikeTypeformSFree'),
  },
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('selfHostingOpenSourceb1f54a'),
    description: publicCopy('fullControlOfDataAndDeployment'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyAutomation'),
    description: publicCopy('apiWebhooksAndIntegrationsReady'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsBranding'),
    description: publicCopy('brandingRemovalAndCustomDomainsAreAvailable'),
  },
  {
    icon: "i-heroicons-rectangle-stack",
    title: publicCopy('reusableBlocksAdvancedLogic'),
    description: publicCopy('buildComplexFlowsEasily'),
  },
  {
    icon: "i-heroicons-arrow-trending-up",
    title: publicCopy('betterPricingScalability'),
    description: publicCopy('noForcedUpgradesAsYouGrow'),
  },
]

const featureComparison = [
  {
    label: publicCopy('unlimitedResponsesGlobal'),
    cells: ["Y", publicCopy('restricted')],
  },
  {
    label: publicCopy('unlimitedForms'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), "N"],
  },
  {
    label: publicCopy('developerExtensibilityApiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('apisWebhooks')],
  },
  {
    label: publicCopy('nativeIntegrationsEcosystem'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('manyApps')],
  },
  {
    label: publicCopy('advancedLogicBranching'),
    cells: ["Y", publicCopy('included')],
  },
  {
    label: publicCopy('reusableFormBlocksModularUi'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('analyticsDashboard'),
    cells: [publicCopy('pro'), publicCopy('someReporting')],
  },
  {
    label: publicCopy('paymentsWorkflows'),
    cells: [publicCopy('integrations'), publicCopy('paidStripeOthers')],
  },
]

function getPrice(submissions) {
  if (submissions <= 10) return 0
  if (submissions <= 100) return 29
  if (submissions <= 1000) return 59
  if (submissions <= 10000) return 99
  return 199
}

</script>
