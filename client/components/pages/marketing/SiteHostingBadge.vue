<template>
  <a
    href="#data-residency"
    class="inline-flex max-w-full items-center gap-2 rounded-full border border-neutral-200 bg-white px-3 py-1.5 text-center text-sm font-medium text-neutral-800 shadow-xs transition-colors hover:border-blue-300 hover:text-blue-700 max-[375px]:text-xs"
  >
    <img src="/img/pages/enterprise/eu.svg" width="21" height="14" alt="" class="shrink-0 rounded-xs" />
    <span class="text-balance"><slot>{{ publicCopy('hostedInFrance') }}</slot></span>
    <UIcon name="i-heroicons-arrow-down" class="size-4 shrink-0" aria-hidden="true" />
  </a>
</template>

<script setup>
const { publicCopy } = usePublicSite()
</script>
