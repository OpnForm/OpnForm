<template>
  <SiteIntegrations
    split
    :title="publicCopy('connectOpnformToYourWorkflow')"
    :description="publicCopy('sendResponsesInstantlyToYourToolsAutomate')"
  />
  <SiteSection :description="publicCopy('chooseTheDistributionMethodThatFitsYour')">
    <template #title>{{ publicCopy('shareYourFormAnywhere') }}</template>

    <div class="grid gap-4 sm:gap-6 lg:grid-cols-2">
      <article
        v-for="card in shareCards"
        :key="card.key"
        class="grid min-w-0 items-end gap-3 overflow-hidden rounded-2xl border border-neutral-200/70 bg-neutral-50 pt-5 pl-5 sm:grid-cols-12 sm:gap-6 sm:rounded-3xl sm:pt-8 sm:pl-8 md:pt-10 md:pl-10 lg:pt-6 lg:pl-6"
        :class="{ 'lg:col-span-2': card.size === 'large' }"
      >
        <SiteFeatureHeading
          :icon="card.icon"
          class="self-start pr-5 sm:pr-0 lg:pb-6"
          :class="card.size === 'large' ? 'sm:col-span-4 lg:col-span-3' : 'sm:col-span-6 md:col-span-5'"
        >
          {{ card.title }}
        </SiteFeatureHeading>
        <div
          :class="card.size === 'large'
            ? '-ml-5 sm:col-span-8 sm:ml-0 lg:col-span-9'
            : 'ml-auto max-w-70 sm:col-span-6 md:col-span-7'"
        >
          <img
            loading="lazy"
            v-bind="card.image"
            alt=""
            class="w-full translate-y-2 sm:translate-y-4"
          />
        </div>
      </article>
    </div>

    <div
      class="mt-7 sm:mt-16 text-center text-base font-normal text-neutral-600 leading-6 sm:leading-7"
    >
      {{ publicCopy('yourFormsAreAccessibleWhereverYourAudience') }}
    </div>
    <SiteActions class="mt-6">
      <SiteButton
        :to="publicPath({ name: authenticated ? 'forms-create' : 'forms-create-guest' })"
        trailing-icon="i-heroicons-arrow-up-right-20-solid"
        :label="publicCopy('getStartedItSFree')"
      />
    </SiteActions>
  </SiteSection>

  <section class="bg-white">
    <div class="px-4 sm:px-8 lg:px-12">
      <div
        class="mx-auto w-full max-w-336 overflow-hidden sm:rounded-4xl sm:border sm:border-neutral-200 sm:bg-neutral-50"
      >
        <div
          class="relative py-5 sm:px-8 sm:py-10 md:px-10 lg:px-14 lg:py-14 xl:px-35 xl:py-24"
        >
          <img
            src="/img/pages/welcome/Graphic.svg"
            width="1344" height="353"
            loading="lazy" decoding="async" alt="" aria-hidden="true"
            class="pointer-events-none absolute inset-x-0 top-[45%] hidden min-h-[55%] min-w-full object-cover sm:block"
          />
          <div
            class="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-16 relative z-10"
          >
            <div class="flex flex-col items-start gap-2">
              <SiteSectionTitle class="xl:w-138">
                {{ publicCopy('openSourceSecureYoursToHostAnywhere') }}
              </SiteSectionTitle>
              <p
                class="my-2 sm:my-4 text-base font-normal text-neutral-600 leading-6 sm:leading-7"
              >
                {{ publicCopy('opnformIsFullyOpenSourceAndBuilt') }}
              </p>
              <p
                class="text-base font-normal text-neutral-600 leading-6 sm:leading-7"
              >
                {{ publicCopy('useOurEuBasedCloudOrDeploy') }}
              </p>

              <SiteButton
                :to="publicPath({
                  name: authenticated ? 'forms-create' : 'forms-create-guest',
                })"
                class="my-4 lg:my-10"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
                :label="publicCopy('createAFormdbbbd7')"
              />

              <div class="flex flex-wrap gap-x-4 gap-y-2 text-blue-600 sm:gap-8">
                <a
                  v-for="link in openSourceLinks"
                  :key="link.href"
                  :href="link.href"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex min-h-11 items-center gap-1 font-medium hover:text-blue-700 hover:no-underline"
                >
                  {{ link.label }}
                  <UIcon name="i-heroicons-arrow-up-right-20-solid" class="size-5" aria-hidden="true" />
                </a>
              </div>
            </div>
            <div class="grid gap-2 rounded-2xl bg-neutral-50 p-2 sm:flex sm:flex-col sm:items-start sm:gap-3 sm:bg-transparent sm:p-0 xl:pl-13">
              <SiteFeaturePill
                v-for="pill in securityPills"
                :key="pill.label"
                v-bind="pill"
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <SiteSection id="teams" :description="publicCopy('manageFormsAtScaleWithPowerfulCollaboration')">
    <template #title>
      {{ publicCopy('flexibleForIndividuals') }}
      <br class="hidden sm:block" />
      {{ publicCopy('reliableForTeams') }}
    </template>

    <div class="mb-7 grid gap-4 sm:mb-16 sm:grid-cols-2 sm:gap-6 lg:grid-cols-6">
      <SiteFeatureCard
        v-for="(block, index) in teamFeatureBlocks"
        :key="block.title"
        v-bind="block"
        :class="index < 2 ? 'lg:col-span-3' : 'sm:col-span-2'"
      />
    </div>

    <div class="text-center">
      <SiteActions>
        <SiteButton
          :to="publicPath({ name: 'enterprise' })"
          trailing-icon="i-heroicons-arrow-up-right-20-solid"
          :label="publicCopy('learnAboutEnterprise')"
        />
        <SiteButton
          :to="publicPath({ name: 'pricing' })"
          :label="publicCopy('viewPricing')"
          variant="outline"
          color="neutral"
        />
      </SiteActions>
    </div>
  </SiteSection>
