<template>
  <div class="grid items-center gap-6 lg:grid-cols-2 lg:gap-10">
    <div class="mx-auto max-w-lg">
      <p class="text-base font-medium text-blue-600">
        {{ publicCopy('securityCompliance') }}
      </p>
      <SiteSectionTitle class="my-3 sm:my-4">
        {{ title }}
      </SiteSectionTitle>
      <p class="text-base leading-6 sm:text-lg sm:leading-7 text-neutral-600">
        {{ description }}
      </p>
      <ul class="mt-5 space-y-3 text-sm sm:mt-6 sm:text-base font-medium text-pretty text-neutral-800">
        <li class="flex items-start gap-3">
          <Icon name="i-heroicons-lock-closed" class="mt-0.5 size-5 shrink-0 text-blue-600" aria-hidden="true" />
          {{ publicCopy('enterpriseResponseEncryption') }}
        </li>
        <li class="flex items-start gap-3">
          <Icon name="i-heroicons-paper-clip" class="mt-0.5 size-5 shrink-0 text-blue-600" aria-hidden="true" />
          {{ publicCopy('enterpriseFileEncryption') }}
        </li>
      </ul>
    </div>

    <div class="relative -mx-2 sm:mx-auto sm:w-full sm:max-w-140" aria-hidden="true">
      <picture>
        <source
          media="(prefers-reduced-motion: no-preference)"
          srcset="/img/pages/enterprise/paris.svg#pulse"
        />
        <img
          src="/img/pages/enterprise/paris.svg"
          width="560"
          height="416"
          alt=""
          loading="lazy"
          class="w-full mask-[radial-gradient(ellipse_closest-side,black_72%,transparent)]"
        />
      </picture>
      <div class="absolute inset-x-0 top-[80%] flex justify-center">
        <div class="inline-flex items-center gap-2 rounded-xl border border-neutral-200 bg-white px-3 py-2 text-sm whitespace-nowrap shadow-md shadow-neutral-950/5 max-[360px]:text-xs sm:gap-3 sm:px-5 sm:py-3 sm:text-base">
          <span class="french-flag h-4 w-6 rounded-sm sm:h-5 sm:w-7.5"></span>
          <span class="font-semibold text-neutral-950">OpnForm Cloud</span>
          <span class="text-neutral-600">{{ publicCopy('enterpriseParisLabel') }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, required: true },
})

const { publicCopy } = usePublicSite()
</script>

<style scoped>
.french-flag {
  background: linear-gradient(to right, #002395 33.33%, white 33.33% 66.67%, #ed2939 66.67%);
  box-shadow: inset 0 0 0 1px rgb(0 0 0 / 6%);
}
</style>
