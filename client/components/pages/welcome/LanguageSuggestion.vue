<template>
  <Transition
    enter-active-class="motion-safe:transition motion-safe:duration-200 motion-safe:ease-out"
    enter-from-class="motion-safe:translate-y-2 motion-safe:opacity-0"
    leave-active-class="motion-safe:transition motion-safe:duration-200 motion-safe:ease-in"
    leave-to-class="motion-safe:translate-y-2 motion-safe:opacity-0"
  >
    <div
      v-if="visible"
      ref="card"
      :lang="suggestedLanguage.language"
      class="fixed inset-x-0 z-30 mx-auto flex w-fit max-w-[calc(100%-1.5rem)] items-center gap-1 rounded-2xl border border-neutral-200 bg-white p-1.5 shadow-lg shadow-neutral-900/10 sm:bottom-6"
      :class="appStore.crispEnabled ? 'bottom-[calc(6rem+env(safe-area-inset-bottom))]' : 'bottom-[calc(1rem+env(safe-area-inset-bottom))]'"
    >
      <NuxtLink
        :to="localizedPublicPath(route.fullPath, suggestedLanguage.code)"
        :hreflang="suggestedLanguage.language"
        class="group flex items-center gap-2.5 rounded-xl py-1 pr-2 pl-1 text-sm font-semibold text-neutral-900 transition-colors hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-blue-600"
        @click="rememberLanguage(suggestedLanguage.code, $event)"
      >
        <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-neutral-50 text-xl" aria-hidden="true">
          {{ suggestedLanguage.flag }}
        </span>
        {{ suggestedLanguage.suggestion.continue }}
        <UIcon name="i-heroicons-arrow-right" class="size-4 shrink-0 text-blue-600 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" aria-hidden="true" />
      </NuxtLink>
      <span class="h-5 w-px bg-neutral-200" aria-hidden="true" />
      <button
        type="button"
        :aria-label="suggestedLanguage.suggestion.dismiss"
        class="grid size-10 shrink-0 cursor-pointer place-items-center rounded-xl text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900 focus-visible:outline-2 focus-visible:outline-blue-600"
        @click="dismiss"
      >
        <UIcon name="i-heroicons-x-mark" class="size-5" aria-hidden="true" />
      </button>
    </div>
  </Transition>
</template>

<script setup>
import { useDocumentVisibility, useElementHover, useFocusWithin, useStorage, useTimeout } from '@vueuse/core'
import { getPublicLocale, localizedPublicPath, matchPublicBrowserLocale } from '~/lib/public-site-routes'

const route = useRoute()
const appStore = useAppStore()
const { preferredLanguage, rememberLanguage } = usePublicLanguagePreference()
const dismissedUntil = useStorage('opnform:language-suggestion-dismissed-until', 0, undefined, {
  initOnMounted: true,
  writeDefaults: false,
})
const ready = useTimeout(1000)

function dismiss() {
  dismissedUntil.value = Date.now() + 7 * 24 * 60 * 60 * 1000
}

const suggestedLanguage = computed(() => {
  if (route.path !== '/' || !ready.value || dismissedUntil.value > Date.now()) return null

  const language = getPublicLocale(preferredLanguage.value) ?? matchPublicBrowserLocale(navigator.languages)
  return language?.suggestion ? language : null
})

const card = useTemplateRef('card')
const hovered = useElementHover(card)
const { focused } = useFocusWithin(card)
const visibility = useDocumentVisibility()
const timedOut = ref(false)
const visible = computed(() => suggestedLanguage.value && !appStore.crisp.chatOpened && !timedOut.value)

watchEffect((onCleanup) => {
  if (!visible.value || hovered.value || focused.value || visibility.value !== 'visible') return

  const timer = setTimeout(() => {
    timedOut.value = true
  }, 20_000)
  onCleanup(() => clearTimeout(timer))
})
</script>
