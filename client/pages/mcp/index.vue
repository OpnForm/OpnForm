<template>
  <div class="flex-1 overflow-hidden bg-white">
    <section class="relative border-b border-neutral-200 bg-[#f7f9fc]">
      <div
        aria-hidden="true"
        class="absolute inset-0 opacity-70 [background-image:linear-gradient(to_right,#dbe4f0_1px,transparent_1px),linear-gradient(to_bottom,#dbe4f0_1px,transparent_1px)] [background-size:32px_32px] [mask-image:linear-gradient(to_bottom,black,transparent_90%)]"
      />
      <div
        aria-hidden="true"
        class="absolute -left-24 top-28 h-72 w-72 rounded-full bg-blue-200/40 blur-3xl"
      />
      <div
        aria-hidden="true"
        class="absolute -right-20 bottom-8 h-64 w-64 rounded-full bg-amber-100/70 blur-3xl"
      />

      <div
        class="relative mx-auto grid max-w-7xl items-center gap-8 sm:gap-14 px-4 py-10 sm:px-8 sm:py-20 lg:grid-cols-[0.92fr_1.08fr] lg:px-12 lg:py-28"
      >
        <div class="max-w-2xl">
          <div
            class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/80 px-3.5 py-1.5 text-sm font-medium text-blue-700 shadow-xs backdrop-blur"
          >
            <span class="relative flex h-2 w-2">
              <span
                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-60 motion-reduce:animate-none"
              />
              <span class="relative inline-flex h-2 w-2 rounded-full bg-blue-600" />
            </span>
            {{ publicCopy('opnformForAiAgents') }}
          </div>

          <h1
            class="mt-4 sm:mt-6 text-balance text-[clamp(1.875rem,8.5vw,2.5rem)] leading-[1.12] font-semibold tracking-[-0.04em] text-neutral-950 sm:text-5xl lg:text-6xl lg:leading-[1.05]"
          >
            {{ publicCopy('theMcpFormBuilderThatTurns') }}
            <span class="text-blue-600">{{ publicCopy('conversationsIntoForms') }}</span>
          </h1>
          <p
            class="mt-4 sm:mt-6 max-w-xl text-base leading-6 text-neutral-600 sm:text-xl sm:leading-8"
          >
            {{ publicCopy('askYourAiAssistantForTheForm') }}
          </p>

          <SiteActions class="mt-6 sm:mt-8 sm:justify-start">
            <SiteButton
              to="#connect"
              :label="publicCopy('connectYourAiAssistant')"
              trailing-icon="i-heroicons-arrow-down-20-solid"
            />
            <SiteButton
              to="#how-it-works"
              color="neutral"
              variant="outline"
              :label="publicCopy('seeHowItWorks')"
              trailing-icon="i-heroicons-arrow-down-20-solid"
            />
          </SiteActions>

          <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium text-neutral-700">
            <li v-for="proof in heroProofs" :key="proof" class="flex items-center gap-2">
              <UIcon
                name="i-heroicons-check-circle-20-solid"
                class="h-5 w-5 text-emerald-600"
              />
              {{ proof }}
            </li>
          </ul>
        </div>

        <McpHeroDemo />
      </div>
    </section>

    <section id="connect" class="scroll-mt-20 bg-white py-10 sm:py-20">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <SiteSectionTitle>
          {{ publicCopy('mcpChooseConnection') }}
        </SiteSectionTitle>
        <div class="mt-6 grid gap-4 sm:mt-8 sm:gap-5 lg:grid-cols-2">
          <SiteFeatureCard
            title="ChatGPT"
            variant="highlight"
            :description="publicCopy('mcpChatgptDirectoryDescription')"
          >
            <template #icon>
              <img src="/img/pages/chatgpt/openai-blossom.webp" alt="" width="40" height="40">
            </template>
            <template #actions>
              <SiteButton
                :to="chatgptPluginUrl"
                external
                :label="publicCopy('mcpOpenInChatgpt')"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
              />
              <UButton
                :to="publicPath({ name: 'form-builder-for-chatgpt' })"
                variant="link"
                :label="publicCopy('chatgptPluginLearnMore')"
                trailing-icon="i-heroicons-arrow-right-20-solid"
                :ui="{ label: 'whitespace-normal wrap-anywhere' }"
                class="min-h-11 px-0 text-left"
              />
            </template>
          </SiteFeatureCard>
          <SiteFeatureCard
            icon="i-heroicons-command-line"
            :title="publicCopy('mcpCustomConnectionTitle')"
            :description="publicCopy('mcpCustomConnectionDescription')"
          >
            <template #actions>
              <SiteButton
                to="https://docs.opnform.com/integrations/mcp"
                external
                color="neutral"
                variant="outline"
                :label="publicCopy('followTheSetupGuide')"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
              />
            </template>
          </SiteFeatureCard>
        </div>
      </div>
    </section>

    <section class="border-y border-neutral-200 bg-[#f7f9fc] py-10 sm:py-20 lg:py-24">
      <div class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-8 lg:grid-cols-[0.75fr_1.25fr] lg:px-12">
        <div>
          <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-600">
            {{ publicCopy('mcpInPlainLanguage') }}
          </p>
          <SiteSectionTitle compact class="mt-4">
            {{ publicCopy('whatIsAnMcpFormBuilder') }}
          </SiteSectionTitle>
        </div>
        <div class="space-y-5 text-lg leading-8 text-neutral-600">
          <p>
            {{ publicCopy('mcpIsASharedWayForAi') }}
          </p>
          <p>
            {{ publicCopy('youStayInControlReviewTheReal') }}
          </p>
        </div>
      </div>
    </section>

    <section id="how-it-works" class="scroll-mt-20 bg-neutral-950 py-10 text-white sm:py-20 lg:py-24">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <div class="max-w-3xl">
          <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-300">
            {{ publicCopy('fromIdeaToLiveForm') }}
          </p>
          <SiteSectionTitle inverse class="mt-4">
            {{ publicCopy('youDescribeItYourAgentBuildsIt') }}
          </SiteSectionTitle>
        </div>

        <ol class="mt-7 sm:mt-12 grid gap-px overflow-hidden rounded-3xl bg-white/15 lg:grid-cols-3">
          <li
            v-for="(step, index) in steps"
            :key="step.title"
            class="relative bg-neutral-950 p-5 sm:p-8"
          >
            <span class="hidden text-6xl font-semibold tracking-tighter text-white/25 sm:block" aria-hidden="true">
              0{{ index + 1 }}
            </span>
            <div class="flex items-center gap-3 sm:block">
              <UIcon :name="step.icon" class="size-6 shrink-0 text-blue-300 sm:mt-8 sm:size-7" />
              <h3 class="text-lg font-semibold !text-white sm:mt-4 sm:text-xl">{{ step.title }}</h3>
            </div>
            <p class="mt-3 text-[15px] leading-6 text-neutral-300 sm:text-base sm:leading-7">{{ step.description }}</p>
          </li>
        </ol>
      </div>
    </section>

    <section class="bg-[#f7f9fc] py-10 sm:py-20 lg:py-24">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <div class="mx-auto max-w-3xl text-center">
          <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-600">
            {{ publicCopy('oneConnectionTwoWaysToWork') }}
          </p>
          <SiteSectionTitle class="mt-4">
            {{ publicCopy('startWithoutAnAccountConnectWhenYou') }}
          </SiteSectionTitle>
          <p class="mt-5 text-lg leading-8 text-neutral-600">
            {{ publicCopy('opnformKeepsTheFirstExperienceFrictionlessWithout') }}
          </p>
        </div>

        <div class="mx-auto mt-7 sm:mt-12 grid max-w-5xl gap-6 lg:grid-cols-2">
          <article
            v-for="mode in modes"
            :key="mode.title"
            class="relative overflow-hidden rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm sm:rounded-3xl sm:p-7"
          >
            <div
              class="absolute top-0 right-0 hidden size-36 rounded-bl-full opacity-60 sm:block"
              :class="mode.accentClass"
              aria-hidden="true"
            />
            <div class="relative flex items-center gap-3 sm:block">
              <SiteFeatureIcon :icon="mode.icon" :color="mode.color" />
              <div>
                <p class="text-xs font-semibold tracking-wider text-neutral-500 uppercase sm:mt-6 sm:text-sm">
                  {{ mode.eyebrow }}
                </p>
                <h3 class="mt-1 text-lg leading-6 font-semibold text-neutral-950 sm:mt-2 sm:text-2xl">{{ mode.title }}</h3>
              </div>
            </div>
            <p class="relative mt-3 text-[15px] leading-6 text-neutral-600 sm:text-base sm:leading-7">{{ mode.description }}</p>
            <SiteFeatureList class="relative mt-4 sm:mt-6" :features="mode.items" />
          </article>
        </div>
      </div>
    </section>

    <section class="border-y border-neutral-200 bg-white py-10 sm:py-20 lg:py-24">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <div class="grid gap-12 lg:grid-cols-[0.85fr_1.15fr] lg:items-center">
          <div>
            <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-600">
              {{ publicCopy('usefulFromDayOne') }}
            </p>
            <SiteSectionTitle compact class="mt-4">
              {{ publicCopy('formsAreWorkYourAssistantCanTake') }}
            </SiteSectionTitle>
            <p class="mt-5 text-lg leading-8 text-neutral-600">
              {{ publicCopy('giveItTheContextYouAlreadyHave') }}
            </p>
            <UButton
              :to="publicPath({ name: 'ai-form-builder' })"
              variant="link"
              :label="publicCopy('exploreOpnformSBuiltInAiForm')"
              trailing-icon="i-heroicons-arrow-right-20-solid"
              :ui="{ label: 'whitespace-normal wrap-anywhere' }"
              class="mt-5 max-w-full px-0 text-left"
            />
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <SiteFeatureCard v-for="useCase in useCases" :key="useCase.title" v-bind="useCase" />
          </div>
        </div>
      </div>
    </section>

    <section class="bg-white py-10 sm:py-20 lg:py-24">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <div class="mx-auto max-w-3xl text-center">
          <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-600">
            {{ publicCopy('controlStaysWithYou') }}
          </p>
          <SiteSectionTitle class="mt-4">
            {{ publicCopy('helpfulAutomationWithSensibleBoundaries') }}
          </SiteSectionTitle>
        </div>

        <div class="mt-7 sm:mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
          <article v-for="guardrail in guardrails" :key="guardrail.title" class="p-2">
            <SiteFeatureHeading :icon="guardrail.icon" color="emerald">
              {{ guardrail.title }}
            </SiteFeatureHeading>
            <p class="mt-3 text-[15px] leading-6 text-neutral-600 sm:text-base sm:leading-7">{{ guardrail.description }}</p>
          </article>
        </div>
      </div>
    </section>

    <section class="border-y border-neutral-200 bg-neutral-50 py-10 sm:py-20 lg:py-24">
      <div class="mx-auto max-w-5xl px-4 sm:px-8 lg:px-12">
        <div class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr]">
          <div>
            <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-600">FAQ</p>
            <SiteSectionTitle compact class="mt-4">
              {{ publicCopy('questionsAboutTheOpnformMcp') }}
            </SiteSectionTitle>
          </div>
          <div class="divide-y divide-neutral-200 border-y border-neutral-200">
            <details v-for="faq in faqs" :key="faq.question" class="group py-5">
              <summary
                class="flex cursor-pointer list-none items-center justify-between gap-5 font-semibold text-neutral-950"
              >
                {{ faq.question }}
                <UIcon
                  name="i-heroicons-plus-20-solid"
                  class="h-5 w-5 shrink-0 text-neutral-500 transition group-open:rotate-45"
                />
              </summary>
              <p class="mt-3 max-w-2xl pr-8 leading-7 text-neutral-600">{{ faq.answer }}</p>
            </details>
          </div>
        </div>
      </div>
    </section>

    <section class="bg-white px-4 py-10 sm:px-8 sm:py-20 lg:px-12 lg:py-24">
      <div
        class="relative mx-auto max-w-6xl overflow-hidden rounded-[2rem] bg-blue-700 px-6 py-12 text-center text-white shadow-xl shadow-blue-950/15 sm:px-12 sm:py-16"
      >
        <div
          aria-hidden="true"
          class="absolute inset-0 opacity-20 [background-image:radial-gradient(circle_at_center,white_1px,transparent_1.5px)] [background-size:22px_22px]"
        />
        <div class="relative mx-auto max-w-3xl">
          <p class="text-sm font-semibold uppercase tracking-[0.14em] text-blue-100">
            {{ publicCopy('yourNextFormCanStartAsA') }}
          </p>
          <SiteSectionTitle inverse class="mt-4">
            {{ publicCopy('connectOpnformToYourAiAssistant') }}
          </SiteSectionTitle>
          <p class="mx-auto mt-5 max-w-2xl text-lg leading-8 text-blue-100">
            {{ publicCopy('startWithAPrivateDraftNoOpnform') }}
          </p>
          <SiteActions class="mt-8">
            <SiteButton
              to="#connect"
              inverse
              :label="publicCopy('mcpChooseConnection')"
              trailing-icon="i-heroicons-arrow-up-20-solid"
            />
            <SiteButton
              :to="createFormTarget"
              variant="solid"
              color="neutral"
              :label="publicCopy('createAFormInOpnform')"
              trailing-icon="i-heroicons-arrow-right-20-solid"
              class="bg-blue-950 text-white hover:bg-blue-900"
            />
          </SiteActions>
        </div>
      </div>
    </section>

    <OpenFormFooter :show-cta="false" />
  </div>
