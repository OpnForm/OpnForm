<template>
  <ComparisonPage
    competitor-name="Google Forms"
    competitor-icon="i-simple-icons-googleforms"
    competitor-icon-class="text-[#7248B9]"
    hero-import-source="google_forms"
    :hero-secondary-cta-label="publicCopy('importGoogleForm')"
    :hero-title="publicCopy('opnformTheOpenSourceGoogleFormsAlternative')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFlexibleHosting') }}
      <br /><br />
      {{ publicCopy('comparisonGoogleFormsOverview') }}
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
  title: publicCopy('opnformVsGoogleForms'),
  description:
    publicCopy('aPowerfulGoogleFormsAlternativeWithUnlimited'),
})

const freePlanComparison = [
  {
    label: publicCopy('unlimitedSubmissions079c80'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('unlimitedForms'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('basicLogicJumps')],
  },
  {
    label: publicCopy('multiPageForms'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('requiresGoogleAccount')],
  },
  {
    label: publicCopy('customBranding'),
    cells: [publicCopy('pro'), publicCopy('limitedThemes')],
  },
  {
    label: publicCopy('customCss'),
    cells: [publicCopy('business'), "N"],
  },
  {
    label: publicCopy('analyticsDashboard'),
    cells: [publicCopy('pro'), publicCopy('basicSummaries')],
  },
  {
    label: publicCopy('integrations'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('googleEcosystemAppsScript')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('formsApi')],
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
    icon: "i-heroicons-rectangle-stack",
    title: publicCopy('moreAdvancedWorkflows'),
    description: publicCopy('goBeyondSimpleSurveysWithLogicDriven'),
  },
  {
    icon: "i-heroicons-adjustments-horizontal",
    title: publicCopy('greaterCustomization'),
    description: publicCopy('controlFormDesignAndUserExperience'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendly'),
    description: publicCopy('apiWebhooksAndAutomationSupport965054'),
  },
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('openSourceOption'),
    description: publicCopy('selfHostAndControlYourInfrastructure'),
  },
  {
    icon: "i-heroicons-puzzle-piece",
    title: publicCopy('flexibleIntegrations'),
    description: publicCopy('connectBeyondASingleEcosystem'),
  },
  {
    icon: "i-heroicons-arrow-trending-up",
    title: publicCopy('scalesWithYourBusiness'),
    description: publicCopy('fromSoloCreatorToEnterpriseTeams'),
  },
]

const featureComparison = [
  {
    label: publicCopy('openSource6cc336'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('selfHostingOption'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('apiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('apiAppsScript')],
  },
  {
    label: publicCopy('customDomains'),
    cells: [publicCopy('pro'), "N"],
  },
  {
    label: publicCopy('advancedLogicWorkflows'),
    cells: ["Y", publicCopy('basicLogicOnly')],
  },
  {
    label: publicCopy('fullDesignCustomization'),
    cells: [publicCopy('business'), "N"],
  },
  {
    label: publicCopy('dataOwnershipSelfHostingControl'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('ecosystemIntegrations'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('googleEcosystem')],
  },
]
</script>
