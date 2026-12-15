<template>
  <a
    :href="opnformConfig.links.github_url"
    target="_blank"
    rel="noopener noreferrer"
    class="inline-flex items-center gap-2 rounded-full border border-neutral-200 bg-white px-3.5 py-2 text-sm font-medium text-neutral-800 shadow-xs hover:border-blue-300 hover:no-underline"
  >
    <UIcon name="i-simple-icons-github" class="size-4" aria-hidden="true" />
    GitHub
    <template v-if="stars">
      <UIcon name="i-heroicons-star-solid" class="size-4 text-amber-500" aria-hidden="true" />
      <span class="tabular-nums">{{ stars }}</span>
    </template>
    <UIcon name="i-heroicons-arrow-up-right" class="size-4 text-neutral-500" aria-hidden="true" />
  </a>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

const { publicFormatLocale } = usePublicSite()
const { data } = await useFetch('/api/github-stars', { key: 'opnform-github-stars' })
const stars = computed(() => data.value?.stars?.toLocaleString(publicFormatLocale.value))
</script>
