<template>
  <div>
    <section class="bg-white">
      <div class="relative">
        <div class="relative z-2 mx-auto max-w-5xl px-8 py-14 text-center sm:py-24 lg:px-12">
          <UBadge
            color="primary"
            variant="subtle"
            class="mb-5"
          >
            {{ publicCopy('selfHostedEnterprise') }}
          </UBadge>
          <h1 class="text-4xl font-semibold tracking-[-1%] text-neutral-950 sm:text-[56px] sm:leading-16">
            {{ publicCopy('buyASelfHostedLicense') }}
          </h1>
          <p class="mx-auto mt-4 max-w-2xl text-lg font-normal leading-7 tracking-[-1.5%] text-neutral-600 sm:text-xl sm:leading-8">
            {{ publicCopy('unlockEnterpriseFeaturesForYourSelfHosted') }}
          </p>
        </div>
        <div class="pointer-events-none absolute inset-0 h-full w-full bg-linear-to-b from-white from-20% via-blue-50 via-50% to-white to-80%" />
      </div>

      <div class="px-8 pb-16 lg:px-12">
        <div class="mx-auto grid max-w-5xl gap-6 lg:grid-cols-[1fr_420px]">
          <div class="rounded-3xl border border-neutral-200 bg-white p-6 shadow-sm sm:p-8">
            <h2 class="text-2xl font-semibold tracking-[-1%] text-neutral-950">
              {{ publicCopy('whatIsIncluded') }}
            </h2>
            <p class="mt-3 text-base font-medium leading-7 tracking-[-1.1%] text-neutral-600">
              {{ publicCopy('selfHostedEnterpriseIsForTeamsThat') }}
            </p>

            <div class="mt-8 grid gap-4 sm:grid-cols-2">
              <div
                v-for="feature in licenseFeatures"
                :key="feature.title"
                class="rounded-2xl border border-neutral-200 bg-neutral-50/60 p-4"
              >
                <Icon
                  :name="feature.icon"
                  class="h-5 w-5 text-blue-600"
                />
                <h3 class="mt-3 text-base font-semibold text-neutral-950">
                  {{ feature.title }}
                </h3>
                <p class="mt-1 text-sm leading-6 text-neutral-600">
                  {{ feature.description }}
                </p>
              </div>
            </div>
          </div>

          <div class="rounded-3xl border border-blue-200 bg-white p-6 shadow-[0_18px_50px_rgba(59,130,246,0.12)] sm:p-8">
            <div class="flex items-start justify-between gap-4">
              <div>
                <h2 class="text-2xl font-semibold tracking-[-1%] text-neutral-950">
                  {{ publicCopy('enterpriseLicense') }}
                </h2>
                <p class="mt-2 text-sm leading-6 text-neutral-600">
                  {{ publicCopy('oneLicensePerSelfHostedInstance') }}
                </p>
              </div>
              <Icon
                name="heroicons:shield-check-20-solid"
                class="h-7 w-7 shrink-0 text-blue-600"
              />
            </div>

            <div class="mt-6">
              <MonthlyYearlySelector
                v-model="isYearly"
                :show-savings-badge="false"
              />
            </div>

            <div class="mt-8">
              <p class="flex items-end gap-2">
                <span class="text-4xl font-semibold tracking-[-1%] text-neutral-950">
                  {{ formatPublicUsd(monthlyDisplayPrice) }}
                </span>
                <span class="pb-1 text-base font-medium leading-7 text-neutral-600">
                  {{ publicCopy('mo') }}
                </span>
              </p>
              <p class="mt-2 text-sm leading-6 text-neutral-500">
                {{ billingSummary }}
              </p>
            </div>

            <form
              class="mt-8 space-y-4"
              @submit.prevent="startCheckout"
            >
              <TextInput
                name="billingEmail"
                :form="checkoutForm"
                :label="publicCopy('billingEmail')"
                native-type="email"
                autocomplete="email"
                :placeholder="publicCopy('youCompanyCom')"
                :required="true"
              />

              <UAlert
                v-if="errorMessage"
                color="error"
                variant="subtle"
                icon="i-heroicons-exclamation-triangle"
                :description="errorMessage"
              />

              <UButton
                type="submit"
                block
                size="lg"
                icon="i-heroicons-credit-card"
                :loading="isLoading"
                :disabled="!checkoutForm.billingEmail || isLoading"
                class="h-12 rounded-2xl font-semibold"
              >
                {{ publicCopy('continueToStripe') }}
              </UButton>
            </form>

            <i18n-t
              keypath="publicSite.licenseActivationInstructions"
              :locale="publicLocale"
              scope="global"
              tag="p"
              class="mt-6 rounded-2xl bg-neutral-50 p-4 text-sm leading-6 text-neutral-600"
            >
              <template #settings><strong lang="en">Settings</strong></template>
              <template #license><strong lang="en">License</strong></template>
            </i18n-t>

            <UButton
              variant="link"
              color="neutral"
              class="mt-4 p-0 font-medium"
              @click.prevent="contactUs"
            >
              {{ publicCopy('needInvoiceOrProcurementHelp') }}
            </UButton>
          </div>
        </div>
      </div>
    </section>

    <OpenFormFooter :show-cta="false" />
  </div>
