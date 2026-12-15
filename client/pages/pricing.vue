<template>
  <div>
    <section class="bg-white">
      <div class="relative">
        <div class="px-8 lg:px-12 py-14 sm:py-28 text-center relative z-2">
          <h1
            class="text-4xl sm:text-[56px] sm:leading-16 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('simplePricing') }}
            <br class="hidden sm:block" />
            {{ publicCopy('basedOnYourNeeds') }}
          </h1>
          <p
            class="text-lg sm:text-xl leading-7 tracking-[-1.5%] sm:leading-8 font-normal text-gray-600"
          >
            {{ publicCopy('noLockedInContractsUpgradeOrCancel') }}
          </p>
        </div>
        <div
          class="pointer-events-none w-full h-full bg-linear-to-b from-white from-20% via-blue-50 via-50% to-white to-80% absolute inset-0"
        ></div>
      </div>
      <div class="px-8 lg:px-12">
        <div class="flex justify-center">
          <MonthlyYearlySelector v-model="pricingIsYearly" />
        </div>

        <div
          class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mt-6 max-w-266 mx-auto [&_li>.iconify]:shrink-0"
        >
          <!-- Free -->
          <div
            class="p-6 sm:p-8 bg-white border shadow-sm rounded-3xl border-gray-200"
          >
            <div class="flex items-center gap-4">
              <span class="inline-flex items-center justify-center w-5 h-5">
                <Icon
                  class="w-3.75 h-[17.76px] text-blue-500"
                  name="heroicons:bolt-20-solid"
                />
              </span>
              <h3 class="text-xl leading-7 font-medium text-gray-950">{{ publicCopy('free') }}</h3>
            </div>

            <p
              class="mt-4 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600"
            >
              {{ publicCopy('startCollectingUnlimitedResponsesWithNoFriction') }}
            </p>

            <div class="mt-6">
              <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span
                  class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                  >{{ publicCopy('zeroDollars') }}</span
                >
              </p>
            </div>

            <div class="mt-6 flex justify-center sm:block sm:justify-normal">
              <UButton
                v-if="!authenticated"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full sm:w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
                variant="outline"
                :to="publicPath({ name: 'register' })"
                :label="publicCopy('getStartedFree')"
                color="neutral"
              />
              <UButton
                v-else
                color="neutral"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full sm:w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
                :to="{ name: 'home' }"
                :label="publicCopy('goToApp')"
              />
            </div>

            <div class="mt-6">
              <p
                class="text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950"
              >
                {{ publicCopy('includes') }}
              </p>
              <ul
                class="mt-4 space-y-4 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
              >
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('unlimitedFormsSubmissions') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('fileUploadsBasicQuota') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('formLogicValidation') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('computedFieldsCalculations') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('preFillsUrlParameters') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('1WorkspaceOnly') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('brandingRequired') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('communitySupport') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('apiAccess') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('basicIntegrationsWebhooks') }}
                </li>
              </ul>
            </div>
          </div>

          <!-- Pro -->
          <div
            class="relative p-6 sm:p-8 bg-white border-2 shadow-sm rounded-3xl border-blue-500"
          >
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
              <div class="flex shrink-0 items-center gap-4">
                <span class="inline-flex items-center justify-center w-5 h-5">
                  <Icon
                    class="w-3.75 h-[17.76px] text-blue-500"
                    name="heroicons:sparkles-20-solid"
                  />
                </span>
                <h3 class="text-xl leading-7 font-medium text-gray-950">Pro</h3>
              </div>
              <span
                class="inline-flex items-center px-3 py-1 text-xs font-semibold text-blue-700 bg-blue-50 rounded-full ring-1 ring-blue-200"
              >
                {{ publicCopy('popularPlanBadge') }}
              </span>
            </div>

            <p
              class="mt-4 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600"
            >
              {{ publicCopy('aPolishedProfessionalExperienceForSeriousWork') }}
            </p>

            <div class="mt-6">
              <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span
                  class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                >
                  {{ formatAnimatedPlanPrice("pro") }}
                </span>
                <span
                  class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                  >{{ publicCopy('mo') }}</span
                >
              </p>
            </div>

            <div class="mt-6 flex justify-center sm:block sm:justify-normal">
              <UButton
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full sm:w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
                :label="paidPlanCtaLabel('Pro')"
                @click.prevent="handleProCta"
              />
            </div>

            <div class="mt-6">
              <p
                class="text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950"
              >
                {{ publicCopy('everythingInFreePlus') }}
              </p>
              <ul
                class="mt-4 space-y-4 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
              >
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('removeBranding') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('customDomains') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('formCustomCodeOnCustomDomains') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('customSeoLinkPreviewsFavicon') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('customSmtp') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('discordSlackTelegram') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('passwordProtectedForms') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('formExpiration') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('captcha') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('analyticsDashboard') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('aiFormGeneration') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('editableSubmissions') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('uniqueSubmissionIds') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('multipleWorkspaces') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('inviteTeamMembersToYourWorkspace') }}
                </li>
              </ul>
            </div>
          </div>

          <!-- Business -->
          <div
            class="p-6 sm:p-8 bg-white border shadow-sm rounded-3xl border-gray-200"
          >
            <div class="flex items-center gap-4">
              <span class="inline-flex items-center justify-center w-5 h-5">
                <Icon
                  class="w-3.75 h-[17.76px] text-blue-500"
                  name="heroicons:building-office-20-solid"
                />
              </span>
              <h3 class="text-xl leading-7 font-medium text-gray-950">
                Business
              </h3>
            </div>

            <p
              class="mt-4 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600"
            >
              {{ publicCopy('builtForTeamsAndAgenciesManagingForms') }}
            </p>

            <div class="mt-6">
              <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span
                  class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                >
                  {{ formatAnimatedPlanPrice("business") }}
                </span>
                <span
                  class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                  >{{ publicCopy('mo') }}</span
                >
              </p>
            </div>

            <div class="mt-6 flex justify-center sm:block sm:justify-normal">
              <UButton
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full sm:w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
                variant="outline"
                :label="paidPlanCtaLabel('Business')"
                color="neutral"
                @click.prevent="handleBusinessCta"
              />
            </div>

            <div class="mt-6">
              <p
                class="text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950"
              >
                {{ publicCopy('everythingInProPlus') }}
              </p>
              <ul
                class="mt-4 space-y-4 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
              >
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('multiUserWithRolesPermissions') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('advancedBrandingCssFontsa0ff3b') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('workspaceCustomCodeOnCustomDomains') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('higherFileUploadSizeLimits') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('prioritySupport') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('partialSubmissions') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('versioning') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('advancedIntegrations') }}
                </li>
              </ul>
            </div>
          </div>

          <!-- Enterprise -->
          <div
            class="p-6 sm:p-8 bg-white border shadow-sm rounded-3xl border-gray-200"
          >
            <div class="flex items-center gap-4">
              <span class="inline-flex items-center justify-center w-5 h-5">
                <Icon
                  class="w-3.75 h-[17.76px] text-blue-500"
                  name="heroicons:globe-alt-20-solid"
                />
              </span>
              <h3 class="text-xl leading-7 font-medium text-gray-950">
                Enterprise
              </h3>
            </div>

            <p
              class="mt-4 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600"
            >
              {{ publicCopy('enterpriseGradeSecurityComplianceAndControl') }}
            </p>

            <div class="mt-6">
              <p class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <span
                  class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                >
                  {{ formatAnimatedPlanPrice("enterprise") }}
                </span>
                <span
                  class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                  >{{ publicCopy('mo') }}</span
                >
              </p>
            </div>

            <div class="mt-6 flex justify-center sm:block sm:justify-normal">
              <UButton
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="w-fit max-w-full sm:w-full justify-center px-4 py-2.5 rounded-[12px] text-center text-base leading-7 tracking-[-1.1%] font-medium"
                variant="outline"
                :label="paidPlanCtaLabel('Enterprise')"
                color="neutral"
                @click.prevent="handleEnterpriseCta"
              />
            </div>

            <div class="mt-6">
              <p
                class="text-sm leading-5 tracking-[-0.6%] font-medium text-gray-950"
              >
                {{ publicCopy('everythingInBusinessPlus') }}
              </p>
              <ul
                class="mt-4 space-y-4 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-700"
              >
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('samlLdapSso') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('auditLogsComplianceFeatures') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('externalStorageSupport') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('whiteLabelHostingOption') }}
                </li>
                <li class="flex items-center gap-2.5">
                  <Icon
                    class="w-4 h-5 text-emerald-600"
                    name="heroicons:check-20-solid"
                  />
                  {{ publicCopy('slaOnboardingSupport') }}
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- <section class="py-12 bg-white">
      <div
        class="flex items-start gap-4 max-w-3xl p-6 mx-auto bg-yellow-50 ring ring-inset ring-yellow-200 rounded-3xl"
      >
        <UIcon
          name="i-heroicons-shield-check"
          class="h-8 w-8 shrink-0 text-yellow-500"
        />
        <div>
          <p class="text-lg font-semibold text-yellow-600">
            Nonprofit & Student Discount — 50%
          </p>
          <p class="mt-1 text-base font-medium leading-7 text-yellow-600">
            Whether your nonprofit is large or small, OpnForm's online Form
            Builder helps your organization help others. It takes just a few
            minutes to create and publish your forms online. As an exclusive
            benefit, we offer nonprofits & students a 50-percent discount!
          </p>
        </div>
      </div>
    </section> -->

    <section class="pt-16 bg-white">
      <TrustedTeams />
    </section>

    <section class="py-14 sm:py-28 px-8 lg:px-12 bg-white">
      <FeatureComparison :yearly="pricingIsYearly" />
    </section>

    <section class="pt-10 pb-4 sm:pt-12 sm:pb-6 px-8 lg:px-12 bg-white">
      <Testimonials />
    </section>

    <section class="pt-4 pb-14 sm:pt-6 sm:pb-28 px-8 lg:px-12 bg-white">
      <div class="mx-auto max-w-266">
        <div class="text-center">
          <h2
            class="text-4xl sm:text-5xl sm:leading-14 tracking-[-1%] font-semibold text-gray-950"
          >
            {{ publicCopy('selfHostOpnform') }}
          </h2>
          <p
            class="mt-4 text-base font-normal tracking-[-1.1%] leading-7 text-gray-600"
          >
            {{ publicCopy('selfHostTheCoreProductForFree') }}
          </p>
        </div>

        <div class="mt-12 sm:mt-16 space-y-6">
          <div
            class="p-6 sm:p-8 bg-white border shadow-sm rounded-3xl border-gray-200"
          >
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
              <div>
                <div class="flex items-center gap-4">
                  <span class="inline-flex items-center justify-center w-5 h-5">
                    <Icon
                      class="w-5 h-5 text-blue-500"
                      name="heroicons:users-20-solid"
                    />
                  </span>
                  <h3 class="text-xl leading-7 font-medium text-gray-950">
                    {{ publicCopy('communityEdition') }}
                  </h3>
                </div>

                <p
                  class="mt-4 text-base font-medium tracking-[-1.1%] leading-7 text-gray-600"
                >
                  {{ publicCopy('perfectForIndividualsAndTeamsWhoWant') }}
                </p>

                <div class="mt-6">
                  <p
                    class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                  >
                    {{ publicCopy('freeOss') }}
                  </p>
                </div>

                <div class="mt-6">
                  <div class="flex flex-col gap-3 sm:flex-row">
                    <UButton
                      size="lg"
                      variant="outline"
                      color="neutral"
                      :label="publicCopy('exploreSelfHosting')"
                      :to="publicPath({ name: 'self-hosted-form-builder' })"
                      class="w-fit px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
                    />
                    <UButton
                      size="lg"
                      variant="outline"
                      color="neutral"
                      :label="publicCopy('viewSelfHostingDocs')"
                      href="https://docs.opnform.com/deployment/docker"
                      target="_blank"
                      trailing-icon="i-heroicons-arrow-up-right-20-solid"
                      class="w-fit px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
                    />
                  </div>
                </div>
              </div>

              <div>
                <ul
                  class="space-y-4 text-base leading-7 tracking-[-1.1%] font-medium text-gray-700"
                >
                  <li
                    v-for="feature in communityEditionFeatures"
                    :key="feature"
                    class="flex items-center gap-3"
                  >
                    <Icon
                      class="w-4 h-5 text-emerald-600"
                      name="heroicons:check-20-solid"
                    />
                    {{ feature }}
                  </li>
                </ul>
              </div>
            </div>
          </div>

          <div
            class="p-6 sm:p-8 bg-white border shadow-sm rounded-3xl border-gray-200"
          >
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
              <div>
                <div class="flex items-center gap-4">
                  <span class="inline-flex items-center justify-center w-5 h-5">
                    <Icon
                      class="w-5 h-5 text-blue-600"
                      name="heroicons:shield-check-20-solid"
                    />
                  </span>
                  <h3 class="text-xl leading-7 font-medium text-gray-950">
                    {{ publicCopy('enterpriseLicense') }}
                  </h3>
                </div>

                <p
                  class="mt-4 text-base font-medium tracking-[-1.1%] leading-7 text-gray-600"
                >
                  {{ publicCopy('builtForOrganizationsThatNeedGovernanceCustomization') }}
                </p>

                <div class="mt-6">
                  <p class="flex items-center gap-3">
                    <span
                      class="text-3xl sm:text-[40px] sm:leading-12 font-medium tracking-[-1%] text-gray-950"
                    >
                      {{ formatPublicUsd(1999) }}
                    </span>
                    <span
                      class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                    >
                      {{ publicCopy('yearPerInstance') }}
                    </span>
                  </p>
                </div>

                <div class="mt-6">
                  <UButton
                    size="lg"
                    :label="publicCopy('buyLicense')"
                    :to="publicPath({ name: 'self-hosted-form-builder-license' })"
                    class="px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
                  />
                  <p class="mt-3 text-sm leading-5 tracking-[-0.6%] font-medium text-gray-600">
                    {{ publicCopy('selfServiceCheckoutLicenseKeyDeliveredBy') }}
                  </p>
                  <UButton
                    size="sm"
                    variant="link"
                    color="neutral"
                    :label="publicCopy('needInvoiceOrProcurement')"
                    class="mt-1 p-0 text-sm font-medium"
                    @click.prevent="contactUs"
                  />
                </div>
              </div>

              <div>
                <ul
                  class="space-y-4 text-base leading-7 tracking-[-1.1%] font-medium text-gray-700"
                >
                  <li
                    v-for="feature in enterpriseLicenseFeatures"
                    :key="feature"
                    class="flex items-center gap-3"
                  >
                    <Icon
                      class="w-5 h-5 text-emerald-600"
                      name="heroicons:check-20-solid"
                    />
                    {{ feature }}
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <FaqSection
      :faqs="faqs"
      :title="publicCopy('pricingFaqTitle')"
      :description="publicCopy('findAnswersAboutPlansOnboardingRolesAnd')"
      :default-open-index="2"
      id-prefix="pricing-faq-answer"
      @contact="contactUs"
    />

    <OpenFormFooter />
  </div>
</template>

<script setup>
import FeatureComparison from "~/components/pages/pricing/FeatureComparison.vue"
import FaqSection from "~/components/pages/FaqSection.vue"
import { useIsAuthenticated } from "~/composables/useIsAuthenticated.js"

const { publicCopy, publicPath, formatPublicUsd } = usePublicSite()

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

const pricingIsYearly = ref(true)
const displayedPlanPrices = ref({
  pro: 0,
  business: 0,
  enterprise: 0,
})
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
  publicCopy('brandingRemoval'),
  publicCopy('customSmtp'),
  publicCopy('advancedIntegrationsWhenReady'),
  publicCopy('multiWorkspaceSupport'),
  publicCopy('multiUserWithRolesPermissions'),
  publicCopy('ssoAuditLogsComplianceFeatures'),
  publicCopy('whiteLabelingTheming'),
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
    question: publicCopy('canIHideTheOpnformBranding'),
    answer:
      publicCopy('yesYouCanRemoveTheMadeWith'),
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

const handleProCta = () => handlePlanCta("pro")
const handleBusinessCta = () => handlePlanCta("business")
const handleEnterpriseCta = () => handlePlanCta("enterprise")

const contactUs = () => {
  useCrisp().openAndShowChat()
}
</script>
