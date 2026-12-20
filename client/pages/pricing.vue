<template>
  <div>
    <section class="bg-white">
      <div class="relative">
        <div class="px-4 sm:px-8 lg:px-12 py-9 sm:py-28 text-center relative z-2">
          <SiteHero>
            <template #title>
              {{ publicCopy('simplePricing') }}
              <br class="hidden sm:block" />
              {{ publicCopy('basedOnYourNeeds') }}
            </template>
            <template #description>{{ publicCopy('noLockedInContractsUpgradeOrCancel') }}</template>
          </SiteHero>
        </div>
        <div
          class="pointer-events-none w-full h-full bg-linear-to-b from-white from-20% via-blue-50 via-50% to-white to-80% absolute inset-0"
        ></div>
      </div>
      <div class="px-4 sm:px-8 lg:px-12">
        <div class="flex flex-col items-center gap-1">
          <MonthlyYearlySelector v-model="pricingIsYearly" />
          <a
            href="#feature-comparison"
            class="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-blue-700 sm:hidden"
          >
            {{ publicCopy('featureComparison') }}
            <UIcon name="i-heroicons-arrow-down" class="size-4" aria-hidden="true" />
          </a>
        </div>

        <div
          class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mt-2 sm:mt-6 max-w-266 mx-auto"
        >
          <PricingPlanCard
            :title="publicCopy('free')"
            icon="i-heroicons-bolt-20-solid"
            :description="publicCopy('startCollectingUnlimitedResponsesWithNoFriction')"
            :price="formatPublicUsd(0)"
            :features="freeFeatures"
            :includes="publicCopy('includes')"
            :action="publicCopy(authenticated ? 'goToApp' : 'getStartedFree')"
            :to="authenticated ? { name: 'home' } : publicPath({ name: 'register' })"
          />
          <PricingPlanCard
            title="Pro"
            icon="i-heroicons-sparkles-20-solid"
            :description="publicCopy('aPolishedProfessionalExperienceForSeriousWork')"
            :price="formatAnimatedPlanPrice('pro')"
            :features="proFeatures"
            :includes="publicCopy('everythingInFreePlus')"
            monthly
            featured
            :action="paidPlanCtaLabel('Pro')"
            @select="handlePlanCta('pro')"
          />
          <PricingPlanCard
            title="Business"
            icon="i-heroicons-building-office-20-solid"
            :description="publicCopy('builtForTeamsAndAgenciesManagingForms')"
            :price="formatAnimatedPlanPrice('business')"
            :features="businessFeatures"
            :includes="publicCopy('everythingInProPlus')"
            monthly
            :action="paidPlanCtaLabel('Business')"
            @select="handlePlanCta('business')"
          />
          <PricingPlanCard
            title="Enterprise"
            icon="i-heroicons-globe-alt-20-solid"
            :description="publicCopy('enterpriseGradeSecurityComplianceAndControl')"
            :price="formatAnimatedPlanPrice('enterprise')"
            :features="enterpriseFeatures"
            :includes="publicCopy('everythingInBusinessPlus')"
            monthly
            :action="paidPlanCtaLabel('Enterprise')"
            @select="handlePlanCta('enterprise')"
          />
        </div>
      </div>
    </section>

    <section class="pt-12 sm:pt-16 bg-white">
      <TrustedTeams />
    </section>

    <section class="pt-2 pb-6 sm:py-28 px-4 sm:px-8 lg:px-12 bg-white">
      <FeatureComparison :yearly="pricingIsYearly" />
    </section>

    <section class="pb-4 sm:pt-12 sm:pb-6 sm:px-8 lg:px-12 bg-white">
      <Testimonials />
    </section>

    <section id="self-hosted" class="scroll-mt-20 pt-4 pb-4 sm:pt-6 sm:pb-28 px-4 sm:px-8 lg:px-12 bg-white">
      <div class="mx-auto max-w-266">
        <div class="text-center">
          <SiteSectionTitle>
            {{ publicCopy('selfHostOpnform') }}
          </SiteSectionTitle>
          <p
            class="mt-4 text-base font-normal leading-7 text-neutral-600"
          >
            {{ publicCopy('selfHostTheCoreProductForFree') }}
          </p>
        </div>

        <div class="mt-7 space-y-4 sm:mt-16 sm:space-y-6">
          <SelfHostedPlanCard
            icon="i-heroicons-users-20-solid"
            :title="publicCopy('communityEdition')"
            :description="publicCopy('perfectForIndividualsAndTeamsWhoWant')"
            :price="publicCopy('freeOss')"
            :features="communityEditionFeatures"
          >
            <SiteActions class="sm:justify-start">
              <SiteButton
                variant="outline"
                color="neutral"
                :label="publicCopy('exploreSelfHosting')"
                :to="publicPath({ name: 'self-hosted-form-builder' })"
              />
              <SiteButton
                variant="outline"
                color="neutral"
                :label="publicCopy('viewSelfHostingDocs')"
                to="https://docs.opnform.com/deployment/docker"
                target="_blank"
              />
            </SiteActions>
          </SelfHostedPlanCard>

          <SelfHostedPlanCard
            icon="i-heroicons-shield-check-20-solid"
            :title="publicCopy('enterpriseLicense')"
            :description="publicCopy('builtForOrganizationsThatNeedGovernanceCustomization')"
            :price="formatPublicUsd(yearlyPrice)"
            :period="publicCopy('yearPerInstance')"
            :features="enterpriseLicenseFeatures"
          >
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
              <SiteButton :label="publicCopy('buyLicense')" :to="publicPath({ name: 'self-hosted-form-builder-license' })" />
              <UButton
                :label="publicCopy('licenseBrandingDemo')"
                :to="publicPath({ name: 'enterprise', hash: '#white-label' })"
                variant="link"
                trailing-icon="i-heroicons-arrow-right-20-solid"
                class="min-h-11 max-w-full px-0 text-blue-700 max-sm:w-full max-sm:justify-center"
                :ui="{ label: 'whitespace-normal' }"
              />
            </div>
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
      </div>
    </section>

    <FaqSection
      :faqs="faqs"
      :title="publicCopy('pricingFaqTitle')"
      :description="publicCopy('findAnswersAboutPlansOnboardingRolesAnd')"
      :default-open-index="2"
      id-prefix="pricing-faq-answer"
      @contact="openChat"
    />

    <OpenFormFooter :show-pricing="false" />
  </div>
