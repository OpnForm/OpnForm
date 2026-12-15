<template>
  <SelfHostedWelcome v-if="isSelfHosted" />
  <main v-else class="marketing-landing">
    <LanguageSuggestion />
    <section>
      <div class="pt-8 sm:pt-16 px-8 lg:px-12 max-w-7xl mx-auto relative">
        <div class="max-w-3xl mx-auto text-center">
          <NuxtLink
            :to="publicPath({ name: 'enterprise' })"
            class="inline-flex items-center gap-2 rounded-[10px] border border-gray-100 bg-gray-100 px-2 py-0.5 text-sm transition-colors hover:bg-gray-200/80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
          >
            <span
              class="rounded-[5px] bg-white px-1.5 py-0.5 font-semibold text-blue-600 text-[11px] leading-3 tracking-wide"
            >
              {{ publicCopy('new') }}
            </span>
            <span class="font-normal text-gray-600">
              {{ publicCopy('builtForTeamsEnterprises') }}
            </span>
          </NuxtLink>
          <h1
            class="text-4xl sm:text-[56px] sm:leading-16 tracking-[-1%] font-semibold text-gray-950 my-4"
          >
            {{ publicCopy('beautifulFormsUnlimitedResponses') }}
            <span class="text-blue-600">{{ publicCopy('fullControl') }}</span>
          </h1>

          <p
            class="text-lg sm:text-xl leading-7 tracking-[-1.5%] sm:leading-8 font-normal text-gray-600"
          >
            {{ publicCopy('opnformHelpsYouCreateFormsSurveysAnd') }}
          </p>

          <div class="relative mt-8">
            <div
              class="flex flex-col sm:flex-row items-center justify-center gap-3"
            >
              <UButton
                size="lg"
                :to="publicPath({
                  name: authenticated ? 'forms-create' : 'forms-create-guest',
                })"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
                :label="publicCopy('createAFreeForm')"
                class="pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
              />
              <UButton
                v-if="useFeatureFlag('billing.enabled')"
                size="lg"
                variant="outline"
                :to="publicPath({ name: 'pricing' })"
                :label="publicCopy('viewPricing')"
                class="px-4 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
              />
            </div>

            <div
              class="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 text-sm font-semibold text-neutral-600"
            >
              <div class="flex items-center gap-2">
                <UIcon
                  name="i-heroicons-building-office-2"
                  class="h-5 w-5 text-blue-600"
                />
                <span
                  class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                  >{{ publicCopy('10kCompanies') }}</span
                >
              </div>

              <span
                class="hidden sm:block h-4 w-px bg-neutral-300/70"
                aria-hidden="true"
              ></span>

              <div class="flex items-center gap-2">
                <UIcon
                  name="i-simple-icons-github"
                  class="h-4 w-4 text-neutral-800"
                />
                <NuxtLink
                  to="https://github.com/OpnForm/OpnForm"
                  target="_blank"
                  class="text-base leading-7 tracking-[-1.1%] font-medium text-gray-600"
                  >{{ publicCopy('3kGithubStars') }}</NuxtLink
                >
              </div>

              <span
                class="hidden sm:block h-4 w-px bg-neutral-300/70"
                aria-hidden="true"
              ></span>

              <NuxtLink
                to="https://www.trustpilot.com/review/opnform.com"
                :aria-label="publicCopy('readOpnformReviewsOnTrustpilot')"
                target="_blank"
                class="flex items-center gap-2"
              >
                <div class="flex items-center gap-1">
                  <UIcon
                    name="i-heroicons-star-solid"
                    class="h-5 w-5 text-green-500"
                  />
                  <UIcon
                    name="i-heroicons-star-solid"
                    class="h-5 w-5 text-green-500"
                  />
                  <UIcon
                    name="i-heroicons-star-solid"
                    class="h-5 w-5 text-green-500"
                  />
                  <UIcon
                    name="i-heroicons-star-solid"
                    class="h-5 w-5 text-green-500"
                  />
                  <div class="relative h-5 w-5">
                    <UIcon
                      name="i-heroicons-star"
                      class="absolute inset-0 h-5 w-5 text-green-500"
                    />
                    <div class="absolute inset-y-0 left-0 w-1/2 overflow-hidden">
                      <UIcon
                        name="i-heroicons-star-solid"
                        class="h-5 w-5 text-green-500"
                      />
                    </div>
                  </div>
                </div>
              </NuxtLink>
            </div>

            <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
              <NuxtLink
                :to="publicPath({ name: 'open-source-form-builder' })"
                class="inline-flex min-h-8 items-center gap-2 rounded-full border border-gray-200 bg-white px-3 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600 shadow-sm transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 hover:no-underline"
              >
                <UIcon
                  name="i-simple-icons-github"
                  class="h-4 w-4 text-gray-900"
                />
                {{ publicCopy('openSource') }}
              </NuxtLink>
              <NuxtLink
                :to="publicPath({ name: 'self-hosted-form-builder' })"
                class="inline-flex min-h-8 items-center gap-2 rounded-full border border-gray-200 bg-white px-3 text-sm font-medium leading-5 tracking-[-0.6%] text-gray-600 shadow-sm transition-colors hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700 hover:no-underline"
              >
                <UIcon
                  name="i-heroicons-server-stack"
                  class="h-4 w-4 text-emerald-600"
                />
                {{ publicCopy('selfHostedPlanName') }}
              </NuxtLink>
            </div>
          </div>
        </div>
      </div>
      <div class="relative pt-12 pb-12 sm:pb-24 px-8 lg:px-12">
        <div class="pointer-events-none absolute inset-0">
          <div
            class="pointer-events-none absolute inset-0 z-1 bg-[url('/img/pages/ai_form_builder/background-pattern.svg')] bg-cover bg-top opacity-20"
            aria-hidden="true"
          />
          <div
            class="w-full h-full bg-linear-to-b from-white from-35% via-blue-100 via-60% to-white to-85% absolute inset-0"
          ></div>
          <div
            class="min-h-3/5 absolute bottom-0 left-0 right-0 bg-linear-to-b from-transparent to-white z-2"
          ></div>
          <div
            class="w-[15%] min-h-full bg-linear-to-r from-[#fff8] to-transparent z-3 absolute top-0 left-0"
          ></div>
          <div
            class="w-[15%] min-h-full bg-linear-to-l from-[#fff8] to-transparent z-3 absolute top-0 right-0"
          ></div>
        </div>
        <LiveDemo />
      </div>
    </section>

    <TrustedTeams />

    <Features />

    <MoreFeatures />

    <!-- <AiFeature class="pb-8" /> -->

    <div class="pt-12 sm:pt-16"><LazyOpenFormFooter /></div>
  </main>
