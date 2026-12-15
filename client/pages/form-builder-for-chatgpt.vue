<template>
  <main class="flex-1 overflow-hidden bg-white wrap-anywhere">
    <section class="relative isolate border-b border-blue-100 bg-[#f7f9fc]">
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 opacity-60 [background-image:linear-gradient(to_right,#d5e2fb_1px,transparent_1px),linear-gradient(to_bottom,#d5e2fb_1px,transparent_1px)] [background-size:32px_32px] [mask-image:linear-gradient(to_bottom,black,transparent)]"
      />
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_74%_52%,#deebff,transparent_60%)]"
      />
      <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 pt-8 pb-9 sm:px-8 sm:py-18 lg:grid-cols-[0.88fr_1.12fr] lg:gap-10 lg:px-12 lg:py-24">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/90 py-1 pr-3.5 pl-2.5 text-sm font-semibold text-neutral-800 shadow-xs">
            <img src="/img/logo.svg" alt="" width="17" height="17">
            {{ publicCopy('chatgptBrand') }}
          </div>
          <i18n-t
            keypath="publicSite.chatgptHeading"
            :locale="publicLocale"
            scope="global"
            tag="h1"
            class="mt-5 max-w-xl text-balance text-[clamp(2rem,5vw,4.35rem)] leading-[1.08] font-semibold tracking-[-0.05em] text-neutral-950 wrap-anywhere"
          >
            <template #chatgpt>
              <span class="text-blue-600 sm:block">{{ publicCopy('chatgptInChatgpt') }}</span>
            </template>
          </i18n-t>
          <p class="mt-5 max-w-lg text-base leading-7 text-neutral-600 sm:text-lg sm:leading-8">
            {{ publicCopy('chatgptIntro') }}
          </p>
          <SiteActions class="mt-6 sm:mt-8 sm:justify-start">
            <SiteButton
              :to="chatgptPluginUrl"
              external
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              :label="publicCopy('mcpOpenInChatgpt')"
            />
            <SiteButton
              to="#form-examples"
              color="neutral"
              variant="outline"
              trailing-icon="i-heroicons-arrow-down-20-solid"
              :label="publicCopy('chatgptSeeExamples')"
            />
          </SiteActions>
          <ul class="mt-6 flex flex-wrap gap-x-5 gap-y-2.5 text-sm font-medium text-neutral-700">
            <li v-for="proof in proofs" :key="proof" class="flex items-center gap-1.5">
              <UIcon name="i-heroicons-check-circle-20-solid" class="size-4.5 shrink-0 text-emerald-600" />
              {{ proof }}
            </li>
          </ul>
        </div>

        <ChatgptHeroPreview />
      </div>
    </section>

    <section class="bg-[#101b34] py-10 text-white sm:py-20">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <SiteSectionTitle inverse class="max-w-3xl">
          {{ publicCopy('chatgptHowTo') }}
        </SiteSectionTitle>
        <ol class="mt-8 grid gap-px overflow-hidden rounded-[1.5rem] border border-white/10 bg-white/10 sm:mt-10 md:grid-cols-3">
          <li v-for="step in steps" :key="step.title" class="bg-[#172542] p-5 sm:p-8">
            <div class="flex items-center gap-3 sm:block">
              <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/8 text-blue-200 ring-1 ring-white/10 sm:size-11">
                <UIcon :name="step.icon" class="size-5.5" />
              </span>
              <h3 class="text-lg font-semibold tracking-tight !text-white sm:mt-5 sm:text-xl">{{ step.title }}</h3>
            </div>
            <p class="mt-3 text-[15px] leading-6 text-blue-100/85 sm:text-base sm:leading-7">{{ step.description }}</p>
          </li>
        </ol>
      </div>
    </section>

    <section id="form-examples" class="scroll-mt-20 bg-[#f7f9fc] py-10 sm:py-20">
      <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
        <div class="mb-7 grid gap-3 sm:mb-10 lg:grid-cols-[1.1fr_0.9fr] lg:items-end lg:gap-10">
          <SiteSectionTitle class="max-w-2xl">
            {{ publicCopy('chatgptExamplesTitle') }}
          </SiteSectionTitle>
          <p class="max-w-md text-base leading-7 text-neutral-600 sm:text-lg">
            {{ publicCopy('chatgptExamplesIntro') }}
          </p>
        </div>
        <ChatgptFormDemo />
      </div>
    </section>

    <section class="border-b border-neutral-200 bg-white px-4 py-10 sm:px-8 sm:py-20 lg:px-12">
      <div class="mx-auto grid max-w-[74rem] items-center gap-8 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
        <div>
          <SiteSectionTitle>{{ publicCopy('chatgptResponsesTitle') }}</SiteSectionTitle>
          <p class="mt-4 max-w-md text-base leading-7 text-neutral-600 sm:text-lg sm:leading-8">
            {{ publicCopy('chatgptResponsesIntro') }}
          </p>
          <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium text-neutral-700">
            <li v-for="action in responseActions" :key="action.label" class="flex items-center gap-2">
              <UIcon :name="action.icon" class="size-4.5 text-blue-600" />
              {{ action.label }}
            </li>
          </ul>
        </div>
        <div class="rounded-[1.5rem] border border-blue-100 bg-linear-to-br from-blue-50 to-[#e6efff] p-4 sm:p-7">
          <p class="flex items-center gap-2 text-sm font-semibold text-neutral-900">
            <img src="/img/pages/chatgpt/openai-blossom.webp" alt="" width="32" height="32">
            {{ publicCopy('chatgptPromptLabel') }}
          </p>
          <blockquote class="mt-1 rounded-xl bg-white px-4 py-3 text-sm leading-6 text-neutral-800 shadow-sm sm:text-base">
            {{ publicCopy('chatgptSearchPrompt') }}
          </blockquote>
          <div class="mt-4 flex items-center gap-3 rounded-xl border border-blue-200/80 bg-blue-100/60 p-3.5 text-neutral-900">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-white text-blue-700">
              <UIcon name="i-heroicons-document-arrow-down" class="size-5" />
            </span>
            <div class="min-w-0">
              <p class="text-sm font-semibold">{{ publicCopy('chatgptMatching') }}</p>
              <p class="mt-0.5 text-xs text-neutral-600">{{ publicCopy('chatgptExportFile') }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="mx-auto grid max-w-7xl gap-6 px-4 py-10 sm:px-8 sm:py-24 lg:grid-cols-[0.75fr_1.25fr] lg:gap-16 lg:px-12">
      <div>
        <SiteSectionTitle compact>{{ publicCopy('chatgptFaq') }}</SiteSectionTitle>
        <UButton
          :to="publicPath({ name: 'mcp', hash: '#connect' })"
          variant="link"
          trailing-icon="i-heroicons-arrow-right-20-solid"
          :label="publicCopy('chatgptOtherAssistants')"
          class="mt-3 min-h-11 px-0"
        />
      </div>
      <UAccordion
        :items="faqs"
        :ui="{
          item: 'border-neutral-200',
          trigger: 'py-4 text-left text-base font-semibold text-neutral-900',
          label: 'whitespace-normal',
          body: 'pb-4 text-sm leading-7 text-neutral-600',
        }"
      />
    </section>

    <section class="bg-white px-4 pb-14 sm:px-8 sm:pb-20 lg:px-12">
      <div class="relative isolate mx-auto max-w-[74rem] overflow-hidden rounded-[2rem] bg-blue-700 px-4 py-12 text-center sm:px-8 sm:py-16">
        <div
          aria-hidden="true"
          class="pointer-events-none absolute inset-0 -z-10 opacity-25 [background-image:radial-gradient(circle_at_center,white_1px,transparent_1.5px)] [background-size:22px_22px] [mask-image:linear-gradient(to_right,black,transparent_40%,transparent_60%,black)]"
        />
        <SiteSectionTitle inverse class="mx-auto max-w-2xl">
          {{ publicCopy('chatgptTry') }}
        </SiteSectionTitle>
        <SiteButton
          :to="chatgptPluginUrl"
          external
          inverse
          trailing-icon="i-heroicons-arrow-up-right-20-solid"
          :label="publicCopy('mcpOpenInChatgpt')"
          class="mt-6"
        />
      </div>
    </section>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
import { chatgptPluginUrl } from '~/lib/chatgpt-plugin'

definePageMeta({
  layout: 'default',
  middleware: ['root-redirect', 'self-hosted'],
})

const { publicCopy, publicLocale, publicPath } = usePublicSite()

useOpnSeoMeta({
  title: publicCopy('chatgptSeoTitle'),
  description: publicCopy('chatgptSeoDescription'),
})

const proofs = [publicCopy('chatgptNoAccount'), publicCopy('chatgptPrivate')]

const steps = [
  {
    title: publicCopy('chatgptStepDescribe'),
    description: publicCopy('chatgptStepDescribeText'),
    icon: 'i-heroicons-chat-bubble-left-right',
  },
  {
    title: publicCopy('chatgptStepRefine'),
    description: publicCopy('chatgptStepRefineText'),
    icon: 'i-heroicons-pencil-square',
  },
  {
    title: publicCopy('chatgptStepPublish'),
    description: publicCopy('chatgptStepPublishText'),
    icon: 'i-heroicons-arrow-up-right',
  },
]

const responseActions = [
  { icon: 'i-heroicons-magnifying-glass', label: publicCopy('chatgptSearch') },
  { icon: 'i-heroicons-chart-bar', label: publicCopy('chatgptStats') },
  { icon: 'i-heroicons-arrow-down-tray', label: publicCopy('chatgptExport') },
]

const faqs = [
  {
    label: publicCopy('chatgptFaqAccount'),
    content: publicCopy('chatgptFaqAccountAnswer'),
  },
  {
    label: publicCopy('chatgptFaqPublish'),
    content: publicCopy('chatgptFaqPublishAnswer'),
  },
  {
    label: publicCopy('chatgptFaqEdit'),
    content: publicCopy('chatgptFaqEditAnswer'),
  },
  {
    label: publicCopy('chatgptFaqExisting'),
    content: publicCopy('chatgptFaqExistingAnswer'),
  },
]
</script>
