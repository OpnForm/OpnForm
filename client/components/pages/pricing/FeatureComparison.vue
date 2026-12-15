<template>
  <div class="mx-auto max-w-266">
    <div class="text-center">
      <h2
        class="wrap-anywhere text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
      >
        {{ publicCopy('featureComparison') }}
      </h2>
      <p
        class="mt-4 text-base font-normal tracking-[-1.1%] leading-7 text-gray-600"
      >
        {{ publicCopy('compareTheFeaturesOfTheDifferentPlans') }}
      </p>
    </div>

    <p class="mt-4 text-center text-sm text-neutral-600">
      {{ publicCopy(yearly ? 'pricesBilledAnnually' : 'pricesBilledMonthly') }}
    </p>

    <div class="relative mt-12 sm:mt-16 overflow-x-auto">
      <div class="sticky top-0 z-20 bg-white">
        <table class="w-full min-w-[40rem] table-fixed border-collapse">
          <colgroup>
            <col class="w-[34%]">
            <col class="w-[16.5%]">
            <col class="w-[16.5%]">
            <col class="w-[16.5%]">
            <col class="w-[16.5%]">
          </colgroup>
          <thead>
            <tr class="border-b border-neutral-200">
              <th class="bg-white py-4 pr-6 text-left text-sm font-semibold text-gray-600 shadow-[0_1px_0_0_rgba(229,229,229,1)]">
                &nbsp;
              </th>
              <th
                v-for="(plan, planIndex) in plans"
                :key="planIndex"
                class="bg-white px-2 py-4 text-center shadow-[0_1px_0_0_rgba(229,229,229,1)] lg:p-6"
              >
                <div class="wrap-anywhere text-base leading-6 font-medium text-gray-950 lg:text-xl lg:leading-7">
                  {{ plan.label }}
                </div>
                <div
                  class="mt-0.5 wrap-anywhere text-sm leading-5 tracking-[-1.1%] font-medium text-gray-600 lg:text-base lg:leading-7"
                >
                  ({{ plan.priceLabel }})
                </div>
              </th>
            </tr>
          </thead>
        </table>
      </div>

      <table class="w-full min-w-[40rem] table-fixed border-collapse">
        <colgroup>
          <col class="w-[34%]">
          <col class="w-[16.5%]">
          <col class="w-[16.5%]">
          <col class="w-[16.5%]">
          <col class="w-[16.5%]">
        </colgroup>
        <tbody>
          <template v-for="section in sections" :key="section.title">
            <tr class="bg-white border-b border-neutral-200">
              <th
                colspan="5"
                class="pt-8 pb-4 pr-6 text-left text-xl leading-7 font-medium text-gray-950"
              >
                {{ section.title }}
              </th>
            </tr>

            <tr
              v-for="(row, rowIndex) in section.rows"
              :key="rowIndex"
              class="bg-white"
            >
              <th
                class="py-5 pr-6 text-left wrap-anywhere text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
              >
                {{ row.label }}
              </th>

              <td
                v-for="(plan, planIndex) in plans"
                :key="planIndex"
                class="px-2 py-5 text-center lg:px-6"
              >
                <div class="flex items-center justify-center gap-2">
                  <template v-if="row.values?.[planIndex] === true">
                    <Icon
                      class="w-5 h-5 text-emerald-600"
                      name="heroicons:check-20-solid"
                    />
                  </template>

                  <template
                    v-else-if="
                      row.values?.[planIndex] === false ||
                      row.values?.[planIndex] == null
                    "
                  >
                    <span class="text-sm font-medium text-gray-300">—</span>
                  </template>

                  <template v-else-if="row.values?.[planIndex] === 'soon'">
                    <Icon
                      :title="publicCopy('comingSoon')"
                      class="w-5 h-5 text-amber-500"
                      name="heroicons:clock-20-solid"
                    />
                  </template>

                  <template v-else>
                    <span class="wrap-anywhere text-sm font-medium text-gray-700">
                      {{ row.values?.[planIndex] }}
                    </span>
                  </template>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup>

const { publicCopy, publicLocale } = usePublicSite()

const props = defineProps({
  yearly: {
    type: Boolean,
    default: true,
  },
})

const { getPlanPrice, getTierDisplayName } = useBillingUpsell()

const formatPlanPrice = (plan) => {
  const price = getPlanPrice(plan, props.yearly)
  if (price == null) return null
  const amount = Math.round(price)
  return price === 0 ? publicCopy('zeroDollars') : publicCopy('compactMonthlyPrice', { amount })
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
        label: publicCopy('brandingRemoval'),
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
        label: publicCopy('whiteLabelHosting'),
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
