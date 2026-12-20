<template>
  <main class="bg-white wrap-anywhere">
    <section class="relative isolate overflow-hidden border-b border-blue-100 bg-linear-to-b from-white to-[#f3f7ff]">
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 hidden bg-[radial-gradient(ellipse_at_75%_65%,#c9ddff,transparent_50%)] lg:block"
      />
      <div class="mx-auto grid max-w-7xl items-center gap-6 px-4 pt-8 pb-9 sm:gap-10 sm:px-8 sm:py-14 lg:grid-cols-[1fr_27rem] lg:gap-14 lg:px-12 lg:py-20 xl:grid-cols-[1fr_30rem] xl:gap-20">
        <div class="mx-auto max-w-xl text-center lg:mx-0 lg:text-left">
          <h1 class="text-balance text-[clamp(2rem,8vw,3rem)] leading-[1.09] font-semibold tracking-[-0.05em] text-neutral-950 lg:text-5xl xl:text-6xl">
            OpnForm Enterprise
            <span class="block text-blue-600">{{ publicCopy('licensePlacement') }}</span>
          </h1>
          <p class="mt-4 text-pretty text-base leading-6 text-neutral-600 sm:text-lg sm:leading-8">
            {{ publicCopy('unlockEnterpriseFeaturesForYourSelfHosted') }}
          </p>
          <div class="mt-6 hidden flex-wrap gap-2 sm:flex sm:justify-center lg:justify-start">
            <SiteFeaturePill v-for="benefit in benefits" :key="benefit.label" v-bind="benefit" />
          </div>
          <div class="mt-5 hidden flex-wrap items-center justify-center gap-x-5 gap-y-1 sm:flex lg:justify-start">
            <UButton
              to="#included"
              variant="link"
              class="min-h-11 px-0"
              trailing-icon="i-heroicons-arrow-down-20-solid"
              :label="publicCopy('whatIsIncluded')"
            />
            <UButton
              to="#activation"
              variant="link"
              color="neutral"
              class="min-h-11 px-0"
              trailing-icon="i-heroicons-arrow-down-20-solid"
              :label="publicCopy('licenseActivationHeading')"
            />
          </div>
        </div>

        <div id="license" class="min-w-0 scroll-mt-20">
          <SelfHostedLicenseCheckout />
          <div class="mx-auto mt-3 max-w-lg text-center">
            <UButton
              color="neutral"
              variant="link"
              class="min-h-11 text-sm text-neutral-600"
              :ui="{ label: 'whitespace-normal text-balance' }"
              :label="publicCopy('needInvoiceOrProcurementHelp')"
              @click="openChat"
            />
          </div>
        </div>
      </div>
    </section>

    <section id="included" class="mx-auto max-w-7xl scroll-mt-12 px-4 py-10 sm:px-8 sm:py-16 lg:px-12 lg:py-20">
      <SiteSectionTitle class="sm:text-center">
        {{ publicCopy('whatIsIncluded') }}
      </SiteSectionTitle>
      <div class="mt-6 grid gap-3 sm:mt-10 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
        <SiteFeatureCard v-for="feature in licenseFeatures" :key="feature.title" v-bind="feature" />
      </div>
    </section>

    <section id="activation" class="scroll-mt-16 bg-[#101b34] text-white">
      <div class="mx-auto grid max-w-7xl items-start gap-7 px-4 py-10 sm:px-8 sm:py-16 lg:grid-cols-[0.85fr_1.15fr] lg:gap-x-20 lg:px-12 lg:py-20">
        <div>
          <SiteSectionTitle inverse>
            {{ publicCopy('licenseActivationHeading') }}
          </SiteSectionTitle>
          <p class="mt-4 max-w-md text-pretty leading-7 text-blue-100">
            {{ publicCopy('licenseExistingInstance') }}
          </p>
        </div>
        <ol class="space-y-5 sm:space-y-7 lg:col-start-2 lg:row-span-2">
          <li v-for="(step, index) in activationSteps" :key="step.title" class="relative flex gap-3 sm:gap-5">
            <span
              v-if="index < activationSteps.length - 1"
              class="absolute top-10 -bottom-5 left-5 w-px bg-blue-200/20 sm:-bottom-7"
              aria-hidden="true"
            />
            <span class="grid size-10 shrink-0 place-items-center rounded-full border border-blue-300/30 bg-blue-400/10 font-semibold text-blue-100" aria-hidden="true">
              {{ index + 1 }}
            </span>
            <div class="pt-1.5">
              <h3 class="text-lg font-semibold !text-white">{{ step.title }}</h3>
              <p class="mt-1 text-[15px] leading-6 text-blue-100/90 sm:text-base sm:leading-7">{{ step.description }}</p>
            </div>
          </li>
        </ol>
        <SiteActions class="lg:col-start-1 lg:row-start-2 lg:justify-start">
          <SiteButton
            to="#license"
            inverse
            :label="publicCopy('buyLicense')"
            trailing-icon="i-heroicons-arrow-up-20-solid"
          />
          <SiteButton
            to="https://docs.opnform.com/deployment/license-activation"
            external
            class="text-blue-100 hover:text-white"
            variant="link"
            :label="publicCopy('licenseGuide')"
            trailing-icon="i-heroicons-arrow-up-right-20-solid"
          />
        </SiteActions>
      </div>
    </section>

    <section class="mx-auto grid max-w-7xl gap-5 px-4 py-10 sm:px-8 sm:py-16 lg:grid-cols-[0.85fr_1.15fr] lg:gap-20 lg:px-12 lg:py-20">
      <SiteSectionTitle compact>
        {{ publicCopy('frequentlyAskedQuestions') }}
      </SiteSectionTitle>
      <UAccordion
        :items="faqs"
        :ui="{
          item: 'border-neutral-200',
          trigger: 'py-4 text-left text-base font-semibold text-neutral-900',
          label: 'whitespace-normal',
          body: 'pb-4 text-[15px] leading-7 text-neutral-600',
        }"
      />
    </section>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
const { publicCopy, publicPath } = usePublicSite()
const { openChat } = useCrisp()

definePageMeta({
  layout: 'default',
  middleware: ['self-hosted'],
})

useOpnSeoMeta({
  title: publicCopy('selfHostedEnterpriseLicense'),
  description: publicCopy('buyASelfHostedOpnformEnterpriseLicense'),
})

const benefits = [
  { icon: 'i-heroicons-users', label: publicCopy('moreThan2Users'), color: 'blue' },
  { icon: 'i-heroicons-shield-check', label: 'SAML / LDAP', color: 'emerald' },
  { icon: 'i-heroicons-document-text', label: publicCopy('auditAndGovernance'), color: 'violet' },
]

const activationSteps = [
  { title: publicCopy('licenseReceive'), description: publicCopy('licenseCheckEmail') },
  { title: publicCopy('licenseOpenSettings'), description: publicCopy('licenseOpenUserSettings') },
  { title: publicCopy('licenseActivate'), description: publicCopy('licenseActivateKey') },
]

const faqs = [
  { label: publicCopy('licenseCommunityQuestion'), content: publicCopy('licenseCommunityAnswer') },
  { label: publicCopy('licenseBrandingQuestion'), content: publicCopy('licenseBrandingAnswer') },
  { label: publicCopy('licenseInstanceQuestion'), content: publicCopy('licenseInstanceAnswer') },
  { label: publicCopy('licenseRequirementsQuestion'), content: publicCopy('licenseRequirementsAnswer') },
]

const licenseFeatures = [
  {
    icon: 'i-heroicons-users',
    title: publicCopy('moreThan2Users'),
    description: publicCopy('addTheTeamMembersYourSelfHosted'),
  },
  {
    icon: 'i-heroicons-shield-check',
    title: publicCopy('enterpriseSso'),
    description: publicCopy('unlockSamlAndLdapControlsForCentralized'),
  },
  {
    icon: 'i-heroicons-paint-brush',
    title: publicCopy('licenseBrandingTitle'),
    description: publicCopy('licenseBrandingDescription'),
    to: publicPath({ name: 'enterprise', hash: '#white-label' }),
    variant: 'highlight',
  },
  {
    icon: 'i-heroicons-document-text',
    title: publicCopy('auditAndGovernance'),
    description: publicCopy('useLicensedControlsForComplianceOrientedTeams'),
  },
  {
    icon: 'i-heroicons-envelope',
    title: publicCopy('workspaceSmtp'),
    description: publicCopy('configureDedicatedSmtpSettingsForIndividualWorkspaces'),
  },
  {
    icon: 'i-heroicons-chat-bubble-left-right',
    title: publicCopy('prioritySupport'),
    description: publicCopy('getHelpForYourSelfHostedEnterprise'),
  },
]
</script>
