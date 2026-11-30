<template>
  <ComparisonPage
    competitor-name="Formbricks"
    competitor-icon="i-simple-icons-formbricks"
    competitor-icon-class="text-[#00CABA]"
    :hero-title="publicCopy('opnformTheOpenSourceFormbricksAlternative')"
    competitor-plan-label="Hobby"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
    :get-competitor-price="getPrice"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparisonFormbricksOverview') }}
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
  title: publicCopy('opnformVsFormbricks'),
  description:
    publicCopy('aPowerfulFormbricksAlternativeWithUnlimitedResponses'),
})

const freePlanComparison = [
  {
    label: publicCopy('monthlyResponses'),
    cells: [publicCopy('unlimited'), publicCopy('250MonthOnCloudHobby')],
  },
  {
    label: publicCopy('unlimitedFormsSurveys'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('customCssStyling'),
    cells: [publicCopy('business'), publicCopy('includedSelfHost')],
  },
  {
    label: publicCopy('nativeIntegrations'),
    cells: [publicCopy('included'), publicCopy('proCloudSelfHost')],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('selfHostPaidCloud')],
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
    icon: "i-heroicons-rectangle-stack",
    title: publicCopy('flexibleFormCapabilities'),
    description: publicCopy('buildBeyondSurveysLeadCaptureSignupFlows'),
  },
  {
    icon: "i-ph-infinity-bold",
    title: publicCopy('unlimitedResponsesAndForms'),
    description: publicCopy('noUsageCeilings'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyWorkflowsf35b4a'),
    description: publicCopy('apiWebhookSupportAndAutomationIntegration'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsEmbeds'),
    description: publicCopy('useCustomDomainsAndBrandingControlsOnff8980'),
  },
  {
    icon: "i-heroicons-puzzle-piece",
    title: publicCopy('richIntegrationEcosystem'),
    description: publicCopy('connectToModernWorkflowsWithEase'),
  },
  {
    icon: "i-heroicons-arrow-trending-up",
    title: publicCopy('scalesWithYourBusiness'),
    description: publicCopy('fromSoloCreatorToEnterpriseTeams'),
  },
]

const featureComparison = [
  {
    label: publicCopy('openSourcePlatform'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('selfHostingWithCloudOption'),
    cells: ["Y", "Y"],
  },
  {
    label: publicCopy('developerExtensibilityApiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), publicCopy('cloudTiersSelfHost')],
  },
  {
    label: publicCopy('customDomainsForForms'),
    cells: [publicCopy('pro'), publicCopy('customUrlSelfHost')],
  },
  {
    label: publicCopy('flexibleFormUsesLeadCaptureWorkflowsApps'),
    cells: ["Y", publicCopy('surveyOriented')],
  },
  {
    label: publicCopy('nativeEcosystemIntegrations'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('proCloudSelfHost')],
  },
  {
    label: publicCopy('advancedAnalyticsDashboards'),
    cells: [publicCopy('pro'), publicCopy('surveyMetricsOnly')],
  },
  {
    label: publicCopy('brandingRemovalCustomization'),
    cells: [publicCopy('brandingProCssBusiness'), publicCopy('proCloudEnterpriseSelfHost')],
  },
]

function getPrice(submissions) {
  if (submissions <= 250) return 0
  if (submissions <= 2000) return 89
  if (submissions <= 5000) return 390
  return 390
}

</script>