</template>

<script setup>
import opnformConfig from "~/opnform.config.js"

const { publicCopy, publicPath } = usePublicSite()

const { isAuthenticated: authenticated } = useIsAuthenticated()

const openSourceLinks = [
  { href: opnformConfig.links.github_url, label: publicCopy('viewGithub') },
  { href: opnformConfig.links.self_hosting, label: publicCopy('selfHostOpnform') },
  { href: opnformConfig.links.tech_docs, label: publicCopy('openSourceBenefits') },
]

const shareCards = [
  {
    key: "link",
    size: "large",
    title: publicCopy('shareWithASimpleLink'),
    icon: "i-heroicons-link",
    image: { src: "/img/pages/welcome/share-1.png", width: 832, height: 148 },
  },
  {
    key: "embed",
    size: "small",
    title: publicCopy('embedOnYourWebsiteOrApp'),
    icon: "i-heroicons-code-bracket-square",
    image: { src: "/img/pages/welcome/share-2.png", width: 308, height: 168 },
  },
  {
    key: "notion",
    size: "small",
    title: publicCopy('addFormsDirectlyIntoNotion'),
    icon: "i-simple-icons-notion",
    image: { src: "/img/pages/welcome/share-3.png", width: 294, height: 170 },
  },
  {
    key: "domain",
    size: "small",
    title: publicCopy('useYourOwnCustomDomain'),
    icon: "i-heroicons-globe-alt",
    image: { src: "/img/pages/welcome/share-4.png", width: 308, height: 172 },
  },
  {
    key: "qr",
    size: "small",
    title: publicCopy('generateQrCodesForOfflineCollection'),
    icon: "i-heroicons-qr-code",
    image: { src: "/img/pages/welcome/share-5.png", width: 308, height: 172 },
  },
]

const securityPills = [
  {
    label: publicCopy('100OpenSourceAuditable'),
    icon: "i-heroicons-code-bracket-square",
    color: "blue",
  },
  {
    label: publicCopy('euHostingGdprFriendlyArchitecture'),
    icon: "i-heroicons-globe-europe-africa",
    color: "red",
  },
  {
    label: publicCopy('selfHostingOnPremiseDeployments'),
    icon: "i-heroicons-server-stack",
    color: "pink",
  },
  {
    label: publicCopy('ssoSamlSupport'),
    icon: "i-heroicons-lock-closed",
    color: "violet",
  },
  {
    label: publicCopy('formSubmissionAuditLogs'),
    icon: "i-heroicons-clipboard-document-check",
    color: "sky",
  },
  {
    label: publicCopy('soc2ComplianceUnderway'),
    icon: "i-heroicons-shield-check",
    color: "orange",
  },
  {
    label: publicCopy('twoFactorAuthentication2faSupport'),
    icon: "i-heroicons-key",
    color: "fuchsia",
  },
  {
    label: publicCopy('endToEndDataEncryption'),
    icon: "i-heroicons-lock-closed",
    color: "emerald",
  },
]

const teamFeatureBlocks = [
  {
    title: publicCopy('collaborationManagement'),
    description:
      publicCopy('coordinateWorkAcrossTeamsWithSharedWorkspaces'),
    image: { src: "/img/pages/welcome/team-1.png", width: 496, height: 292 },
  },
  {
    title: publicCopy('securityCompliance'),
    description:
      publicCopy('stayAlignedWithInternalRequirementsThroughSso'),
    image: { src: "/img/pages/welcome/team-2.png", width: 992, height: 584 },
  },
  {
    title: publicCopy('brandingControl'),
    to: publicPath({ name: 'enterprise', hash: '#white-label' }),
    description: publicCopy('fullyBrandYourFormsOrWhiteLabel'),
    image: { src: "/img/pages/welcome/team-3.png", width: 480, height: 292 },
  },
  {
    title: publicCopy('auditHistory'),
    description: publicCopy('fullVisibilityIntoFormAndSubmissionActivity'),
    image: { src: "/img/pages/welcome/team-4.png", width: 622, height: 328 },
  },
  {
    title: publicCopy('prioritySupportba435c'),
    description: publicCopy('getHelpFastWithDedicatedEnterpriseSupport'),
    image: { src: "/img/pages/welcome/team-5.png", width: 601, height: 328 },
  },
]
</script>
