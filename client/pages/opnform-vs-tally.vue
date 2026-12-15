<template>
  <ComparisonPage
    competitor-name="Tally"
    competitor-icon="opnform:tally"
    hero-import-source="tally"
    :hero-title="publicCopy('opnformTheOpenSourceTallyAlternative')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFlexibleHosting') }}
      <br /><br />
      {{ publicCopy('comparisonTallyOverview') }}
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
  title: publicCopy('opnformVsTally'),
  description:
    publicCopy('aPowerfulTallyAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlyResponses'),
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
    label: publicCopy('brandingRemoval'),
    cells: [publicCopy('pro'), "Pro"],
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
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), "Pro"],
  },
  {
    label: publicCopy('nativeIntegrations'),
    cells: [publicCopy('included'), publicCopy('included')],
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
    icon: "i-heroicons-circle-stack",
    title: publicCopy('openSourcePlatform'),
    description: publicCopy('extendAndAdaptOpnformSCodebase'),
  },
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('selfHostingOption'),
    description: publicCopy('fullControlOfYourDataAndDeployment'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyWorkflowsf35b4a'),
    description: publicCopy('fullApiWebhooksAndAutomationSupport'),
  },
  {
    icon: "i-heroicons-puzzle-piece",
    title: publicCopy('advancedCustomization'),
    description: publicCopy('deepIntegrationsAndExtensibleCapabilities'),
  },
  {
    icon: "i-heroicons-rectangle-stack",
    title: publicCopy('flexibleFormInfrastructure'),
    description: publicCopy('builtForMoreThanBasicForms'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsBranding'),
    description: publicCopy('manageFormIdentityEasily'),
  },
]

const featureComparison = [
  {
    label: publicCopy('openSourceAndCommunityExtensibility'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('fullApiAccess'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('available')],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), "N"],
  },
  {
    label: publicCopy('advancedAnalyticsDashboard'),
    cells: [publicCopy('pro'), publicCopy('basic')],
  },
  {
    label: publicCopy('nativeIntegrationsEcosystem'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('zapierMakeWebhooks')],
  },
  {
    label: publicCopy('developerFirstWorkflows'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('apiWebhooks')],
  },
  {
    label: publicCopy('flexibleFormUseCases'),
    cells: [publicCopy('leadAppsWorkflows'), publicCopy('formsAndSurveys')],
  },
  {
    label: publicCopy('universalEmbeddingSitesApps'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('gdprCompliance'),
    cells: ["Y", "Y"],
  },
]

</script>