</template>

<script setup>
import FeatureComparison from "~/components/pages/pricing/FeatureComparison.vue"
import FaqSection from "~/components/pages/FaqSection.vue"
import { useIsAuthenticated } from "~/composables/useIsAuthenticated.js"

const { publicCopy, publicPath, formatPublicUsd } = usePublicSite()
const { openChat } = useCrisp()

definePageMeta({
  layout: "default",
  middleware: ["self-hosted"],
})

useOpnSeoMeta({
  title: publicCopy('pricing'),
  description:
    publicCopy('allOfOurCoreFeaturesAreFree'),
})

const { openSubscriptionModal } = useAppModals()
const { isAuthenticated: authenticated } = useIsAuthenticated()
const { getPlanPrice } = useBillingUpsell()
const { yearlyPrice } = useSelfHostedPricing()

const pricingIsYearly = ref(true)
const displayedPlanPrices = ref({
  pro: 0,
  business: 0,
  enterprise: 0,
})
const reducedMotion = usePreferredReducedMotion()
const activePriceAnimationFrame = ref(null)
let hasInitializedDisplayedPrices = false

const planPriceValues = computed(() => ({
  pro: getPlanPrice("pro", pricingIsYearly.value) ?? 0,
  business: getPlanPrice("business", pricingIsYearly.value) ?? 0,
  enterprise: getPlanPrice("enterprise", pricingIsYearly.value) ?? 0,
}))

function easeOutCubic(progress) {
  return 1 - (1 - progress) ** 3
}

function formatAnimatedPlanPrice(plan) {
  const price = displayedPlanPrices.value[plan]
  return price == null ? null : formatPublicUsd(price)
}