</template>

<script setup>
import MonthlyYearlySelector from "~/components/pages/pricing/MonthlyYearlySelector.vue"

const { publicCopy, formatPublicUsd, publicLocale, publicRequestOptions } = usePublicSite()

definePageMeta({
  layout: "default",
  middleware: ["self-hosted"],
})

useOpnSeoMeta({
  title: publicCopy('selfHostedEnterpriseLicense'),
  description: publicCopy('buyASelfHostedOpnformEnterpriseLicense'),
})

const alert = useAlert()
const { tiers } = usePlanCatalog()
const { getPlanPrice } = useBillingUpsell()

const isYearly = ref(true)
const isLoading = ref(false)
const errorMessage = ref("")
const checkoutForm = useForm({
  billingEmail: "",
})

const yearlyPrice = computed(() => tiers.value.self_hosted?.price_yearly ?? 1999)
const monthlyPrice = computed(() => tiers.value.self_hosted?.price_monthly ?? 199)
const monthlyDisplayPrice = computed(() => {
  const catalogPrice = getPlanPrice("self_hosted", isYearly.value)
  if (catalogPrice !== null && catalogPrice !== undefined) return catalogPrice

  return isYearly.value ? Math.round(yearlyPrice.value / 12) : monthlyPrice.value
})
const billingSummary = computed(() => {
  if (isYearly.value) {
    return publicCopy('licenseBilledYearly', { price: formatPublicUsd(yearlyPrice.value) })
  }

  return publicCopy('licenseBilledMonthly', { price: formatPublicUsd(monthlyPrice.value) })
})

const licenseFeatures = [
  {
    icon: "heroicons:users",
    title: publicCopy('moreThan2Users'),
    description: publicCopy('addTheTeamMembersYourSelfHosted'),
  },
  {
    icon: "heroicons:shield-check",
    title: publicCopy('enterpriseSso'),
    description: publicCopy('unlockSamlAndLdapControlsForCentralized'),
  },
  {
    icon: "heroicons:paint-brush",
    title: publicCopy('brandingControls'),
    description: publicCopy('removeOpnformBrandingAndUseAdvancedWorkspace'),
  },
  {
    icon: "heroicons:document-text",
    title: publicCopy('auditAndGovernance'),
    description: publicCopy('useLicensedControlsForComplianceOrientedTeams'),
  },
  {
    icon: "heroicons:envelope",
    title: publicCopy('workspaceSmtp'),
    description: publicCopy('configureDedicatedSmtpSettingsForIndividualWorkspaces'),
  },
  {
    icon: "heroicons:chat-bubble-left-right",
    title: publicCopy('prioritySupport'),
    description: publicCopy('getHelpForYourSelfHostedEnterprise'),
  },
]

function startCheckout() {
  if (!checkoutForm.billingEmail || isLoading.value) return

  isLoading.value = true
  errorMessage.value = ""
  const cloudApiUrl = useRuntimeConfig().public.licenseApiEndpoint

  $fetch(`${cloudApiUrl}/licenses/create`, {
    ...publicRequestOptions(),
    method: "POST",
    body: {
      billingEmail: checkoutForm.billingEmail,
      plan: "self_hosted",
      period: isYearly.value ? "yearly" : "monthly",
    },
  }).then((response) => {
    window.location.href = response.checkoutUrl
  }).catch((error) => {
    const fieldError = error?.data?.errors?.billingEmail?.[0]
    const apiError = publicLocale.value === 'en' && (error?.data?.error || error?.data?.message)
    errorMessage.value = fieldError || apiError || publicCopy('licenseCheckoutFailed')
    alert.error(errorMessage.value)
  }).finally(() => {
    isLoading.value = false
  })
}

function contactUs() {
  useCrisp().openAndShowChat()
}
</script>
