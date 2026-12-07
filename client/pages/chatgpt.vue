<template>
  <main class="flex-1 overflow-hidden bg-white">
    <section class="relative isolate bg-linear-to-b from-white via-[#f2f7ff] to-[#eaf2ff]">
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 opacity-60 [background-image:linear-gradient(to_right,#d5e2fb_1px,transparent_1px),linear-gradient(to_bottom,#d5e2fb_1px,transparent_1px)] [background-size:40px_40px] [mask-image:linear-gradient(to_bottom,transparent_10%,black_85%)]"
      />
      <div class="mx-auto max-w-7xl px-5 pt-12 pb-9 sm:px-8 sm:pt-16 sm:pb-12 lg:px-12 lg:pt-20">
        <div class="mx-auto max-w-3xl text-center">
          <div class="inline-flex items-center gap-2 rounded-full border border-blue-950/10 bg-white py-1 pr-3.5 pl-2.5 text-sm font-semibold text-neutral-800 shadow-xs">
            <img src="/img/logo.svg" alt="" width="19" height="19">
            OpnForm for ChatGPT
          </div>
          <h1 class="mt-6 text-[clamp(2.5rem,6.5vw,4.75rem)] leading-[1.04] font-semibold tracking-[-0.06em] text-neutral-950">
            Create forms right <span class="text-blue-600 sm:block">inside ChatGPT</span>
          </h1>
          <p class="mx-auto mt-5 max-w-xl text-base leading-7 text-neutral-600 sm:text-lg sm:leading-8">
            Describe the form you need and preview a private draft in the chat. Refine it with a follow-up, then take it to OpnForm when you’re ready to share.
          </p>
          <div class="mt-7 flex flex-wrap justify-center gap-3">
            <UButton
              :to="pluginUrl"
              external
              size="lg"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              label="Open in ChatGPT"
              class="justify-center rounded-xl px-3.5 sm:px-5"
            />
            <UButton
              to="#form-examples"
              color="neutral"
              variant="outline"
              size="lg"
              trailing-icon="i-heroicons-arrow-down-20-solid"
              label="See examples"
              class="justify-center rounded-xl bg-white px-3.5 sm:px-5"
            />
          </div>
        </div>

        <figure id="form-examples" class="mx-auto mt-10 max-w-5xl scroll-mt-24 sm:mt-12">
          <ChatgptFormDemo />
          <figcaption class="mt-3 text-center text-xs text-neutral-600">Choose an example to explore the prompt and draft.</figcaption>
        </figure>
      </div>
    </section>

    <section class="mx-auto max-w-7xl px-5 py-16 sm:px-8 sm:py-24 lg:px-12">
      <div class="mx-auto max-w-3xl text-center">
        <h2 class="text-3xl font-semibold tracking-[-0.04em] text-neutral-950 sm:text-5xl">From first prompt to published form</h2>
      </div>
      <ol class="mt-8 grid gap-4 sm:mt-12 md:grid-cols-3">
        <li
          v-for="step in steps"
          :key="step.title"
          class="rounded-3xl border border-blue-100 bg-linear-to-b from-blue-50/60 to-white p-6 sm:p-7"
        >
          <div class="grid size-12 place-items-center rounded-xl bg-white text-blue-600 shadow-sm ring-1 ring-blue-100">
            <UIcon :name="step.icon" class="size-5" />
          </div>
          <h3 class="mt-5 text-xl font-semibold tracking-tight text-neutral-950">{{ step.title }}</h3>
          <p class="mt-2 text-sm leading-7 text-neutral-600 sm:text-base">{{ step.description }}</p>
        </li>
      </ol>
    </section>

    <section class="px-5 sm:px-8 lg:px-12">
      <div class="relative isolate mx-auto grid max-w-[74rem] items-center gap-8 overflow-hidden rounded-[2rem] bg-[#0f1c39] p-6 text-white sm:rounded-[2.5rem] sm:p-10 lg:grid-cols-[0.9fr_1.1fr] lg:gap-14 lg:p-14">
        <div
          aria-hidden="true"
          class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_top_right,#244996,transparent_63%)]"
        />
        <div>
          <h2 class="text-3xl font-semibold tracking-[-0.04em] text-white sm:text-5xl">Find the responses that matter</h2>
          <p class="mt-4 max-w-md text-base leading-7 text-blue-100/85 sm:text-lg sm:leading-8">
            Connect your OpnForm account to search submissions, check response totals, and export the matches for follow-up.
          </p>
        </div>
        <div class="rounded-2xl border border-white/15 bg-white/8 p-4 sm:p-6">
          <p class="text-xs font-medium text-blue-200">Example prompt</p>
          <p class="mt-2 text-sm leading-6 sm:text-base">
            “Find guests who requested a vegetarian meal and export their registrations.”
          </p>
          <div class="mt-4 flex items-center gap-3 rounded-xl bg-white p-3.5 text-neutral-900 sm:p-4">
            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700">
              <UIcon name="i-heroicons-arrow-down-tray" class="size-5" />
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
          to="/mcp"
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

    <section class="border-t border-blue-100 bg-blue-50 px-5 py-12 text-center sm:px-8 sm:py-16">
      <h2 class="mx-auto max-w-2xl text-3xl font-semibold tracking-[-0.04em] text-neutral-950 sm:text-4xl">
        Try it with your next form
      </h2>
      <UButton
        :to="pluginUrl"
        external
        size="xl"
        trailing-icon="i-heroicons-arrow-up-right-20-solid"
        label="Open in ChatGPT"
        class="mt-6 rounded-xl px-5"
      />
    </section>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
definePageMeta({
  layout: 'default',
  middleware: ['root-redirect', 'self-hosted'],
})

useOpnSeoMeta({
  title: 'OpnForm for ChatGPT | Create forms in ChatGPT',
  description: 'Create and preview private form drafts in ChatGPT. Connect OpnForm to publish forms, find responses, and export submissions.',
})

const pluginUrl = 'https://chatgpt.com/plugins/plugin_asdk_app_6aec4ee429388191b2a7620e0b936b03'

const steps = [
  {
    title: 'Describe your form',
    description: 'Install the OpnForm plugin in ChatGPT and explain what you’re collecting. You can start with a short prompt.',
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

const faqs = [
  {
    label: 'Do I need an OpnForm account to start?',
    content: 'You can create and preview a temporary draft without an OpnForm account. Connect an account to save and publish forms or access your workspace’s submissions.',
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
