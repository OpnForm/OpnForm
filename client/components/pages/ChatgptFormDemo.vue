<template>
  <div class="rounded-[1.75rem] bg-white/70 p-1.5 ring-1 ring-blue-950/10 sm:rounded-[2rem] sm:p-2">
    <UTabs
      :items="examples"
      default-value="registration"
      variant="link"
      :ui="{
        root: 'gap-0 rounded-[1.375rem] bg-white shadow-xl shadow-blue-950/8 ring-1 ring-blue-950/8 sm:rounded-[1.5rem]',
        list: 'grid w-full grid-cols-3 self-center rounded-t-[inherit] border-b border-neutral-200 bg-neutral-50 px-2 py-0 sm:px-4',
        trigger: 'min-h-11 min-w-0 justify-center px-1 py-3 text-xs sm:gap-2 sm:px-3 sm:text-sm',
        label: 'whitespace-normal wrap-anywhere',
        leadingIcon: 'hidden sm:inline-block',
        content: 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-500',
      }"
    >
      <template #content="{ item }">
        <div class="grid text-left wrap-anywhere lg:grid-cols-[0.88fr_1.12fr]">
          <div class="flex flex-col border-neutral-200 px-4 py-4 sm:px-8 sm:py-8 lg:border-r">
            <div class="flex items-center gap-2 text-sm font-semibold text-neutral-950">
              <img src="/img/pages/chatgpt/openai-blossom.webp" alt="" width="34" height="34">
              ChatGPT
            </div>

            <div class="mt-4 self-end rounded-2xl rounded-tr-sm bg-neutral-100 px-4 py-3.5 text-sm leading-6 text-neutral-800 sm:mt-6 sm:max-w-[92%]">
              {{ item.prompt }}
            </div>

            <div class="mt-5 flex items-start gap-3 sm:mt-7">
              <div class="grid size-8 shrink-0 place-items-center rounded-lg border border-blue-100 bg-blue-50">
                <img src="/img/logo.svg" alt="" width="17" height="17">
              </div>
              <div>
                <p class="text-sm font-semibold text-neutral-950">OpnForm</p>
                <p class="mt-1 text-sm leading-6 text-neutral-700">{{ publicCopy('chatgptPreviewIntro') }}</p>
              </div>
            </div>
          </div>

          <div class="rounded-b-[inherit] border-t border-blue-100 bg-[#eef4ff] px-4 py-5 sm:px-8 sm:py-6 lg:rounded-bl-none lg:border-t-0">
            <div class="mx-auto max-w-lg">
              <p class="mb-3 flex items-center gap-2 text-xs font-medium text-blue-900">
                <UIcon name="i-heroicons-lock-closed-20-solid" class="size-4" />
                {{ publicCopy('chatgptPreviewTitle') }}
              </p>
              <div class="overflow-hidden rounded-2xl border border-blue-950/10 bg-white shadow-lg shadow-blue-950/5">
                <div class="h-1 bg-linear-to-r from-blue-600 via-blue-400 to-sky-300" />
                <div class="px-5 py-4 sm:px-6 sm:py-5">
                  <p class="text-lg font-semibold tracking-tight text-neutral-950">{{ item.title }}</p>
                  <p class="mt-1 text-xs leading-5 text-neutral-600">{{ item.description }}</p>

                  <div class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2" role="group" :aria-label="publicCopy('chatgptExampleFields')">
                    <div
                      v-for="field in item.fields"
                      :key="field.label"
                      :class="{ 'sm:col-span-2': field.fullWidth }"
                    >
                      <p class="text-xs font-medium text-neutral-800">{{ field.label }}</p>
                      <div class="mt-1 flex min-h-8 items-center justify-between rounded-md border border-neutral-200 bg-neutral-50 px-2.5 py-1 text-xs text-neutral-500">
                        {{ field.placeholder }}
                        <UIcon v-if="field.icon" :name="field.icon" class="size-3.5 shrink-0 text-neutral-500" />
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>
    </UTabs>
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const examples = [
  {
    value: 'registration',
    label: publicCopy('chatgptRegistration'),
    icon: 'i-heroicons-calendar-days',
    prompt: publicCopy('chatgptDinnerPrompt'),
    title: publicCopy('chatgptDinnerTitle'),
    description: publicCopy('chatgptDinnerIntro'),
    fields: [
      { label: publicCopy('fullName'), placeholder: 'Jordan Lee' },
      { label: publicCopy('email'), placeholder: 'jordan@example.com' },
      { label: publicCopy('chatgptDiet'), placeholder: publicCopy('chatgptDietPlaceholder'), fullWidth: true },
    ],
  },
  {
    value: 'feedback',
    label: publicCopy('chatgptFeedback'),
    icon: 'i-heroicons-chat-bubble-left-right',
    prompt: publicCopy('chatgptFeedbackPrompt'),
    title: publicCopy('chatgptFeedbackTitle'),
    description: publicCopy('chatgptFeedbackIntro'),
    fields: [
      { label: publicCopy('chatgptEase'), placeholder: publicCopy('chatgptRating'), icon: 'i-heroicons-chevron-down', fullWidth: true },
      { label: publicCopy('chatgptImprove'), placeholder: publicCopy('chatgptFeedbackPlaceholder'), fullWidth: true },
    ],
  },
  {
    value: 'contact',
    label: publicCopy('chatgptContact'),
    icon: 'i-heroicons-envelope',
    prompt: publicCopy('chatgptContactPrompt'),
    title: publicCopy('chatgptContactTitle'),
    description: publicCopy('chatgptContactIntro'),
    fields: [
      { label: publicCopy('fullName'), placeholder: 'Jordan Lee' },
      { label: publicCopy('chatgptWorkEmail'), placeholder: 'jordan@example.com' },
      { label: publicCopy('chatgptBrief'), placeholder: publicCopy('chatgptBriefPlaceholder'), fullWidth: true },
    ],
  },
]
</script>