</template>

<script setup>
import { chatgptPluginUrl } from '~/lib/chatgpt-plugin'

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  layout: "default",
  middleware: ["root-redirect", "self-hosted"],
})

useOpnSeoMeta({
  title: publicCopy('mcpFormBuilderForAiAgents'),
  description:
    publicCopy('createPreviewAndRefineFormsWithYour'),
})

defineRouteRules({
  swr: 3600,
})

const { isAuthenticated: authenticated } = useIsAuthenticated()
const isHydrated = ref(false)
onMounted(() => {
  isHydrated.value = true
})

const createFormTarget = computed(() => (publicPath({
  name: isHydrated.value && authenticated.value ? "forms-create" : "forms-create-guest",
})))

const heroProofs = [publicCopy('noAccountToStart'), publicCopy('previewBeforeSaving'), publicCopy('openSource')]

const steps = [
  {
    icon: "i-heroicons-chat-bubble-left-right-20-solid",
    title: publicCopy('describeWhatYouNeed'),
    description:
      publicCopy('tellYourAiAssistantWhoTheForm'),
  },
  {
    icon: "i-heroicons-eye-20-solid",
    title: publicCopy('reviewTheRealForm'),
    description:
      publicCopy('openAnInteractivePreviewTestTheFlow'),
  },
  {
    icon: "i-heroicons-pencil-square-20-solid",
    title: publicCopy('finishItInOpnform'),
    description:
      publicCopy('moveTheDraftIntoTheVisualEditor'),
  },
]