function animatePlanPrices(nextPrices) {
  if (activePriceAnimationFrame.value) {
    cancelAnimationFrame(activePriceAnimationFrame.value)
  }

  if (reducedMotion.value === 'reduce') {
    displayedPlanPrices.value = nextPrices
    activePriceAnimationFrame.value = null
    return
  }

  const startPrices = { ...displayedPlanPrices.value }
  const duration = 450
  const startTime = performance.now()

  const tick = (currentTime) => {
    const progress = Math.min((currentTime - startTime) / duration, 1)
    const easedProgress = easeOutCubic(progress)

    displayedPlanPrices.value = Object.keys(nextPrices).reduce((prices, plan) => {
      const startPrice = startPrices[plan] ?? 0
      const endPrice = nextPrices[plan] ?? 0

      prices[plan] = startPrice + (endPrice - startPrice) * easedProgress
      return prices
    }, {})

    if (progress < 1) {
      activePriceAnimationFrame.value = requestAnimationFrame(tick)
      return
    }

    displayedPlanPrices.value = { ...nextPrices }
    activePriceAnimationFrame.value = null
  }

  activePriceAnimationFrame.value = requestAnimationFrame(tick)
}

watch(
  planPriceValues,
  (nextPrices) => {
    if (!import.meta.client || !hasInitializedDisplayedPrices) {
      displayedPlanPrices.value = { ...nextPrices }
      hasInitializedDisplayedPrices = true
      return
    }

    animatePlanPrices(nextPrices)
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (activePriceAnimationFrame.value) {
    cancelAnimationFrame(activePriceAnimationFrame.value)
  }
})

const freeFeatures = [
  publicCopy('unlimitedFormsSubmissions'),
  publicCopy('fileUploadsBasicQuota'),
  publicCopy('formLogicValidation'),
  publicCopy('computedFieldsCalculations'),
  publicCopy('preFillsUrlParameters'),
  publicCopy('1WorkspaceOnly'),
  publicCopy('brandingRequired'),
  publicCopy('communitySupport'),
  publicCopy('apiAccess'),
  publicCopy('basicIntegrationsWebhooks'),
]

const proFeatures = [
  publicCopy('removeBranding'),
  publicCopy('customDomains'),
  publicCopy('formCustomCodeOnCustomDomains'),
  publicCopy('customSeoLinkPreviewsFavicon'),
  publicCopy('customSmtp'),
  publicCopy('discordSlackTelegram'),
  publicCopy('passwordProtectedForms'),
  publicCopy('formExpiration'),
  publicCopy('captcha'),
  publicCopy('analyticsDashboard'),
  publicCopy('aiFormGeneration'),
  publicCopy('editableSubmissions'),
  publicCopy('uniqueSubmissionIds'),
  publicCopy('multipleWorkspaces'),
  publicCopy('inviteTeamMembersToYourWorkspace'),
]

const businessFeatures = [
  publicCopy('multiUserWithRolesPermissions'),
  publicCopy('advancedBrandingCssFontsa0ff3b'),
  publicCopy('workspaceCustomCodeOnCustomDomains'),
  publicCopy('higherFileUploadSizeLimits'),
  publicCopy('prioritySupport'),
  publicCopy('partialSubmissions'),
  publicCopy('versioning'),
  publicCopy('advancedIntegrations'),
]

const enterpriseFeatures = [
  publicCopy('samlLdapSso'),
  publicCopy('auditLogsComplianceFeatures'),
  publicCopy('externalStorageSupport'),
  publicCopy('whiteLabelHostingOption'),
  publicCopy('slaOnboardingSupport'),
]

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
  publicCopy('licenseBrandingTitle'),
  publicCopy('licenseBrandingSignIn'),
  publicCopy('licenseBrandingEmails'),
  publicCopy('removeBranding'),
  publicCopy('customSmtp'),
  publicCopy('advancedIntegrationsWhenReady'),
  publicCopy('multiWorkspaceSupport'),
  publicCopy('multiUserWithRolesPermissions'),
  publicCopy('ssoAuditLogsComplianceFeatures'),
  publicCopy('packagedUpdatesMigrationTooling'),
  publicCopy('prioritySupport'),
]

