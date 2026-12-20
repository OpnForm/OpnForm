<template>
  <PillarEditionGuide v-model="selection" />
  <div class="grid gap-4 md:grid-cols-2 md:gap-6">
    <SelfHostedPlanCard
      compact
      icon="i-heroicons-users-20-solid"
      :title="publicCopy('communityEdition')"
      :description="publicCopy('perfectForIndividualsAndTeamsWhoWant')"
      :price="publicCopy('free')"
      period="AGPLv3"
      :class="{ 'border-blue-500! ring-4 ring-blue-100': selection === 'community' }"
      :features="communityEditionFeatures"
    >
      <SiteButton
        variant="outline"
        color="neutral"
        class="w-full"
        :label="publicCopy('viewSelfHostingDocs')"
        trailing-icon="i-heroicons-arrow-up-right"
        :to="opnformConfig.links.self_hosting"
        target="_blank"
      />
      <template #note>{{ publicCopy('pillarOwnCosts') }}</template>
    </SelfHostedPlanCard>

    <SelfHostedPlanCard
      compact
      icon="i-heroicons-shield-check-20-solid"
      :title="publicCopy('enterpriseLicense')"
      :description="publicCopy('builtForOrganizationsThatNeedGovernanceCustomization')"
      :price="formatPublicUsd(yearlyPrice)"
      :period="publicCopy('yearPerInstance')"
      :features="enterpriseLicenseFeatures"
      class="bg-blue-50/60!"
      :class="selection === 'enterprise' ? 'border-blue-500! ring-4 ring-blue-100' : 'border-blue-200!'"
    >
      <SiteButton class="w-full" :label="publicCopy('buyLicense')" :to="publicPath({ name: 'self-hosted-form-builder-license' })" />
      <template #note>
        {{ publicCopy('selfServiceCheckoutLicenseKeyDeliveredBy') }}
        <br />
        <UButton
          size="sm"
          variant="link"
          color="neutral"
          :label="publicCopy('needInvoiceOrProcurement')"
          class="min-h-11 max-w-full p-0 text-left text-sm font-medium text-blue-700"
          :ui="{ label: 'whitespace-normal' }"
          @click.prevent="openChat"
        />
      </template>
    </SelfHostedPlanCard>
  </div>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

const { publicCopy, publicPath, formatPublicUsd } = usePublicSite()
const { yearlyPrice } = useSelfHostedPricing()
const { openChat } = useCrisp()
const selection = ref('')

const communityEditionFeatures = [
  publicCopy('unlimitedFormsSubmissions'),
  publicCopy('licenseCoreFeatures'),
  publicCopy('preFillsUrlParameters'),
  publicCopy('licenseTwoUsers'),
  publicCopy('licenseCoreWorkspaces'),
  publicCopy('licenseCommunitySso'),
  publicCopy('licenseBrandingRequired'),
  publicCopy('communitySupport'),
]

const enterpriseLicenseFeatures = [
  publicCopy('moreThan2Users'),
  publicCopy('brandingRemoval'),
  publicCopy('customSmtp'),
  publicCopy('advancedIntegrationsWhenReady'),
  publicCopy('multiWorkspaceSupport'),
  publicCopy('multiUserWithRolesPermissions'),
  publicCopy('advancedSsoSamlLdap'),
  publicCopy('auditLogsComplianceFeatures'),
  publicCopy('licenseBrandingTitle'),
  publicCopy('packagedUpdatesMigrationTooling'),
  publicCopy('prioritySupport'),
]
</script>
