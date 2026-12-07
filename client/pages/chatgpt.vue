<template>
  <main>
    <section class="bg-linear-to-b from-blue-50 to-white px-6 py-16 sm:py-24">
      <div class="mx-auto grid max-w-6xl items-center gap-10 lg:grid-cols-2">
        <div>
          <p class="font-semibold text-blue-700">OpnForm for ChatGPT</p>
          <h1 class="mt-4 text-4xl font-semibold tracking-tight text-neutral-950 sm:text-6xl">
            Create forms in ChatGPT
          </h1>
          <p class="mt-5 max-w-xl text-lg leading-8 text-neutral-600">
            Describe your form and preview a private draft in the conversation.
            Connect your OpnForm account when you're ready to save and publish it.
          </p>
          <UButton
            :to="pluginUrl"
            size="xl"
            trailing-icon="i-heroicons-arrow-up-right-20-solid"
            label="Open in ChatGPT"
            class="mt-8"
          />
        </div>
        <div class="rounded-3xl border border-blue-100 bg-white p-6 shadow-sm sm:p-8">
          <p class="text-sm font-semibold text-neutral-500">Example prompt</p>
          <p class="mt-3 rounded-xl bg-blue-50 p-4 text-neutral-800">
            Create an event registration form with name, email, and dietary preferences. Keep it as a draft.
          </p>
          <div class="mt-6 border-t border-neutral-200 pt-6">
            <h2 class="text-xl font-semibold text-neutral-950">Event registration</h2>
            <ul class="mt-4 space-y-3">
              <li
                v-for="field in ['Name', 'Email', 'Dietary preferences']"
                :key="field"
                class="rounded-lg border border-neutral-200 px-4 py-3 text-sm text-neutral-700"
              >
                {{ field }}
              </li>
            </ul>
          </div>
        </div>
      </div>
    </section>
    <section class="mx-auto max-w-6xl px-6 py-12 sm:py-16">
      <h2 class="text-3xl font-semibold tracking-tight text-neutral-950">From draft to responses</h2>
      <dl class="mt-6 grid gap-5 md:grid-cols-3">
        <div
          v-for="step in steps"
          :key="step.title"
          class="rounded-2xl border border-neutral-200 p-6"
        >
          <dt class="font-semibold text-neutral-950">{{ step.title }}</dt>
          <dd class="mt-2 leading-7 text-neutral-600">{{ step.description }}</dd>
        </div>
      </dl>
    </section>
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
  { title: 'Install and describe your form', description: 'Open OpnForm in ChatGPT and ask for a contact form, survey, or event registration. Preview the private draft and ask for changes.' },
  { title: 'Connect and publish', description: 'Connect an OpnForm account to save the form to your workspace and publish it when it’s ready.' },
  { title: 'Work with responses', description: 'Ask ChatGPT to search responses, show submission statistics, or export matching submissions from your connected account.' },
]
</script>
