<template>
  <AppProvider>
    <div
      id="app"
      class="bg-white dark:bg-notion-dark"
    >
      <NuxtLoadingIndicator color="#2563eb" />
      <NuxtLayout>
        <NuxtPage />
      </NuxtLayout>

      <!-- Third-party services and modals - only load when not on public form pages -->
      <ClientOnly v-if="!isPublicFormPage">
        <div
          v-if="authStore.isImpersonating"
          class="fixed z-[9999] left-0 bottom-0 p-4" id="admin-actions"
        >
          <UFieldGroup size="sm">
            <LazyToolsStopImpersonation />
          </UFieldGroup>
        </div>

        <LazyVendorClarity v-if="vendorsReady && authStore.token && config.public.clarityProjectId" />
        <LazyVendorFeatureBase v-if="vendorsReady && authStore.token && config.public.featureBaseOrganization" />
        <LazyQuickRegister v-if="appStore.quickLoginModal || appStore.quickRegisterModal || appStore.isUnauthorizedError" />
      </ClientOnly>
    </div>
  </AppProvider>
</template>

<script setup>
import { getPublicPageLocales, isIndexablePublicSitePath, getPublicLocalePrefix, localizedPublicPath, defaultPublicLocale, getPublicLocale } from '~/lib/public-site-routes'
import { resolveCanonicalBaseUrl } from '~/composables/useOpnSeoMeta'

const vendorsReady = ref(false)
let vendorTimer
onMounted(() => { vendorTimer = setTimeout(() => { vendorsReady.value = true }, 1500) })
onBeforeUnmount(() => clearTimeout(vendorTimer))
const appStore = useAppStore()
const authStore = useAuthStore()
const config = useRuntimeConfig()
const route = useRoute()
const { locale } = useI18n()
const { publicCopy } = usePublicSite()
const { branding, appName } = useInstanceBranding()
const isSelfHosted = useFeatureFlag('self_hosted')
const siteUrl = resolveCanonicalBaseUrl().replace(/\/+$/, '')

useHead(() => {
  if (!siteUrl || isSelfHosted || !isIndexablePublicSitePath(route.path)) return {}
  const variants = getPublicPageLocales(route.path)
  const code = getPublicLocalePrefix(route.path) || defaultPublicLocale
  if (variants.length < 2 || !variants.some(item => item.code === code)) return {}

  const path = route.path.replace(/\/$/, '') || '/'
  return {
    link: variants.map(item => ({
      rel: 'alternate',
      hreflang: item.language,
      href: siteUrl + localizedPublicPath(path, item.code),
    })),
    meta: variants.map(item => ({
      key: `locale-${item.code}`,
      property: item.code === code ? 'og:locale' : 'og:locale:alternate',
      content: item.format.replace('-', '_'),
    })),
  }
})

// Check if current page is a public form page (for performance optimization)
const isPublicFormPage = computed(() => route.name === 'forms-slug')

// SEO and head configuration
const isPublicSitePage = computed(() => getPublicPageLocales(route.path).length > 0)
useOpnSeoMeta({
  title: () => isPublicSitePage.value
    ? publicCopy('freeOnlineFormBuilderWithUnlimitedResponses')
    : 'Free Form Builder with Unlimited Submissions',
  description: () => isPublicSitePage.value
    ? publicCopy('buildBeautifulOnlineFormsWithOpnformCreate')
    : 'Build beautiful, powerful forms for free with OpnForm. Unlimited submissions, rich features, and seamless integrations — fully open-source and easy to use.',
  ogImage: "/img/social-preview.jpg",
  robots: () => {
    return config.public.env === "production" ? null : "noindex, nofollow"
  },
})

useHead({
  titleTemplate: (titleChunk) => {
    return titleChunk ? `${titleChunk} - ${appName.value}` : appName.value
  },
  meta: [
    {
      name: 'mobile-web-app-capable',
      content: 'yes'
    },
    {
      name: 'apple-mobile-web-app-status-bar-style',
      content: 'black-translucent'
    },
  ],
  link: computed(() => {
    const favicon = branding.value.favicon_url
    const links = [{ rel: 'apple-touch-icon', type: 'image/png', href: favicon || '/favicon.ico' }]
    if (favicon && !isPublicFormPage.value) links.push({ rel: 'icon', href: favicon })
    if (favicon) links.push({ rel: 'manifest', href: '/api/instance.webmanifest' })
    return links
  }),
  htmlAttrs: () => ({
    dir: 'ltr',
    lang: getPublicLocale(getPublicLocalePrefix(route.path))?.language || locale.value
  })
})
</script>
