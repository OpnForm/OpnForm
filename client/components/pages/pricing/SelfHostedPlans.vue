<template>
  <div :class="compact ? 'grid gap-4 md:grid-cols-2 md:items-start md:gap-6' : 'space-y-4 sm:space-y-6'">
    <SelfHostedPlanCard
      :compact="compact"
      icon="i-heroicons-users-20-solid"
      :title="publicCopy('communityEdition')"
      :description="publicCopy('perfectForIndividualsAndTeamsWhoWant')"
      :price="publicCopy('freeOss')"
      :features="communityEditionFeatures"
    >
      <SiteActions class="sm:justify-start">
        <SiteButton
          v-if="showExplore"
          variant="outline"
          color="neutral"
          :label="publicCopy('exploreSelfHosting')"
          :to="publicPath({ name: 'self-hosted-form-builder' })"
        />
        <SiteButton
          variant="outline"
          color="neutral"
          :label="publicCopy('viewSelfHostingDocs')"
          :to="opnformConfig.links.self_hosting"
          target="_blank"
        />
      </SiteActions>
    </SelfHostedPlanCard>

    <SelfHostedPlanCard
      :compact="compact"
      icon="i-heroicons-shield-check-20-solid"
      :title="publicCopy('enterpriseLicense')"
      :description="publicCopy('builtForOrganizationsThatNeedGovernanceCustomization')"
      :price="formatPublicUsd(yearlyPrice)"
      :period="publicCopy('yearPerInstance')"
      :features="enterpriseLicenseFeatures"
      :class="{ 'border-blue-300! ring-4 ring-blue-100': compact }"
    >
      <SiteButton :label="publicCopy('buyLicense')" :to="publicPath({ name: 'self-hosted-form-builder-license' })" />
      <p class="mt-3 text-sm leading-5 text-neutral-600">
        {{ publicCopy('selfServiceCheckoutLicenseKeyDeliveredBy') }}
      </p>
      <UButton
        size="sm"
        variant="link"
        color="neutral"
        :label="publicCopy('needInvoiceOrProcurement')"
        class="min-h-11 max-w-full p-0 text-left text-sm font-medium text-blue-700"
        :ui="{ label: 'whitespace-normal' }"
        @click.prevent="openChat"
      />
    </SelfHostedPlanCard>
  </div>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

defineProps({ showExplore: Boolean, compact: Boolean })

const { publicCopy, publicPath, formatPublicUsd } = usePublicSite()
const { yearlyPrice } = useSelfHostedPricing()
const { openChat } = useCrisp()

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
  publicCopy('whiteLabelingTheming'),
  publicCopy('packagedUpdatesMigrationTooling'),
  publicCopy('prioritySupport'),
]
</script>
