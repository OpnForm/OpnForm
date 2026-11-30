<template>
  <div v-if="suggestedLanguage" class="mx-auto max-w-7xl px-4 pt-4 sm:px-8">
    <div
      :lang="suggestedLanguage.language"
      class="mx-auto flex w-fit max-w-full flex-wrap items-center justify-center gap-x-4 gap-y-1 rounded-xl border border-blue-100 bg-blue-50 px-3 py-2 text-center text-sm"
    >
      <NuxtLink
        :to="localizedPublicPath(route.fullPath, suggestedLanguage.code)"
        :hreflang="suggestedLanguage.language"
        class="inline-flex items-center gap-2 rounded-sm font-semibold text-blue-800 underline underline-offset-4 hover:text-blue-950 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
        @click="rememberLanguage(suggestedLanguage.code, $event)"
      >
        <UIcon name="i-heroicons-globe-alt" class="size-4 shrink-0" aria-hidden="true" />
        {{ suggestedLanguage.suggestion.continue }}
      </NuxtLink>
      <button
        type="button"
        class="cursor-pointer rounded-sm text-neutral-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
        @click="rememberLanguage(defaultPublicLocale)"
      >
        {{ suggestedLanguage.suggestion.stay }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { defaultPublicLocale, getPublicLocale, localizedPublicPath, matchPublicBrowserLocale } from '~/lib/public-site-routes'

const route = useRoute()
const { preferredLanguage, rememberLanguage } = usePublicLanguagePreference()
const browserLanguages = ref([])

onMounted(() => {
  browserLanguages.value = navigator.languages
})

const suggestedLanguage = computed(() => {
  if (route.path !== '/') return null

  const language = getPublicLocale(preferredLanguage.value) ?? matchPublicBrowserLocale(browserLanguages.value)
  return language?.suggestion ? language : null
})
</script>
