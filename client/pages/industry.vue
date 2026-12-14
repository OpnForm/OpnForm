<template>
  <div class="wrap-anywhere">
    <section class="bg-white relative">
      <div class="px-8 lg:px-12 py-14 sm:py-28 relative z-2">
        <div class="max-w-266 mx-auto">
          <div class="max-w-3xl mx-auto text-center">
            <div class="flex items-center justify-center gap-4">
              <div
                class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
              >
                {{ publicCopy('495TrustedBy10000') }}
              </div>
            </div>

            <h1
              class="mt-8 text-4xl sm:text-[56px] sm:leading-16 tracking-[-1%] font-semibold text-gray-950 lg:px-1"
            >
              {{ publicCopy('transformFinancial') }}
              <!-- <br class="hidden sm:block" /> -->
              {{ publicCopy('operationsWithPowerful') }}
              <!-- <br class="hidden sm:block" /> -->
              {{ publicCopy('andSecureForms') }}
            </h1>

            <p
              class="mt-4 text-lg sm:text-xl leading-7 tracking-[-1.5%] sm:leading-8 font-normal text-gray-600"
            >
              {{ publicCopy('streamlineClientOnboardingComplianceChecksAndData') }}
            </p>
          </div>

          <div class="mt-12 sm:mt-16 relative">
            <h2
              class="text-center text-xl leading-7 tracking-[-0.6%] font-semibold text-gray-950"
            >
              {{ publicCopy('keyFeaturesForFinancialInstitutions') }}
            </h2>
            <div
              class="mt-6 flex flex-wrap justify-center flex-col md:flex-row px-1 gap-4"
            >
              <div
                v-for="feature in keyFeatures"
                :key="feature.label"
                class="flex items-center gap-2.5 mx-auto md:mx-0 w-fit max-w-full rounded-full bg-white border border-neutral-200/80 py-1.5 pl-1.5 pr-4 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950 shadow-sm"
              >
                <div
                  class="h-8 w-8 shrink-0 rounded-full flex items-center justify-center"
                  :class="feature.iconWrapClass"
                >
                  <UIcon
                    :name="feature.icon"
                    class="h-4 w-4"
                    :class="feature.iconClass"
                  />
                </div>
                <span>
                  {{ feature.label }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div
        class="w-full h-full bg-linear-to-b from-white from-55% via-blue-50 via-75% to-white to-95% absolute inset-0"
      ></div>
    </section>

    <section class="px-8 lg:px-12 py-14 sm:py28 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-lg mx-auto text-center">
          <h2
            class="text-3xl sm:text-5xl sm:leading-14 font-semibold text-gray-950 tracking-[-1%]"
          >
            {{ publicCopy('howFinancialTeams') }}
            <br class="hidden sm:block" />
            {{ publicCopy('useOpnform') }}
          </h2>
          <p
            class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
          >
            {{ publicCopy('chooseHowAndWhereYouHostYour307fb5') }}
          </p>
        </div>

        <div
          class="mt-12 sm:mt-16 grid gap-6 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3"
        >
          <div
            v-for="useCase in financialUseCases"
            :key="useCase.title"
            class="rounded-[24px] border border-gray-200 bg-gray-50 p-8"
          >
            <div
              class="h-16 w-16 rounded-[20px] flex items-center justify-center bg-white shadow-xs"
            >
              <UIcon :name="useCase.icon" class="h-8 w-8 text-blue-600" />
            </div>

            <h3 class="mt-8 text-xl leading-7 font-medium text-gray-950">
              {{ useCase.title }}
            </h3>
            <p
              class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
            >
              {{ useCase.description }}
            </p>
          </div>
        </div>
      </div>
    </section>

    <section class="px-8 lg:px-12 py-14 sm:py-28 bg-white">
      <TemplatesSlider class="max-w-266 mx-auto" />
    </section>

    <section class="bg-white">
      <div class="px-8 lg:px-12">
        <div
          class="mx-auto w-full max-w-336 rounded-4xl bg-gray-950 shadow-2xl overflow-hidden py-8 sm:py-10 lg:py-14 xl:py-24 px-8 md:px-10 lg:px-14 xl:px-35"
        >
          <div class="text-center max-w-3xl mx-auto">
            <div
              class="text-blue-400 text-base tracking-[-1.1%] font-medium leading-7"
            >
              {{ publicCopy('integrations') }}
            </div>
            <h3
              class="my-4 text-4xl sm:text-5xl font-semibold text-white tracking-[-1%] leading-14"
            >
              {{ publicCopy('connectOpnformWithTheToolsYourTeam') }}
            </h3>
            <p
              class="text-base tracking-[-1.1%] font-medium leading-7 text-gray-400"
            >
              {{ publicCopy('opnformFitsIntoYourWorkflowConnectTo') }}
            </p>
          </div>
          <div class="mt-12 sm:mt-16 flex justify-center">
            <div
              class="grid grid-cols-5 sm:grid-cols-5 gap-4 justify-center items-center"
            >
              <div
                v-for="app in integrationApps"
                :key="app.icon"
                class="h-14 sm:h-22 md:h-30 w-14 sm:w-22 md:w-30 rounded-2xl bg-gray-800 flex items-center justify-center"
              >
                <UIcon
                  :name="app.icon"
                  class="h-9 sm:h-12 md:h-14 w-9 sm:w-12 md:w-14"
                  :class="app.iconClass"
                />
              </div>
            </div>
          </div>
          <div class="mt-12 sm:mt-16 flex justify-center">
            <UButton
              :to="publicPath({ name: 'integrations' })"
              :label="publicCopy('exploreAllIntegrations')"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              class="pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
            />
          </div>
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-8 lg:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-157.25 mx-auto text-center">
          <h2
            class="text-3xl sm:text-5xl sm:leading-14 font-semibold text-gray-950 tracking-[-1%]"
          >
            {{ publicCopy('howOpnformImproves') }}
            <br />
            {{ publicCopy('financialProcesses') }}
          </h2>
          <p
            class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
          >
            {{ publicCopy('chooseHowAndWhereYouHostYoure5a90b') }}
            <br />
            {{ publicCopy('gradeSecurity') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-6 md:grid-cols-2">
          <div
            v-for="item in financialImprovements"
            :key="item.title"
            class="rounded-3xl border border-gray-200 bg-gray-50 p-8"
          >
            <div class="flex items-start gap-8">
              <div
                class="h-12 w-12 rounded-[12px] flex items-center justify-center bg-white shadow-xs shrink-0"
              >
                <UIcon :name="item.icon" class="h-6 w-6 text-blue-500" />
              </div>

              <div>
                <h3 class="text-xl leading-7 font-medium text-gray-950">
                  {{ item.title }}
                </h3>
                <p
                  class="mt-4 text-base font-medium text-gray-600 leading-7 tracking-[-1.1%]"
                >
                  {{ item.description }}
                </p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <OpenFormFooter />
  </div>
</template>

<script setup>
import TemplatesSlider from "~/components/pages/welcome/TemplatesSlider.vue"

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  layout: "default",
})

useOpnSeoMeta({
  title: publicCopy('industry'),
  description:
    publicCopy('transformFinancialOperationsWithPowerfulAndSecure'),
})

const financialUseCases = [
  {
    title: publicCopy('clientOnboarding'),
    description:
      publicCopy('createDigitalIntakeFormsToCollectKyc'),
    icon: "i-heroicons-identification",
  },
  {
    title: publicCopy('complianceAndAuditRequests'),
    description:
      publicCopy('buildInternalFormsToTrackApprovalsRisk'),
    icon: "i-heroicons-clipboard-document-check",
  },
  {
    title: publicCopy('loanApplications'),
    description:
      publicCopy('gatherBorrowerInformationAndDocumentationWithoutManual'),
    icon: "i-heroicons-banknotes",
  },
  {
    title: publicCopy('expenseAndReimbursementSubmissions'),
    description:
      publicCopy('simplifyFinancialWorkflowsWithAutomatedRoutingAnd'),
    icon: "i-heroicons-receipt-refund",
  },
  {
    title: publicCopy('customerFeedbackSurveys'),
    description:
      publicCopy('collectNpsSatisfactionOrPostServiceInsights'),
    icon: "i-heroicons-chat-bubble-left-right",
  },
]

const financialImprovements = [
  {
    title: publicCopy('reducesOperationalOverhead'),
    description:
      publicCopy('replaceManualPaperworkAndEmailChainsWith'),
    icon: "i-heroicons-document-duplicate",
  },
  {
    title: publicCopy('ensuresCompliance'),
    description:
      publicCopy('keepSensitiveDataWithinYourControlSelf'),
    icon: "i-heroicons-shield-check",
  },
  {
    title: publicCopy('acceleratesTurnaroundTimes'),
    description:
      publicCopy('automateApprovalsAndInstantlyRouteFormSubmissions'),
    icon: "i-heroicons-bolt",
  },
  {
    title: publicCopy('improvesDataAccuracy'),
    description:
      publicCopy('validateInputsStandardizeFormatsAndIntegrateDirectly'),
    icon: "i-heroicons-check-badge",
  },
  {
    title: publicCopy('enhancesClientExperience'),
    description:
      publicCopy('provideAProfessionalBrandedExperienceThatBuilds'),
    icon: "i-heroicons-sparkles",
  },
]

const keyFeatures = [
  {
    label: publicCopy('advancedPermissionsAndAccessRules'),
    icon: "i-heroicons-check-badge",
    iconWrapClass: "bg-blue-50 ring-1 ring-blue-100",
    iconClass: "text-blue-600",
  },
  {
    label: publicCopy('customFormLogicAndConditionalWorkflows'),
    icon: "i-heroicons-arrows-right-left",
    iconWrapClass: "bg-red-50 ring-1 ring-red-100",
    iconClass: "text-red-600",
  },
  {
    label: publicCopy('encryptedDataStorageAndSslByDefault'),
    icon: "i-heroicons-lock-closed",
    iconWrapClass: "bg-pink-50 ring-1 ring-pink-100",
    iconClass: "text-pink-600",
  },
  {
    label: publicCopy('auditTrailsAndSubmissionTracking'),
    icon: "i-heroicons-clipboard-document-check",
    iconWrapClass: "bg-violet-50 ring-1 ring-violet-100",
    iconClass: "text-violet-600",
  },
  {
    label: publicCopy('apiWebhookIntegrationsForAutomation'),
    icon: "i-heroicons-command-line",
    iconWrapClass: "bg-sky-50 ring-1 ring-sky-100",
    iconClass: "text-sky-600",
  },
  {
    label: publicCopy('customBrandingAndWhiteLabeling'),
    icon: "i-heroicons-swatch",
    iconWrapClass: "bg-orange-50 ring-1 ring-orange-100",
    iconClass: "text-orange-600",
  },
  {
    label: publicCopy('optionToSelfHostForFullData'),
    icon: "i-heroicons-server-stack",
    iconWrapClass: "bg-fuchsia-50 ring-1 ring-fuchsia-100",
    iconClass: "text-fuchsia-600",
  },
]

const integrationApps = [
  { icon: "i-simple-icons-zendesk", iconClass: "text-[#ffffff]" },
  { icon: "heroicons:envelope-20-solid", iconClass: "text-[#3B82F6]" },
  { icon: "ic:baseline-discord", iconClass: "text-[#5865F2]" },
  { icon: "mdi:telegram", iconClass: "text-[#27A7E7]" },
  { icon: "material-symbols:webhook", iconClass: "text-[#0061FF]" },

  { icon: "i-simple-icons-zapier", iconClass: "text-[#FF4A00]" },
  { icon: "simple-icons:n8n", iconClass: "text-[#EA4B71]" },
  { icon: "opnform:activepieces", iconClass: "text-[#6366F1]" },
  { icon: "mdi:google-spreadsheet", iconClass: "text-[#34A853]" },
  { icon: "i-simple-icons-zoom", iconClass: "text-[#2D8CFF]" },

  // { icon: "i-simple-icons-linear", iconClass: "text-[#5E6AD2]" },
  // { icon: "i-simple-icons-evernote", iconClass: "text-[#00A82D]" },
  // { icon: "i-simple-icons-notion", iconClass: "text-white" },
  // { icon: "i-simple-icons-airtable", iconClass: "text-[#18BFFF]" },
  // { icon: "i-simple-icons-meta", iconClass: "text-[#0668E1]" },
]
</script>