</template>

<script setup>
import LiveDemo from "~/components/pages/welcome/LiveDemo.vue"
import Features from "~/components/pages/welcome/Features.vue"
import LanguageSuggestion from "~/components/pages/welcome/LanguageSuggestion.vue"
import MoreFeatures from "../components/pages/welcome/MoreFeatures.vue"
import { useIsAuthenticated } from "~/composables/useIsAuthenticated.js"

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  layout: "default",
  middleware: ["root-redirect"],
})

useHead({ link: [{ rel: 'preload', href: '/img/pages/ai_form_builder/background-pattern.svg', as: 'image', fetchpriority: 'high' }] })

useJsonLd("homepage-schema", buildSchemaGraph([
  buildOrganizationSchema(),
  buildWebsiteSchema(),
  buildSoftwareApplicationSchema(),
  buildWebPageSchema({
    name: "Free Online Form Builder with Unlimited Responses",
    description:
      "Build beautiful online forms with OpnForm. Create forms, surveys, and workflows for free, collect unlimited responses, and keep control of your data.",
    path: "/",
  }),
]))

const { isAuthenticated: authenticated } = useIsAuthenticated()
const featureFlags = useState('featureFlags', () => ({}))
const isSelfHosted = computed(() => !!featureFlags.value.self_hosted)
const { name: instanceName } = useSelfHostedPresentation()

useOpnSeoMeta({
  title: () => isSelfHosted.value ? `${instanceName} workspace` : publicCopy('freeOnlineFormBuilderWithUnlimitedResponses'),
  description: () => isSelfHosted.value
    ? publicCopy('signInToYourSelfHostedForm')
    : publicCopy('buildBeautifulOnlineFormsWithOpnformCreate'),
  robots: () => isSelfHosted.value ? 'noindex, nofollow' : null,
})
</script>

<style lang="scss" scoped>
.marketing-landing :deep(.bg-primary) {
  background-color: #2563eb;
}
.marketing-landing :deep(.hover\:bg-primary\/75:hover) {
  background-color: #1d4ed8;
}

.customer-logo-container {
  max-width: 130px;
  width: 100%;
}

.ticks {
  color: #2563eb;
}

@media (width >= 48rem) {
  #macbook-video {
    position: absolute;
    max-width: 84.8% !important;
    right: 0px;
    top: 6.8%;
  }
}
</style>
