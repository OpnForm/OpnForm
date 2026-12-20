<template>
  <div id="feature-comparison" class="mx-auto max-w-266 scroll-mt-6">
    <div class="text-center">
      <SiteSectionTitle id="feature-comparison-title">
        {{ publicCopy('featureComparison') }}
      </SiteSectionTitle>
      <p class="mt-3 text-pretty text-base leading-6 text-neutral-600 sm:mt-4 sm:leading-7">
        {{ publicCopy('compareTheFeaturesOfTheDifferentPlans') }}
      </p>
    </div>

    <table
      aria-labelledby="feature-comparison-title"
      aria-describedby="billing-period"
      class="mt-3 w-full table-fixed border-separate border-spacing-0 max-md:block sm:mt-4"
    >
      <colgroup class="max-md:hidden">
        <col class="w-[34%]">
        <col v-for="plan in plans" :key="plan.key">
      </colgroup>
      <thead class="sticky top-0 z-10 bg-white max-md:block">
        <tr class="max-md:block">
          <td id="billing-period" colspan="5" class="pt-2 text-center text-balance text-[13px] text-neutral-600 max-md:block sm:text-sm">
            {{ publicCopy(yearly ? 'pricesBilledAnnually' : 'pricesBilledMonthly') }}
          </td>
        </tr>
        <tr class="max-md:grid max-md:grid-cols-4">
          <th class="border-b border-neutral-200 max-md:hidden" />
          <th
            v-for="plan in plans"
            :key="plan.key"
            scope="col"
            class="border-b border-neutral-200 py-3 text-center font-medium whitespace-nowrap sm:py-4 lg:py-6"
          >
            <div class="text-sm leading-5 text-neutral-950 max-[360px]:text-[13px] sm:text-base lg:text-xl">
              {{ plan.label }}
            </div>
            <div
              v-if="plan.priceLabel"
              class="mt-1 text-[13px] leading-5 tabular-nums text-neutral-600 sm:text-sm lg:text-base"
            >
              {{ plan.priceLabel }}<span v-if="plan.key !== 'free'" class="max-lg:sr-only">{{ publicCopy('mo') }}</span>
            </div>
          </th>
        </tr>
      </thead>

      <tbody v-for="section in sections" :key="section.title" class="max-md:block">
        <tr class="max-md:block">
          <th
            colspan="5"
            scope="rowgroup"
            class="border-b border-neutral-200 pt-6 pb-3 text-left text-lg leading-6 font-semibold text-neutral-950 max-md:block md:pt-8 md:pb-4 md:text-xl md:font-medium"
          >
            {{ section.title }}
          </th>
        </tr>

        <tr
          v-for="row in section.rows"
          :id="row.id"
          :key="row.label"
          class="scroll-mt-48 max-md:grid max-md:grid-cols-4 max-md:items-center max-md:border-b max-md:border-neutral-100 max-md:py-3"
        >
          <th
            scope="row"
            class="col-span-full text-left text-pretty text-sm leading-5 font-medium text-neutral-700 max-md:pb-2 md:py-5 md:pr-6"
          >
            {{ row.label }}
          </th>
          <td
            v-for="(plan, index) in plans"
            :key="plan.key"
            class="text-center text-xs font-medium text-neutral-700 min-[360px]:text-[13px] sm:text-sm md:py-5"
          >
            <div class="flex items-center justify-center">
              <template v-if="row.values[index] === true">
                <span class="sr-only">{{ plan.label }} – {{ publicCopy('included') }}</span>
                <Icon class="size-5 text-emerald-600" name="heroicons:check-20-solid" />
              </template>

              <span v-else-if="!row.values[index]" class="text-neutral-300">—</span>

              <Icon
                v-else-if="row.values[index] === 'soon'"
                :title="publicCopy('comingSoon')"
                class="size-5 text-amber-500"
                name="heroicons:clock-20-solid"
              />

              <span v-else>{{ row.values[index] }}</span>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>

const { publicCopy, publicLocale, formatPublicUsd } = usePublicSite()

const props = defineProps({
  yearly: {
    type: Boolean,
    default: true,
  },
})

const { getPlanPrice, getTierDisplayName } = useBillingUpsell()

