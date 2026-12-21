<template>
  <aside class="flex flex-col items-start gap-6 rounded-[23px] bg-[#f1f7ff] p-6 md:flex-row md:items-center md:p-[34px]">
    <img src="/img/logo.svg" width="46" height="46" class="shrink-0" alt="" />
    <div>
      <h3 class="text-[23px] leading-[1.23] font-semibold tracking-[-0.03em]">{{ publicCopy('builtWithOpnform') }}</h3>
      <slot />
      <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm font-medium">
        <span class="inline-flex items-center gap-2">
          <img src="/img/pages/enterprise/eu.svg" alt="" width="22" height="15" class="rounded-xs" />
          {{ publicCopy('euHosting') }}
        </span>
        <NuxtLink :to="publicPath({ name: 'open-source-form-builder' })" class="inline-flex items-center gap-2">
          <UIcon name="i-heroicons-code-bracket" class="size-5 text-blue-600" />
          {{ publicCopy('featureOpenSource') }}
        </NuxtLink>
        <NuxtLink :to="publicPath({ name: 'self-hosted-form-builder' })" class="inline-flex items-center gap-2">
          <UIcon name="i-heroicons-cloud" class="size-5 text-blue-600" />
          {{ publicCopy('selfHostable') }}
        </NuxtLink>
      </div>
    </div>
    <NuxtLink :to="publicPath({ name: 'open-source-form-builder' })" class="inline-flex shrink-0 items-center gap-1 font-medium text-blue-600">
      {{ publicCopy('exploreOpenSource') }}
      <UIcon name="i-heroicons-arrow-right" class="size-4" />
    </NuxtLink>
  </aside>
</template>

<script setup>
const { publicCopy, publicPath } = usePublicSite()
</script>
