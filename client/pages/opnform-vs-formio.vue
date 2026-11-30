<template>
  <ComparisonPage
    competitor-name="Form.io"
    competitor-icon="opnform:formio"
    :hero-title="publicCopy('opnformTheOpenSourceFormIoAlternative')"
    competitor-plan-label="Self-hosted"
    :plan-comparison-title="publicCopy('compareFormioTitle')"
    :plan-comparison-subtitle="publicCopy('compareFormioSubtitle')"
    :free-plan-comparison="freePlanComparison"
    :switch-reasons="switchReasons"
    :feature-comparison="featureComparison"
  >
    <template #hero-subtitle>
      {{ publicCopy('comparisonHeroFreeForms') }}
      <br /><br />
      {{ publicCopy('comparisonFormioOverview') }}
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
  title: publicCopy('opnformVsFormIo'),
  description:
    publicCopy('aPowerfulFormIoAlternativeWithUnlimited'),
})

const freePlanComparison = [
  {
    label: publicCopy('unlimitedSubmissions079c80'),
    cells: [publicCopy('unlimited'), publicCopy('yesRequiresSelfHostDeployment')],
  },
  {
    label: publicCopy('unlimitedForms'),
    cells: [publicCopy('unlimited'), publicCopy('yesSelfHost')],
  },
  {
    label: publicCopy('unlimitedUsersSeats'),
    cells: [publicCopy('unlimited'), publicCopy('dependsOnDeployment')],
  },
  {
    label: publicCopy('conditionalLogic'),
    cells: [publicCopy('included'), publicCopy('includedInBuilder')],
  },
  {
    label: publicCopy('multiPageForms'),
    cells: [publicCopy('included'), publicCopy('included')],
  },
  {
    label: publicCopy('fileUploads'),
    cells: [publicCopy('included'), publicCopy('requiresFileStorageSetup')],
  },
  {
    label: publicCopy('dragAndDropBuilder'),
    cells: [publicCopy('included'), publicCopy('developerOriented')],
  },
  {
    label: publicCopy('noCodeRequired'),
    cells: ["Y", publicCopy('lowCodeDeveloperOriented')],
  },
  {
    label: publicCopy('hostedExperienceWithoutInfra'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('apiAccess'),
    cells: [publicCopy('included'), publicCopy('included')],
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
    icon: "i-heroicons-cloud-arrow-up",
    title: publicCopy('hostedFormsWithNoBackendRequired'),
    description: publicCopy('startCollectingDataInstantly'),
  },
  {
    icon: "i-ph-infinity-bold",
    title: publicCopy('unlimitedResponsesAndFormsOutOfThe'),
    description: publicCopy('noUsageCapsOnSubmissionsOrForms'),
  },
  {
    icon: "i-heroicons-computer-desktop",
    title: publicCopy('nonTechnicalUi'),
    description: publicCopy('easyForMarketersCreatorsAndTeams'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('developerFriendlyWhenNeeded'),
    description: publicCopy('apiWebhooksAndAutomationSupport965054'),
  },
  {
    icon: "i-heroicons-puzzle-piece",
    title: publicCopy('richIntegrationsWithoutCustomCode'),
    description: publicCopy('zapierMakeSheetsSlackAndMore'),
  },
  {
    icon: "i-heroicons-globe-alt",
    title: publicCopy('customDomainsBranding'),
    description: publicCopy('manageFormIdentityOnPaidPlans'),
  },
]

const featureComparison = [
  {
    label: publicCopy('trueUnlimitedResponsesNoCeilings'),
    cells: ["Y", publicCopy('onlyViaCustomDeployment')],
  },
  {
    label: publicCopy('turnkeyHostedFormBuilder'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('easySetupForNonDevs'),
    cells: ["Y", "N"],
  },
  {
    label: publicCopy('developerWorkflowsApiWebhooks'),
    cells: [publicCopy('includedApiWebhooks'), "Y"],
  },
  {
    label: publicCopy('nativeIntegrationsEcosystem'),
    cells: [publicCopy('basicIncludedAdvancedPaid'), publicCopy('mustBuildIntegrations')],
  },
  {
    label: publicCopy('fullControlOfStylingWithoutCode'),
    cells: [publicCopy('business'), publicCopy('codeLevelControl')],
  },
  {
    label: publicCopy('customDomainsOutOfTheBox'),
    cells: [publicCopy('pro'), publicCopy('customDeploymentOnly')],
  },
  {
    label: publicCopy('intuitiveUiForBuilders'),
    cells: ["Y", publicCopy('developerOrientedBuilder')],
  },
]

</script>
