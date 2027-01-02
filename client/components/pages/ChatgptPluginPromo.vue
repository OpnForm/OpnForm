<template>
  <aside class="ai-promo relative isolate mx-auto my-6 flex max-w-5xl flex-col gap-4 overflow-hidden rounded-3xl border border-indigo-100 p-5 sm:my-8 sm:gap-6 sm:p-8 md:flex-row md:items-center md:gap-10 lg:px-10">
    <div aria-hidden="true" class="relative flex shrink-0 items-center pl-1 lg:pl-3">
      <span class="grid size-12 -rotate-10 place-items-center rounded-2xl bg-white shadow-lg shadow-indigo-950/10 ring-1 ring-blue-950/5 sm:size-16 sm:rounded-[1.25rem]">
        <img src="/img/logo.svg" alt="" width="34" height="34" class="size-7 sm:size-9">
      </span>
      <span class="-ml-2 grid size-12 translate-y-1 rotate-8 place-items-center rounded-2xl bg-white shadow-lg shadow-indigo-950/10 ring-1 ring-blue-950/5 sm:size-16 sm:rounded-[1.25rem]">
        <img src="/img/pages/chatgpt/openai-blossom.webp" alt="" width="56" height="56" class="size-11 sm:size-14">
      </span>
      <UIcon name="i-heroicons-sparkles-20-solid" class="mb-7 ml-3 size-5 text-indigo-500 sm:mb-10 md:absolute md:-top-5 md:-right-5" />
    </div>

    <div class="min-w-0 flex-1">
      <h2 class="text-balance text-xl leading-tight font-semibold tracking-tight text-neutral-950 sm:text-2xl">
        {{ publicCopy('chatgptPluginHeadline') }}
      </h2>
      <p class="mt-2 max-w-[42rem] text-pretty text-[15px] leading-6 text-slate-600 sm:text-base">
        {{ publicCopy('chatgptPluginDescription') }}
      </p>
      <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1">
        <UButton
          :to="publicPath({ name: 'form-builder-for-chatgpt' })"
          class="min-h-11 justify-center rounded-xl bg-slate-950 px-4 text-white hover:bg-slate-800 max-sm:w-full"
          :ui="{ label: 'whitespace-normal' }"
          color="neutral"
          trailing-icon="i-heroicons-arrow-right-20-solid"
          :label="publicCopy('chatgptBrand')"
        />
        <UButton
          :to="publicPath({ name: 'mcp' })"
          variant="link"
          class="min-h-11 justify-center px-0 text-indigo-700 hover:text-indigo-900 max-sm:w-full"
          :ui="{ label: 'whitespace-normal' }"
          trailing-icon="i-heroicons-arrow-right-20-solid"
          :label="publicCopy('chatgptOtherAssistants')"
        />
      </div>
    </div>
  </aside>
</template>

<script setup>
const { publicCopy, publicPath } = usePublicSite()
</script>

<style scoped>
.ai-promo {
  background:
    radial-gradient(ellipse at 4% 0%, #d7e9ff 0%, transparent 50%),
    radial-gradient(ellipse at 92% 105%, #e6deff 0%, transparent 55%),
    linear-gradient(115deg, #f3f6ff, #fdfaff 60%, #f8f6ff);
}
</style>
