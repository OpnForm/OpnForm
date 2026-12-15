<template>
  <div class="wrap-anywhere">
    <section class="relative">
      <div class="py-14 sm:py-28 px-8 sm:px-12 relative z-2">
        <div class="max-w-3xl mx-auto text-center">
          <h1
            class="text-4xl sm:text-[56px] sm:leading-16 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('secureFormsForTeamsThatNeedControl') }}
          </h1>
          <p
            class="mt-4 text-lg sm:text-xl leading-7 tracking-[-1.5%] sm:leading-8 font-normal text-gray-600"
          >
            {{ publicCopy('createFormsSurveysAndInternalWorkflowsWithout') }}
          </p>

          <div
            class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-4"
          >
            <UButton
              :to="opnformConfig.links.book_onboarding"
              target="_blank"
              :label="publicCopy('bookADemo')"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              size="lg"
              class="pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
            />
            <UButton
              :to="opnformConfig.links.self_hosting"
              target="_blank"
              :label="publicCopy('exploreSelfHosting')"
              variant="outline"
              size="lg"
              class="px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
            />
          </div>

          <div class="mt-12 sm:mt-16">
            <div
              class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
            >
              {{ publicCopy('trustedByTeamsThatValueTransparencyFlexibility') }}
            </div>
            <div class="mt-6 flex items-center justify-center gap-12 flex-wrap">
              <div class="w-fit">
                <img
                  src="/img/pages/welcome/vanguard-1.png"
                  :alt="publicCopy('vanguardLogo')"
                  class="w-full"
                />
              </div>
              <div class="w-fit">
                <img
                  src="/img/pages/welcome/logo-berkeley-2.png"
                  :alt="publicCopy('ucBerkeleyLogo')"
                  class="w-full"
                />
              </div>
              <div class="w-fit">
                <img
                  src="/img/pages/welcome/UN_emblem_blue-2.png"
                  :alt="publicCopy('unitedNationsLogo')"
                  class="w-full"
                />
              </div>
              <div class="w-fit">
                <img
                  src="/img/pages/welcome/Frame-47.png"
                  :alt="publicCopy('americanRedCrossLogo')"
                  class="w-full"
                />
              </div>
              <div class="w-fit">
                <img
                  src="/img/pages/welcome/Zomato_Logo-2.png"
                  :alt="publicCopy('zomatoLogo')"
                  class="w-full"
                />
              </div>
            </div>
          </div>
        </div>

        <div class="mt-12 sm:mt-16 max-w-266 mx-auto">
          <div class="grid gap-4 sm:grid-cols-3">
            <div
              v-for="item in controlHighlights"
              :key="item.title"
              class="rounded-3xl bg-white border border-gray-200 p-6 shadow-sm"
            >
              <div
                class="h-12 w-12 rounded-[16px] flex items-center justify-center"
                :class="item.iconWrapClass"
              >
                <UIcon
                  :name="item.icon"
                  class="h-6 w-6"
                  :class="item.iconClass"
                />
              </div>
              <div
                class="mt-6 text-xl leading-7 tracking-[-0.6%] font-semibold text-gray-950"
              >
                {{ item.title }}
              </div>
              <p
                class="mt-3 text-sm leading-6 tracking-[-0.6%] font-medium text-gray-600"
              >
                {{ item.description }}
              </p>
            </div>
          </div>
        </div>
      </div>
      <div
        class="pointer-events-none w-full h-full bg-linear-to-b from-white from-35% via-blue-50 via-60% to-white to-85% absolute inset-0"
      ></div>
    </section>

    <section class="py-14 sm:py-28 px-8 sm:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-lg mx-auto text-center">
          <div
            class="text-base leading-7 tracking-[-1.1%] font-medium text-blue-600"
          >
            {{ publicCopy('securityCompliance') }}
          </div>

          <h2
            class="my-4 text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('yourData') }}
            <br />
            {{ publicCopy('yourInfrastructure') }}
            <br />
            {{ publicCopy('yourRules') }}
          </h2>

          <p
            class="text-base leading-7 tracking-[-1.1%] font-normal text-gray-600"
          >
            {{ publicCopy('chooseHowAndWhereYouHostYour') }}
          </p>
        </div>

        <div
          class="my-12 sm:my-16 flex flex-wrap items-center justify-center gap-4"
        >
          <div
            class="inline-flex items-center gap-2 rounded-full bg-white pl-1.5 pr-4 py-1.5 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950 shadow-sm border border-gray-200"
          >
            <span
              class="h-8 w-8 rounded-full bg-purple-50 flex items-center justify-center"
            >
              <UIcon
                name="i-heroicons-lock-closed"
                class="h-5.5 w-5.5 text-purple-600"
              />
            </span>
            <span>{{ publicCopy('singleSignOnSsoSaml') }}</span>
          </div>

          <div
            class="inline-flex items-center gap-2 rounded-full bg-white pl-1.5 pr-4 py-1.5 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950 shadow-sm border border-gray-200"
          >
            <span
              class="h-8 w-8 rounded-full bg-red-50 flex items-center justify-center"
            >
              <UIcon
                name="i-heroicons-shield-check"
                class="h-5.5 w-5.5 text-red-600"
              />
            </span>
            <span>{{ publicCopy('gdpr') }}</span>
          </div>

          <div
            class="inline-flex items-center gap-2 rounded-full bg-white pl-1.5 pr-4 py-1.5 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950 shadow-sm border border-gray-200"
          >
            <span
              class="h-8 w-8 rounded-full bg-blue-50 flex items-center justify-center"
            >
              <UIcon
                name="i-heroicons-globe-europe-africa"
                class="h-5.5 w-5.5 text-blue-500"
              />
            </span>
            <span>{{ publicCopy('hostedInFrance') }}</span>
          </div>
        </div>

        <div class="grid gap-6 grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
          <div
            v-for="item in securityFeatures"
            :key="item.title"
            class="rounded-3xl bg-gray-50 border border-gray-200 p-8"
          >
            <div
              class="h-16 w-16 rounded-[20px] bg-white shadow-sm flex items-center justify-center"
            >
              <UIcon :name="item.icon" class="h-8 w-8 text-blue-600" />
            </div>

            <div class="mt-8 text-xl leading-7 font-medium text-gray-950">
              {{ item.title }}
            </div>
            <div
              class="mt-4 text-base tracking-[-1.1%] font-medium leading-7 text-gray-600"
            >
              {{ item.description }}
            </div>
          </div>
        </div>

        <div class="mt-12 sm:mt-16 flex justify-center">
          <UButton
            :to="opnformConfig.links.tech_docs"
            target="_blank"
            variant="outline"
            :label="publicCopy('learnAboutOpnformSecurity')"
            trailing-icon="i-heroicons-arrow-right-20-solid"
            size="lg"
            class="px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
          />
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-8 sm:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <div
            class="text-base leading-7 tracking-[-1.1%] font-medium text-blue-600"
          >
            {{ publicCopy('deploymentOptions') }}
          </div>

          <h2
            class="my-4 text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('chooseWhereYour') }}
            <br class="hidden sm:block" />
            {{ publicCopy('formDataLives') }}
          </h2>

          <p
            class="text-base leading-7 tracking-[-1.1%] font-normal text-gray-600"
          >
            {{ publicCopy('startWithManagedCloudKeepHostedData') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-6 lg:grid-cols-3">
          <div
            v-for="option in deploymentOptions"
            :key="option.title"
            class="rounded-3xl bg-gray-50 border border-gray-200 p-8 shadow-sm"
          >
            <div
              class="h-16 w-16 rounded-[20px] bg-white shadow-sm flex items-center justify-center"
            >
              <UIcon :name="option.icon" class="h-8 w-8 text-blue-600" />
            </div>
            <h3
              class="mt-8 text-xl leading-7 tracking-[-0.6%] font-semibold text-gray-950"
            >
              {{ option.title }}
            </h3>
            <p
              class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
            >
              {{ option.description }}
            </p>
            <ul
              class="mt-6 space-y-3 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
            >
              <li
                v-for="feature in option.features"
                :key="feature"
                class="flex items-center gap-2.5"
              >
                <UIcon
                  name="i-heroicons-check-20-solid"
                  class="h-5 w-5 shrink-0 text-emerald-600"
                />
                <span>{{ feature }}</span>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </section>

    <section class="py-14 sm:py-28 px-8 sm:px-12 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="text-center">
          <div
            class="text-base leading-7 tracking-[-1.1%] font-medium text-blue-600"
          >
            {{ publicCopy('featuresForEnterpriseTeams') }}
          </div>

          <h2
            class="my-4 text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('formsBusinessTeamsCanUse') }}
            <br class="hidden sm:block" />
            {{ publicCopy('withControlsItCanTrust') }}
          </h2>

          <p
            class="max-w-lg mx-auto text-base leading-7 tracking-[-1.1%] font-normal text-gray-600"
          >
            {{ publicCopy('buildAutomateAndIntegrateSecureFormsAcross') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="item in enterpriseFeatures"
            :key="item.title"
            class="overflow-hidden relative rounded-3xl border border-gray-200 bg-gray-50 p-8 flex flex-col justify-between"
          >
            <div>
              <div
                class="text-xl leading-7 tracking-[-0.6%] font-semibold text-gray-950"
              >
                {{ item.title }}
              </div>
              <div
                class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
              >
                {{ item.description }}
              </div>
            </div>
            <div class="mt-4 -mx-8 -mb-8">
              <img
                loading="lazy"
                :src="item.imageSrc"
                :alt="item.title"
                class="w-full max-w-84.5 mx-auto rounded-t-xl object-cover" />
            </div>
            <div
              class="absolute bottom-0 left-0 right-0 min-h-1/6 bg-linear-to-b from-transparent to-[#F8FAFC]"
            ></div>
          </div>
        </div>

        <div class="mt-12 sm:mt-16 flex justify-center">
          <UButton
            :to="publicPath({ name: 'index', hash: '#features' })"
            variant="outline"
            :label="publicCopy('exploreAllFeatures')"
            trailing-icon="i-heroicons-arrow-right-20-solid"
            size="lg"
            class="px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
          />
        </div>
      </div>
    </section>

    <section class="px-8 sm:px-12 py-12 sm:py-28 bg-white">
      <div class="max-w-266 mx-auto">
        <div
          class="grid grid-cols-1 lg:grid-cols-12 lg:gap-12 items-center gap-10"
        >
          <div class="lg:col-span-7">
            <h2
              class="text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
            >
              {{ publicCopy('vipSupportAnd') }}
              <br />
              {{ publicCopy('accountManagement') }}
            </h2>
            <p
              class="mt-4 text-base leading-7 tracking-[-1.1%] font-normal text-gray-600"
            >
              {{ publicCopy('getDirectAccessToDedicatedExpertsWho') }}
            </p>
          </div>
          <div
            class="lg:col-span-5 w-full max-w-fit mx-auto lg:max-w-none rounded-3xl border border-gray-200 bg-gray-50 px-8 pt-8 pb-4"
          >
            <div
              v-for="badge in vipSupportBadges"
              :key="badge.label"
              class="flex mb-4 max-w-fit sm:w-auto items-center gap-3 rounded-full border border-gray-200 bg-white pl-1.5 pr-4 py-1.5 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-800 shadow-sm"
            >
              <span
                class="h-8 w-8 rounded-full flex items-center justify-center shrink-0"
                :class="badge.badgeBg"
              >
                <UIcon
                  :name="badge.icon"
                  class="h-4 w-4"
                  :class="badge.iconColor"
                />
              </span>
              <span>{{ badge.label }}</span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="bg-white">
      <div class="px-8 lg:px-12">
        <div
          class="mx-auto w-full max-w-336 rounded-4xl bg-gray-950 shadow-2xl overflow-hidden py-8 sm:py-10 lg:py-14 xl:py-24 px-5 sm:px-8 md:px-10 lg:px-14 xl:px-35"
        >
          <div class="text-center">
            <div
              class="text-blue-400 text-base tracking-[-1.1%] font-medium leading-7"
            >
              {{ publicCopy('integrations') }}
            </div>
            <h3
              class="my-4 wrap-anywhere text-3xl leading-tight sm:text-5xl sm:leading-14 font-semibold text-white tracking-[-1%]"
            >
              {{ publicCopy('worksWithYourStack') }}
            </h3>
            <p
              class="text-base tracking-[-1.1%] font-medium leading-7 text-gray-400"
            >
              {{ publicCopy('opnformFitsIntoYourWorkflowConnectTo') }}
            </p>
          </div>
          <div class="mt-12 sm:mt-16 flex justify-center">
            <div
              class="grid w-full max-w-86 grid-cols-5 gap-2 sm:max-w-126 sm:gap-4 md:max-w-166"
            >
              <div
                v-for="app in integrationApps"
                :key="app.icon"
                class="aspect-square rounded-xl sm:rounded-2xl bg-gray-800 flex items-center justify-center"
              >
                <UIcon
                  :name="app.icon"
                  class="size-5 sm:size-12 md:size-14"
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
              :ui="{ label: 'whitespace-normal wrap-anywhere' }"
              class="max-w-full pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
            />
          </div>
        </div>
      </div>
    </section>

    <section class="px-8 sm:px-12 py-14 sm:py-28 bg-white">
      <div class="max-w-266 mx-auto">
        <div class="max-w-2xl mx-auto text-center">
          <div
            class="text-base leading-7 tracking-[-1.1%] font-medium text-blue-600"
          >
            {{ publicCopy('whyEnterprise') }}
          </div>
          <h2
            class="my-4 text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('controlWithoutSlowing') }}
            <br class="hidden sm:block" />
            {{ publicCopy('teamsDown') }}
          </h2>
          <p
            class="text-base leading-7 tracking-[-1.1%] font-normal text-gray-600"
          >
            {{ publicCopy('keepTheBuilderSimpleForEveryTeam') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="item in enterpriseProofBlocks"
            :key="item.title"
            class="rounded-3xl bg-gray-50 border border-gray-200 p-8 shadow-sm"
          >
            <div
              class="h-12 w-12 rounded-[16px] bg-white shadow-sm flex items-center justify-center"
            >
              <UIcon :name="item.icon" class="h-6 w-6 text-blue-600" />
            </div>
            <h3
              class="mt-6 text-xl leading-7 tracking-[-0.6%] font-semibold text-gray-950"
            >
              {{ item.title }}
            </h3>
            <p
              class="mt-3 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
            >
              {{ item.description }}
            </p>
          </div>
        </div>
      </div>
    </section>

    <FaqSection
      :faqs="enterpriseFaqs"
      :title="publicCopy('enterpriseFaqTitle')"
      :description="publicCopy('clearAnswersForTeamsEvaluatingOpnformFor')"
      id-prefix="enterprise-faq-answer"
      @contact="contactUs"
    />

    <section class="bg-white px-8 lg:px-12 pb-14 sm:pb-28">
      <div
        class="mx-auto w-full max-w-336 rounded-4xl bg-gray-950 shadow-2xl overflow-hidden py-8 sm:py-10 lg:py-14 px-5 sm:px-8 md:px-10 lg:px-14"
      >
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-center">
          <div class="lg:col-span-7">
            <div
              class="text-blue-400 text-base tracking-[-1.1%] font-medium leading-7"
            >
              Enterprise
            </div>
            <h2
              class="mt-4 wrap-anywhere text-3xl sm:text-5xl sm:leading-14 font-semibold text-white tracking-[-1%]"
            >
              {{ publicCopy('bringSecureFormsToEveryTeam') }}
            </h2>
            <p
              class="mt-4 max-w-2xl text-base sm:text-lg leading-7 tracking-[-1.1%] font-normal text-gray-400"
            >
              {{ publicCopy('talkWithUsAboutSsoDataResidency') }}
            </p>
          </div>

          <div class="lg:col-span-5">
            <div class="flex flex-wrap gap-4 lg:justify-end">
              <UButton
                :to="opnformConfig.links.book_onboarding"
                target="_blank"
                :label="publicCopy('bookADemo')"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
                size="lg"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
              />
              <UButton
                :to="opnformConfig.links.self_hosting"
                target="_blank"
                :label="publicCopy('exploreSelfHosting')"
                variant="outline"
                color="neutral"
                size="lg"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium bg-white text-gray-950 hover:bg-white/95"
              />
            </div>

            <div
              class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-300 lg:justify-end"
            >
              <span
                v-for="item in finalCtaProofs"
                :key="item"
                class="inline-flex items-center gap-2"
              >
                <UIcon
                  name="i-heroicons-check-20-solid"
                  class="h-5 w-5 text-emerald-400"
                />
                {{ item }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <OpenFormFooter :show-cta="false" />
  </div>
</template>

<script setup>
import FaqSection from "~/components/pages/FaqSection.vue"
import opnformConfig from "~/opnform.config.js"

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  layout: "default",
})

useOpnSeoMeta({
  title: publicCopy('secureFormBuilderForTeamsAndEnterprises'),
      description:
    publicCopy('buildSecureFormsSurveysAndWorkflowsWith'),
})

const controlHighlights = [
  {
    icon: "i-heroicons-lock-closed",
    iconWrapClass: "bg-violet-50",
    iconClass: "text-violet-600",
    title: publicCopy('accessControl'),
    description: publicCopy('manageSsoRolesPermissionsAndAuditVisibility'),
  },
  {
    icon: "i-heroicons-server-stack",
    iconWrapClass: "bg-blue-50",
    iconClass: "text-blue-600",
    title: publicCopy('dataOwnership'),
    description: publicCopy('chooseCloudHostingInFranceOrSelf'),
  },
  {
    icon: "i-heroicons-arrows-right-left",
    iconWrapClass: "bg-emerald-50",
    iconClass: "text-emerald-600",
    title: publicCopy('teamWorkflows'),
    description: publicCopy('automateFormsSurveysApprovalsAndIntegrations'),
  },
]

const securityFeatures = [
  {
    icon: "i-heroicons-check-badge",
    title: publicCopy('granularAccessControl'),
    description:
      publicCopy('assignRolesAndPermissionsAcrossTeamsProjects'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('franceDataResidency'),
    description:
      publicCopy('keepHostedFormDataInFranceOr'),
  },
  {
    icon: "i-heroicons-lock-closed",
    title: publicCopy('encryptionAtRestInTransit'),
    description: publicCopy('everySubmissionIsSecurelyStoredAndTransmitted'),
  },
  {
    icon: "i-heroicons-document-text",
    title: publicCopy('auditLogsSecuritySlas'),
    description: publicCopy('getVisibilityAndAccountabilityAtEveryStep'),
  },
]

const deploymentOptions = [
  {
    icon: "i-heroicons-cloud",
    title: publicCopy('managedCloud'),
    description:
      publicCopy('letOpnformHandleHostingUpdatesMonitoringAnd'),
    features: [publicCopy('fastestSetup'), publicCopy('managedUpdates'), publicCopy('liveChatSupport')],
  },
  {
    icon: "i-heroicons-globe-europe-africa",
    title: publicCopy('franceHosting'),
    description:
      publicCopy('keepHostedFormDataInFranceWhile'),
    features: [publicCopy('hostedInFrance'), publicCopy('gdprFriendlyArchitecture'), publicCopy('noInfrastructureWork')],
  },
  {
    icon: "i-heroicons-server-stack",
    title: publicCopy('selfHostedOnPremise'),
    description:
      publicCopy('runOpnformOnYourOwnInfrastructureWhen'),
    features: [publicCopy('fullInfrastructureControl'), publicCopy('customBuilds'), publicCopy('selfHostingSupport')],
  },
]

const enterpriseFeatures = [
  {
    title: publicCopy('payments'),
    description:
      publicCopy('collectPaymentsSecurelyWithStripeOrPaypal'),
    imageSrc: "/img/pages/enterprise/enterprise-1.png",
  },
  {
    title: publicCopy('automations'),
    description:
      publicCopy('connectOpnformToYourExistingToolsSend'),
    imageSrc: "/img/pages/enterprise/enterprise-2.png",
  },
  {
    title: publicCopy('eSignatures'),
    description:
      publicCopy('captureLegallyBindingSignaturesDirectlyWithinYour'),
    imageSrc: "/img/pages/enterprise/enterprise-3.png",
  },
  {
    title: publicCopy('collaboration'),
    description:
      publicCopy('inviteYourEntireTeamManagePermissionsAnd'),
    imageSrc: "/img/pages/enterprise/enterprise-4.png",
  },
  {
    title: publicCopy('customBrandingThemes'),
    description: publicCopy('fullyWhiteLabelYourFormsToMatch'),
    imageSrc: "/img/pages/enterprise/enterprise-5.png",
  },
  {
    title: publicCopy('flexibleDeployment'),
    description:
      publicCopy('useOpnformCloudForSimplicityOrSelf'),
    imageSrc: "/img/pages/enterprise/enterprise-6.png",
  },
]

const vipSupportBadges = [
  {
    icon: "i-heroicons-lock-closed",
    label: publicCopy('migrationAssistance'),
    badgeBg: "bg-violet-50",
    iconColor: "text-violet-600",
  },
  {
    icon: "i-heroicons-wrench-screwdriver",
    label: publicCopy('selfHostingTechnicalSupport'),
    badgeBg: "bg-orange-50",
    iconColor: "text-orange-600",
  },
  {
    icon: "i-heroicons-user-circle",
    label: publicCopy('dedicatedCustomerSuccessManager'),
    badgeBg: "bg-blue-50",
    iconColor: "text-blue-600",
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

const enterpriseProofBlocks = [
  {
    icon: "i-heroicons-arrows-pointing-out",
    title: publicCopy('noResponseCaps'),
    description:
      publicCopy('collectUnlimitedSubmissionsWithoutTurningEverySuccessful'),
  },
  {
    icon: "i-heroicons-code-bracket-square",
    title: publicCopy('openSourceAndAuditable'),
    description:
      publicCopy('reviewTheProductInspectTheCodeAnd'),
  },
  {
    icon: "i-heroicons-lock-closed",
    title: publicCopy('ssoAndPermissions'),
    description:
      publicCopy('useEnterpriseIdentityControlsAndWorkspaceRoles'),
  },
  {
    icon: "i-heroicons-circle-stack",
    title: publicCopy('ownYourDataPath'),
    description:
      publicCopy('chooseManagedCloudHostingInFranceOr'),
  },
  {
    icon: "i-heroicons-paint-brush",
    title: publicCopy('brandControl'),
    description:
      publicCopy('useCustomDomainsBrandingRemovalWhiteLabeling'),
  },
  {
    icon: "i-heroicons-user-circle",
    title: publicCopy('migrationSupport'),
    description:
      publicCopy('getHelpWithDeploymentMigrationAndSelf'),
  },
]

const enterpriseFaqs = [
  {
    question: publicCopy('canOpnformBeSelfHosted'),
    answer:
      publicCopy('yesOpnformCanBeDeployedOnYour'),
  },
  {
    question: publicCopy('doesOpnformSupportSso'),
    answer:
      publicCopy('yesOpnformSupportsSsoOptionsSuchAs'),
  },
  {
    question: publicCopy('whereIsFormDataHosted'),
    answer:
      publicCopy('hostedOpnformDataIsStoredInFrance'),
  },
  {
    question: publicCopy('canTeamsManageRolesAndPermissions'),
    answer:
      publicCopy('yesEnterpriseIsDesignedForMultiUser'),
  },
  {
    question: publicCopy('whatSupportIsIncludedWithEnterprise'),
    answer:
      publicCopy('enterpriseIncludesPrioritySupportForRolloutMigration'),
  },
]

useJsonLd("enterprise-schema", buildSchemaGraph([
  buildWebPageSchema({
    name: "Secure Form Builder for Teams and Enterprises",
    description:
      "Build secure forms, surveys, and workflows with OpnForm Enterprise. Manage access, automate data collection, and choose cloud, France hosting, or self-hosted deployment.",
    path: "/enterprise",
  }),
  buildBreadcrumbSchema([
    { name: "Home", path: "/" },
    { name: "Enterprise", path: "/enterprise" },
  ]),
  buildFaqSchema(enterpriseFaqs),
]))

const finalCtaProofs = [publicCopy('ssoSaml'), publicCopy('franceHosting9e6672'), publicCopy('selfHostingSupport')]

const contactUs = () => {
  useCrisp().openAndShowChat()
}
</script>
