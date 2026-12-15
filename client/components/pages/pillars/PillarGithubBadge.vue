<template>
  <a
    :href="opnformConfig.links.github_url"
    target="_blank"
    rel="noopener noreferrer"
    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-neutral-200 bg-white px-4 py-2.5 text-base font-medium text-neutral-800 shadow-xs hover:border-blue-300 hover:bg-blue-50 hover:no-underline max-sm:w-full"
  >
    <UIcon name="i-simple-icons-github" class="size-5" aria-hidden="true" />
    GitHub
    <span v-if="stars" class="ml-1 inline-flex items-center gap-1.5 border-l border-neutral-200 pl-3">
      <UIcon name="i-heroicons-star-solid" class="size-4 text-amber-500" aria-hidden="true" />
      <span class="tabular-nums">{{ stars }}</span>
    </span>
    <UIcon name="i-heroicons-arrow-up-right" class="size-4 text-neutral-500" aria-hidden="true" />
  </a>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

const { publicFormatLocale } = usePublicSite()
const { data } = await useFetch('/api/github-stars', { key: 'opnform-github-stars' })
const stars = computed(() => data.value?.stars?.toLocaleString(publicFormatLocale.value))
</script>