const formatPlanPrice = (plan) => {
  const price = getPlanPrice(plan, props.yearly)
  return price == null ? null : formatPublicUsd(price)
}

const plans = computed(() => [
  {
    key: "free",
    label: publicLocale.value !== "en" ? publicCopy('freePlanName') : getTierDisplayName("free"),
    priceLabel: formatPlanPrice("free"),
  },
  {
    key: "pro",
    label: getTierDisplayName("pro"),
    priceLabel: formatPlanPrice("pro"),
  },
  {
    key: "business",
    label: getTierDisplayName("business"),
    priceLabel: formatPlanPrice("business"),
  },
  {
    key: "enterprise",
    label: getTierDisplayName("enterprise"),
    priceLabel: formatPlanPrice("enterprise"),
  },
])

const sections = [
  {
    title: publicCopy('coreFormCapabilities'),
    rows: [
      {
        label: publicCopy('unlimitedFormsSubmissions'),
        values: [true, true, true, true],
      },
      {
        label: publicCopy('fileUploads'),
        values: [publicCopy('fileLimit10Mb'), publicCopy('fileLimit50Mb'), publicCopy('fileLimit1Gb'), publicCopy('configurable')],
      },
      {
        label: publicCopy('formLogicValidation'),
        values: [true, true, true, true],
      },
      {
        label: publicCopy('computedFieldsCalculations'),
        values: [true, true, true, true],
      },
      {
        label: publicCopy('preFillsUrlParams'),
        values: [true, true, true, true],
      },
    ],
  },
  {
    title: publicCopy('collaboration'),
    rows: [
      {
        label: publicCopy('inviteTeamMembers'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('workspaces'),
        values: ["1", publicCopy('unlimited'), publicCopy('unlimited'), publicCopy('unlimited')],
      },
    ],
  },
  {
    title: publicCopy('branding'),
    rows: [
      {
        label: publicCopy('removeBranding'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('customDomain'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('formCustomCodeOnCustomDomains'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('workspaceCustomCodeOnCustomDomains'),
        values: [false, false, true, true],
      },
      {
        label: publicCopy('customSeoLinkPreviewsFavicon'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('advancedBrandingCssFonts'),
        values: [false, false, true, true],
      },
      {
        label: publicCopy('whiteLabelHostingOption'),
        values: [false, false, false, true],
      },
    ],
  },
  {
    title: publicCopy('delivery'),
    rows: [
      {
        label: publicCopy('customSmtp'),
        values: [false, true, true, true],
      },
    ],
  },
  {
    title: publicCopy('securityAccessControl'),
    rows: [
      {
        id: "data-residency",
        label: publicCopy('hostedInFrance'),
        values: [true, true, true, true],
      },
      {
        label: publicCopy('securityPasswordIpExpiry'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('advancedSsoSamlLdap'),
        values: [false, false, false, true],
      },
    ],
  },
  {
    title: publicCopy('integrations'),
    rows: [
      {
        label: publicCopy('basicIntegrationsEmailWebhookZapierGoogleSheets'),
        values: [true, true, true, true],
      },
      {
        label: publicCopy('slackDiscordTelegramNotifications'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('advancedIntegrationsHubspotSalesforceAirtable'),
        values: [false, false, true, true],
      },
    ],
  },
  {
    title: publicCopy('dataInsights'),
    rows: [
      {
        label: publicCopy('analyticsDashboard'),
        values: [false, true, true, true],
      },
      {
        label: publicCopy('partialSubmissionsDraftSaving'),
        values: [false, false, true, true],
      },
    ],
  },
  {
    title: publicCopy('compliance'),
    rows: [
      {
        label: publicCopy('auditLogsCompliance'),
        values: [false, false, false, true],
      },
      {
        label: publicCopy('externalStorageS3Gcs'),
        values: [false, false, false, true],
      },
    ],
  },
  {
    title: publicCopy('supportServices'),
    rows: [
      {
        label: publicCopy('prioritySupport'),
        values: [false, false, true, publicCopy('sla')],
      },
      {
        label: publicCopy('slaOnboarding'),
        values: [false, false, false, true],
      },
    ],
  },
]
</script>