const modes = [
  {
    eyebrow: publicCopy('guestMode'),
    title: publicCopy('createFirstSignUpLater'),
    description:
      publicCopy('tryTheMcpFormBuilderFromA'),
    icon: "i-heroicons-sparkles-20-solid",
    color: "amber",
    accentClass: "bg-amber-100",
    items: [
      publicCopy('createAPrivateDraftThatLastsSeven'),
      publicCopy('previewAndReviseTheFormInYour'),
      publicCopy('openTheDraftInOpnformSVisual'),
    ],
  },
  {
    eyebrow: publicCopy('connectedAccount'),
    title: publicCopy('keepManagingTheWork'),
    description:
      publicCopy('securelyConnectYourAccountWhenYouWant'),
    icon: "i-heroicons-link-20-solid",
    color: "blue",
    accentClass: "bg-blue-100",
    items: [
      publicCopy('createUpdateReviewAndPublishForms'),
      publicCopy('findAndInspectTheSubmissionsYouNeed'),
      publicCopy('seeFormResultsWithoutChangingResponseData'),
    ],
  },
]

const useCases = [
  {
    icon: "i-heroicons-calendar-days-20-solid",
    title: publicCopy('eventsAndRegistrations'),
    description: publicCopy('turnADateAudienceAndAgendaInto'),
  },
  {
    icon: "i-heroicons-user-group-20-solid",
    title: publicCopy('hiringAndOnboarding'),
    description: publicCopy('buildApplicationFormsAndInternalCheckIns'),
  },
  {
    icon: "i-heroicons-chat-bubble-bottom-center-text-20-solid",
    title: publicCopy('feedbackAndResearch'),
    description: publicCopy('shapeClearSurveysInterviewsAndCustomerFeedback'),
  },
  {
    icon: "i-heroicons-inbox-arrow-down-20-solid",
    title: publicCopy('requestsAndIntake'),
    description: publicCopy('captureTheDetailsYourTeamNeedsFor'),
  },
]

