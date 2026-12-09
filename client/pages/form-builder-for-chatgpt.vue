<template>
  <main class="flex-1 overflow-hidden bg-white">
    <section class="relative isolate border-b border-blue-100 bg-[#f7f9fc]">
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 opacity-60 [background-image:linear-gradient(to_right,#d5e2fb_1px,transparent_1px),linear-gradient(to_bottom,#d5e2fb_1px,transparent_1px)] [background-size:32px_32px] [mask-image:linear-gradient(to_bottom,black,transparent)]"
      />
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_74%_52%,#deebff,transparent_60%)]"
      />
      <div class="mx-auto grid max-w-7xl items-center gap-8 px-5 pt-12 pb-14 sm:px-8 sm:py-18 lg:grid-cols-[0.88fr_1.12fr] lg:gap-10 lg:px-12 lg:py-24">
        <div>
          <div class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white/90 py-1 pr-3.5 pl-2.5 text-sm font-semibold text-neutral-800 shadow-xs">
            <img src="/img/logo.svg" alt="" width="17" height="17">
            OpnForm for ChatGPT
          </div>
          <h1 class="mt-5 max-w-xl text-[clamp(2.5rem,5vw,4.35rem)] leading-[1.04] font-semibold tracking-[-0.055em] text-neutral-950">
            Create forms <span class="text-blue-600 sm:block">in ChatGPT</span>
          </h1>
          <p class="mt-5 max-w-lg text-base leading-7 text-neutral-600 sm:text-lg sm:leading-8">
            Turn a prompt into a contact form, survey, or event registration. The OpnForm plugin gives you a private, interactive draft you can refine in ChatGPT or open in the visual editor.
          </p>
          <div class="mt-7 flex flex-wrap gap-3">
            <UButton
              :to="chatgptPluginUrl"
              external
              size="lg"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              label="Open in ChatGPT"
              class="justify-center rounded-xl px-4 sm:px-5"
            />
            <UButton
              to="#form-examples"
              color="neutral"
              variant="outline"
              size="lg"
              trailing-icon="i-heroicons-arrow-down-20-solid"
              label="See examples"
              class="justify-center rounded-xl bg-white px-4 sm:px-5"
            />
          </div>
          <ul class="mt-6 flex flex-wrap gap-x-5 gap-y-2.5 text-sm font-medium text-neutral-700">
            <li v-for="proof in ['No OpnForm account to start', 'Private until published']" :key="proof" class="flex items-center gap-1.5">
              <UIcon name="i-heroicons-check-circle-20-solid" class="size-4.5 text-emerald-600" />
              {{ proof }}
            </li>
          </ul>
        </div>

        <div class="relative mx-auto w-full max-w-2xl lg:max-w-none">
          <div aria-hidden="true" class="absolute inset-1 rotate-2 rounded-[1.65rem] border border-blue-200 bg-blue-100/55 sm:rounded-[2rem]" />
          <img
            src="/img/pages/chatgpt/chatgpt-hero.webp"
            alt="A ChatGPT prompt asking for a dinner signup form beside the private OpnForm draft it creates"
            width="1536"
            height="1024"
            fetchpriority="high"
            class="relative w-full rounded-[1.4rem] border border-blue-950/10 shadow-xl shadow-blue-950/10 sm:rounded-[1.75rem]"
          >
        </div>
      </div>
    </section>

    <section class="bg-[#101b34] py-14 text-white sm:py-20">
      <div class="mx-auto max-w-7xl px-5 sm:px-8 lg:px-12">
        <h2 class="max-w-3xl text-3xl font-semibold tracking-[-0.04em] !text-white sm:text-5xl">
          How to create a form in ChatGPT
        </h2>
        <ol class="mt-8 grid gap-px overflow-hidden rounded-[1.5rem] border border-white/10 bg-white/10 sm:mt-10 md:grid-cols-3">
          <li v-for="step in steps" :key="step.title" class="bg-[#172542] p-6 sm:p-8">
            <div class="grid size-11 place-items-center rounded-xl bg-white/8 text-blue-200 ring-1 ring-white/10">
              <UIcon :name="step.icon" class="size-5.5" />
            </div>
            <h3 class="mt-5 text-xl font-semibold tracking-tight !text-white">{{ step.title }}</h3>
            <p class="mt-2 text-sm leading-7 text-blue-100/85 sm:text-base">{{ step.description }}</p>
          </li>
        </ol>
      </div>
    </section>

    <section id="form-examples" class="scroll-mt-20 bg-[#f7f9fc] py-14 sm:py-20">
      <div class="mx-auto max-w-7xl px-5 sm:px-8 lg:px-12">
        <div class="mb-7 grid gap-3 sm:mb-10 lg:grid-cols-[1.1fr_0.9fr] lg:items-end lg:gap-10">
          <h2 class="max-w-2xl text-3xl font-semibold tracking-[-0.04em] text-neutral-950 sm:text-5xl">
            See what you can build from a prompt
          </h2>
          <p class="max-w-md text-base leading-7 text-neutral-600 sm:text-lg">
            Pick a use case to see the request you could give ChatGPT and an example of the draft it can build.
          </p>
        </div>
        <ChatgptFormDemo />
      </div>
    </section>

    <section class="border-b border-neutral-200 bg-white px-5 py-14 sm:px-8 sm:py-20 lg:px-12">
      <div class="mx-auto grid max-w-[74rem] items-center gap-8 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
        <div>
          <h2 class="text-3xl font-semibold tracking-[-0.04em] text-neutral-950 sm:text-5xl">Find the responses that matter</h2>
          <p class="mt-4 max-w-md text-base leading-7 text-neutral-600 sm:text-lg sm:leading-8">
            Connect your OpnForm account to search submissions, check response totals, and export the matches for follow-up.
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
            Example prompt
          </p>
          <blockquote class="mt-1 rounded-xl bg-white px-4 py-3 text-sm leading-6 text-neutral-800 shadow-sm sm:text-base">
            “Find guests who requested a vegetarian meal and export their registrations.”
          </blockquote>
          <div class="mt-4 flex items-center gap-3 rounded-xl border border-blue-200/80 bg-blue-100/60 p-3.5 text-neutral-900">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-white text-blue-700">
              <UIcon name="i-heroicons-document-arrow-down" class="size-5" />
            </span>
            <div class="min-w-0">
              <p class="text-sm font-semibold">Matching registrations</p>
              <p class="mt-0.5 text-xs text-neutral-600">CSV export</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="mx-auto grid max-w-7xl gap-6 px-5 py-16 sm:px-8 sm:py-24 lg:grid-cols-[0.75fr_1.25fr] lg:gap-16 lg:px-12">
      <div>
        <h2 class="text-3xl font-semibold tracking-[-0.04em] text-neutral-950 sm:text-4xl">Questions about the plugin</h2>
        <UButton
          to="/mcp#connect"
          variant="link"
          trailing-icon="i-heroicons-arrow-right-20-solid"
          label="Explore other AI assistants"
          class="mt-3 px-0"
        />
      </div>
      <UAccordion
        :items="faqs"
        :ui="{
          item: 'border-neutral-200',
          trigger: 'py-4 text-left text-base font-semibold text-neutral-900',
          body: 'pb-4 text-sm leading-7 text-neutral-600',
        }"
      />
    </section>

    <section class="bg-white px-5 pb-14 sm:px-8 sm:pb-20 lg:px-12">
      <div class="relative isolate mx-auto max-w-[74rem] overflow-hidden rounded-[2rem] bg-blue-700 px-5 py-12 text-center sm:px-8 sm:py-16">
        <div
          aria-hidden="true"
          class="pointer-events-none absolute inset-0 -z-10 opacity-25 [background-image:radial-gradient(circle_at_center,white_1px,transparent_1.5px)] [background-size:22px_22px] [mask-image:linear-gradient(to_right,black,transparent_40%,transparent_60%,black)]"
        />
        <h2 class="mx-auto max-w-2xl text-3xl font-semibold tracking-[-0.04em] !text-white sm:text-5xl">
          Try it with your next form
        </h2>
        <UButton
          :to="chatgptPluginUrl"
          external
          size="lg"
          color="neutral"
          trailing-icon="i-heroicons-arrow-up-right-20-solid"
          label="Open in ChatGPT"
          class="mt-6 rounded-xl bg-white px-5 !text-blue-700 hover:bg-blue-50"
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

useOpnSeoMeta({
  title: 'ChatGPT Form Builder',
  description: 'Create surveys, contact forms, and registrations from a prompt in ChatGPT. Preview a private draft, then connect OpnForm to publish and collect responses.',
})

const steps = [
  {
    title: 'Install OpnForm and describe your form',
    description: 'Select Install plugin in the ChatGPT directory. In your conversation, describe the form’s purpose and the fields you need.',
    icon: 'i-heroicons-chat-bubble-left-right',
  },
  {
    title: 'Preview and refine',
    description: 'Review the private draft in the conversation. Ask for changes, or choose Edit in OpnForm to continue in the form builder.',
    icon: 'i-heroicons-pencil-square',
  },
  {
    title: 'Publish when ready',
    description: 'Connect your OpnForm account to save the form to your workspace. Publish it when you’re ready to collect responses.',
    icon: 'i-heroicons-arrow-up-right',
  },
]

const responseActions = [
  { icon: 'i-heroicons-magnifying-glass', label: 'Search responses' },
  { icon: 'i-heroicons-chart-bar', label: 'View statistics' },
  { icon: 'i-heroicons-arrow-down-tray', label: 'Export CSV' },
]

const faqs = [
  {
    label: 'Do I need an OpnForm account to start?',
    content: 'You can create and preview a private draft without an OpnForm account. Guest drafts are available for seven days. Connect an account to save and publish forms or access your workspace’s submissions.',
  },
  {
    label: 'Will ChatGPT publish my form automatically?',
    content: 'Your draft starts unpublished. Publishing from ChatGPT requires a connected account and your explicit confirmation.',
  },
  {
    label: 'Can I change the form after ChatGPT creates it?',
    content: 'Yes. Ask ChatGPT to revise the draft, or use Edit in OpnForm on the preview to continue in the visual form builder.',
  },
  {
    label: 'Can I use a form I already have?',
    content: 'Yes. Connect your OpnForm account, then ask ChatGPT to find or update an existing form, search its responses, or export submissions.',
  },
]
</script>
