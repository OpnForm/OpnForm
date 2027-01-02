<template>
  <div v-if="alternatives.length && !isSelfHosted">
    <NuxtLink
      v-if="alternatives.length === 1"
      :to="alternatives[0].target"
      :lang="alternatives[0].language"
      :hreflang="alternatives[0].language"
      class="inline-flex items-center gap-2 whitespace-nowrap text-sm font-medium hover:underline"
      @click="rememberLanguage(alternatives[0].code, $event)"
    >
      <span aria-hidden="true">{{ alternatives[0].flag }}</span>
      {{ alternatives[0].name }}
    </NuxtLink>

    <details v-else :key="route.fullPath" class="group relative w-fit">
      <summary
        class="flex cursor-pointer list-none items-center gap-2 rounded-md text-sm font-medium hover:underline focus-visible:outline-2 focus-visible:outline-blue-600"
        :aria-label="publicCopy('publicLanguage')"
      >
        <span aria-hidden="true">{{ currentLanguage.flag }}</span>
        <span :lang="currentLanguage.language">{{ currentLanguage.name }}</span>
        <UIcon name="i-heroicons-chevron-down" class="size-3.5 shrink-0 group-open:rotate-180" />
      </summary>
      <ul
        class="absolute bottom-full left-0 z-30 mb-2 min-w-max rounded-lg border border-neutral-200 bg-white py-1 text-neutral-800 shadow-lg"
      >
        <li v-for="item in alternatives" :key="item.code">
          <NuxtLink
            :to="item.target"
            :lang="item.language"
            :hreflang="item.language"
            class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-neutral-100 focus-visible:outline-2 focus-visible:outline-blue-600"
            @click="rememberLanguage(item.code, $event)"
          >
            <span aria-hidden="true">{{ item.flag }}</span>
            {{ item.name }}
          </NuxtLink>
        </li>
      </ul>
    </details>
  </div>
</template>

<script setup>
import { getPublicLocale, getPublicPageLocales, localizedPublicPath } from '~/lib/public-site-routes'

const route = useRoute()
const { publicCopy, publicLocale } = usePublicSite()
const { rememberLanguage } = usePublicLanguagePreference()
const isSelfHosted = useFeatureFlag('self_hosted')
const currentLanguage = computed(() => getPublicLocale(publicLocale.value))
// URL fragments only reach the browser. Add them after hydration so links keep the section on reload.
const mounted = useMounted()
const switchPath = computed(() => mounted.value ? route.fullPath : route.fullPath.split('#')[0])
const alternatives = computed(() => getPublicPageLocales(route.path)
  .filter(item => item.code !== publicLocale.value)
  .map(item => ({ ...item, target: localizedPublicPath(switchPath.value, item.code) })))
</script>