const guardrails = [
  {
    icon: "i-heroicons-eye-20-solid",
    title: publicCopy('previewBeforeSaving'),
    description: publicCopy('aGeneratedFormStaysAPrivateDraft'),
  },
  {
    icon: "i-heroicons-hand-raised-20-solid",
    title: publicCopy('confirmationBeforePublishing'),
    description: publicCopy('yourAgentAsksBeforePublishingOrMoving'),
  },
  {
    icon: "i-heroicons-lock-closed-20-solid",
    title: publicCopy('secureAccountConnection'),
    description: publicCopy('connectWithOpnformDirectlyInsteadOfSharing'),
  },
  {
    icon: "i-heroicons-document-magnifying-glass-20-solid",
    title: publicCopy('readOnlyResponses'),
    description: publicCopy('agentsCanHelpFindAndAnalyzeSubmissions'),
  },
]

const faqs = [
  {
    question: publicCopy('whatIsTheOpnformMcpFormBuilder'),
    answer:
      publicCopy('itConnectsACompatibleAiAssistantTo'),
  },
  {
    question: publicCopy('doINeedAnOpnformAccountTo'),
    answer:
      publicCopy('noGuestModeCanCreateAPrivate'),
  },
  {
    question: publicCopy('canTheAgentPublishOrDeleteA'),
    answer:
      publicCopy('noPublishingAndMovingAFormTo'),
  },
  {
    question: publicCopy('canAnAiAssistantAccessMyForm'),
    answer:
      publicCopy('onlyAfterYouSecurelyConnectYourOpnform'),
  },
  {
    question: publicCopy('whichAiAssistantsWorkWithOpnformMcp'),
    answer:
      publicCopy('opnformIsDesignedForChatgptAndOther'),
  },
]

const faqSchema = {
  "@context": "https://schema.org",
  "@type": "FAQPage",
  mainEntity: faqs.map((faq) => ({
    "@type": "Question",
    name: faq.question,
    acceptedAnswer: {
      "@type": "Answer",
      text: faq.answer,
    },
  })),
}

useHead({
  script: [
    {
      key: "mcp-faq-schema",
      type: "application/ld+json",
      textContent: JSON.stringify(faqSchema),
    },
  ],
})
</script>