const faqs = [
  {
    question: publicCopy('isThereAnySubmissionLimit'),
    answer:
      publicCopy('noSubmissionsAreUnlimitedOnAllPlans'),
  },
  {
    question: publicCopy('areIntegrationsIncludedInTheFreePlan'),
    answer:
      publicCopy('yesBasicIntegrationsLikeWebhooksAndApi'),
  },
  {
    question: publicCopy('pricingHostingQuestion'),
    answer: publicCopy('pricingHostingAnswer'),
  },
  {
    question: publicCopy('canIHideTheOpnformBranding'),
    answer:
      publicCopy('yesYouCanRemoveTheMadeWith'),
  },
  {
    question: publicCopy('licenseBrandingQuestion'),
    answer: publicCopy('licenseBrandingAnswer'),
  },
  {
    question: publicCopy('canICustomizeMyFormSSeo'),
    answer:
      publicCopy('yesProAndHigherPlansIncludeA'),
  },
  {
    question: publicCopy('isThereADifferenceBetweenMonthlyAnd'),
    answer:
      publicCopy('yearlyBillingIsDiscountedComparedToPaying'),
  },
  {
    question: publicCopy('howCanIPayForMySubscription'),
    answer:
      publicCopy('weSupportCardPaymentsViaStripeYou'),
  },
  {
    question: publicCopy('doYouOfferDiscountsForNonProfits'),
    answer:
      publicCopy('yesWeOfferDiscountedPricingForNon'),
  },
  {
    question: publicCopy('canICancelMySubscriptionAnytime'),
    answer:
      publicCopy('yesYouCanCancelAnytimeFromThe'),
  },
  {
    question: publicCopy('canISwitchBetweenPlans'),
    answer:
      publicCopy('yesYouCanUpgradeOrDowngradeAt'),
  },
  {
    question: publicCopy('doYouOfferRefunds'),
    answer:
      publicCopy('ifSomethingIsnTWorkingAsExpected'),
  },
  {
    question: publicCopy('whatSIncludedWhenISelfHost'),
    answer:
      publicCopy('selfHostingIncludesTheCoreOpnformApp'),
  },
  {
    question: publicCopy('doYouOfferAFreeTrialOf'),
    answer:
      publicCopy('weDonTCurrentlyOfferAnAutomated'),
  },
  {
    question: publicCopy('isThereAnApiAndIsIt'),
    answer:
      publicCopy('yesOpnformHasAnApiAndApi'),
  },
  {
    question: publicCopy('canICollaborateWithMyTeam'),
    answer:
      publicCopy('youCanInviteTeamMembersToA'),
  },
]

const paidPlanCtaLabel = (plan) => authenticated.value
  ? publicCopy('upgradeChoose', { plan })
  : publicCopy('createAccount')

const pricingSchema = computed(() => buildSchemaGraph([
  buildOrganizationSchema(),
  buildWebsiteSchema(),
  buildSoftwareApplicationSchema({
    offers: buildOfferCatalogSchema([
      { name: "Free", price: 0 },
      { name: "Pro", price: getPlanPrice("pro", false) },
      { name: "Business", price: getPlanPrice("business", false) },
      { name: "Enterprise", price: getPlanPrice("enterprise", false) },
    ]),
  }),
  buildWebPageSchema({
    name: publicCopy('pricing'),
    description:
      publicCopy('allOfOurCoreFeaturesAreFree'),
    path: "/pricing",
  }),
  buildBreadcrumbSchema([
    { name: "Home", path: "/" },
    { name: publicCopy('pricing'), path: "/pricing" },
  ]),
  buildFaqSchema(faqs),
]))

useJsonLd("pricing-schema", pricingSchema)

const handlePlanCta = (plan) => {
  if (!authenticated.value) {
    return navigateTo(publicPath({ name: "register" }))
  }
  openSubscriptionModal({ plan, yearly: pricingIsYearly.value })
}
</script>
