<template>
  <div class="relative isolate mx-auto w-full max-w-2xl lg:max-w-none">
    <div aria-hidden="true" class="absolute inset-1 -z-10 rotate-2 rounded-3xl border border-blue-200 bg-blue-100/70" />
    <div class="relative grid items-center gap-4 rounded-3xl border border-blue-950/10 bg-linear-to-br from-blue-100 via-[#f2f6ff] to-indigo-100 p-4 shadow-xl shadow-blue-950/10 sm:grid-cols-[0.8fr_1.2fr] sm:gap-0 sm:p-8 lg:p-6 xl:p-10">
      <div class="relative rounded-2xl border border-blue-950/5 bg-white px-3 pt-2 pb-3 shadow-lg shadow-blue-950/10 sm:mr-[-1rem] sm:mb-14 sm:-rotate-3 sm:py-4 sm:pr-8 sm:pl-4">
        <p class="flex items-center gap-1 text-sm font-semibold text-neutral-950 sm:text-base">
          <img src="/img/pages/chatgpt/openai-blossom.webp" alt="" width="32" height="32">
          ChatGPT
        </p>
        <p class="mt-1 rounded-xl rounded-tr-sm bg-neutral-100 px-3 py-2 text-sm leading-5 text-neutral-800 sm:mt-3 sm:py-3 sm:leading-6">
          {{ publicCopy('chatgptHeroPrompt') }}
        </p>
        <svg
          aria-hidden="true"
          class="absolute top-full left-[40%] hidden w-1/2 text-blue-500 sm:block"
          viewBox="0 0 90 60"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M4 4v21q0 24 24 24h52" stroke-dasharray="4 5" />
          <path d="m75 43 7 6-7 6" />
        </svg>
      </div>
      <div class="relative overflow-hidden rounded-2xl border border-blue-950/5 bg-white p-4 shadow-xl shadow-blue-950/10 sm:p-5 xl:p-6">
        <div class="flex items-center justify-between gap-2">
          <span class="flex shrink-0 items-center gap-1.5 text-sm font-semibold text-neutral-950">
            <img src="/img/logo.svg" alt="" width="20" height="20">
            OpnForm
          </span>
          <UIcon name="i-heroicons-lock-closed" class="size-4 shrink-0 text-neutral-500" aria-hidden="true" />
          <span class="sr-only">{{ publicCopy('privatePreview') }}</span>
        </div>
        <p class="mt-3 text-lg leading-tight font-semibold tracking-tight text-neutral-950 sm:mt-5 sm:text-xl">
          {{ publicCopy('chatgptHeroForm') }}
        </p>
        <div v-for="field in fields" :key="field.label" class="mt-3 space-y-1">
          <p class="text-xs font-medium text-neutral-800">{{ field.label }}</p>
          <p class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-xs text-neutral-600 wrap-anywhere">{{ field.value }}</p>
        </div>
        <span class="mt-4 flex items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-2 py-2.5 text-center text-sm font-medium text-white">
          {{ publicCopy('chatgptHeroSubmit') }}
          <UIcon name="i-heroicons-arrow-right-20-solid" class="size-4 shrink-0" />
        </span>
      </div>
    </div>
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()

const fields = [
  { label: publicCopy('fullName'), value: 'Alex Martin' },
  { label: publicCopy('email'), value: 'alex@example.com' },
]
</script>
