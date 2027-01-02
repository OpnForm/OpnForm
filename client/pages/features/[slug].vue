<template>
  <main class="min-w-0 flex-1 bg-white text-slate-900 wrap-anywhere">
    <section class="mx-auto grid w-[91%] max-w-280 items-center gap-9 pt-10 pb-12 lg:grid-cols-[0.92fr_1.08fr] lg:gap-[6%] lg:pt-17 lg:pb-[78px]">
      <div>
        <NuxtLink :to="publicPath({ name: 'features' })" class="inline-flex items-center gap-1 font-medium text-blue-600">
          <UIcon name="i-heroicons-arrow-left" class="size-4" />
          {{ publicCopy('allFeatures') }}
        </NuxtLink>
        <h1 class="mt-4 mb-4 text-[clamp(2.5rem,4.7vw,4.25rem)] leading-[1.08] font-semibold tracking-[-0.04em] text-balance sm:mt-6 sm:mb-4.5">
          {{ feature.title }}
        </h1>
        <h2 class="text-[clamp(1.375rem,2.1vw,1.875rem)] leading-[1.22] font-semibold tracking-[-0.025em] text-balance">
          {{ feature.benefit }}
        </h2>
        <p class="mt-4 text-base leading-[1.6] text-[#526079] sm:text-[17px]">{{ feature.description }}</p>
        <div class="mt-6.5 mb-3 flex flex-wrap items-center gap-4 sm:gap-5.5">
          <SiteButton
            :to="createFormTarget"
            :label="publicCopy('getStartedForFree')"
            trailing-icon="i-heroicons-arrow-right"
            class="max-sm:w-auto"
          />
          <a href="#setup" class="inline-flex items-center gap-1 font-medium text-blue-600">
            {{ publicCopy('howItWorks') }}
            <UIcon name="i-heroicons-arrow-down" class="size-4" />
          </a>
        </div>
        <small class="block text-sm text-slate-500">{{ feature.availability }}</small>
      </div>
      <FeatureDemo :key="feature.path" :demo="feature.demo" />
    </section>

    <ContentRenderer :value="feature" class="feature-content mx-auto w-[90%] max-w-[1090px] border-t border-slate-200" />
    <MarketingCtaPanel
      :eyebrow="publicCopy('unlimitedFormsSubmissions')"
      :title="publicCopy('buildYourFirstFormToday')"
      :description="publicCopy('chooseManagedCloudHostingInFranceOr')"
    >
      <SiteButton inverse :to="createFormTarget" :label="publicCopy('createAFreeForm')" />
      <SiteButton
        color="neutral"
        :to="opnformConfig.links.self_hosting"
        target="_blank"
        :label="publicCopy('viewSelfHostingDocs')"
        trailing-icon="i-heroicons-arrow-up-right"
        class="bg-blue-950 text-white hover:bg-blue-900"
      />
    </MarketingCtaPanel>
    <OpenFormFooter :show-cta="false" />
  </main>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'
import { getFeatureCollection, localizedPublicPath } from '~/lib/public-site-routes.js'

definePageMeta({ key: route => route.path })
const { publicLocale, publicLanguage, publicCopy, publicPath } = usePublicSite()
const { isAuthenticated } = useIsAuthenticated()
const mounted = useMounted()
const createFormTarget = computed(() => publicPath({ name: mounted.value && isAuthenticated.value ? 'forms-create' : 'forms-create-guest' }))
const route = useRoute()
const path = localizedPublicPath(`/features/${route.params.slug}`, publicLocale.value)
const { data: feature, error } = await useAsyncData(`feature-${path}`, () =>
  queryCollection(getFeatureCollection(publicLocale.value)).path(path).first(),
)

if (error.value) throw error.value
if (!feature.value) throw createError({ statusCode: 404 })

provide('featureDemo', feature.value.demo)
const { title, description, seo, demo } = feature.value
useOpnSeoMeta({
  title: seo.title,
  description,
  ogImage: `${resolveCanonicalBaseUrl().replace(/\/+$/, '')}/img/pages/features/${demo.scene}.webp`,
})
useJsonLd('feature-schema', buildSchemaGraph([
  buildOrganizationSchema(),
  buildWebsiteSchema(),
  useFormBuilderAppSchema(description),
  { ...buildWebPageSchema({ name: title, description, path }), inLanguage: publicLanguage.value },
  buildBreadcrumbSchema([
    { name: publicCopy('home'), path: publicPath({ name: 'index' }) },
    { name: publicCopy('features'), path: publicPath({ name: 'features' }) },
    { name: title, path },
  ]),
]))
</script>

<style scoped>
.feature-content :deep(section) {
  padding-block: clamp(40px, 6vw, 68px);
}
.feature-content :deep(section + section) {
  border-top: 1px solid #e6ebf2;
}
.feature-content :deep(h2) {
  font-size: clamp(30px, 3vw, 42px);
  font-weight: 600;
  letter-spacing: -0.04em;
  line-height: 1.13;
  text-wrap: balance;
}
.feature-content :deep(small) {
  display: block;
  margin-bottom: 13px;
  color: #155dfc;
  font-size: 15px;
  font-weight: 500;
}
.feature-content :deep(p) {
  margin-top: 12px;
  color: #526079;
  font-size: 16px;
  line-height: 1.6;
}
.feature-content :deep(p a) {
  color: #155dfc;
  text-decoration: underline;
}
.feature-content :deep(p code) {
  padding: 0.1em 0.3em;
  background-color: #f1f5f9;
  border-radius: 0.3em;
  color: #1e293b;
  font-size: 0.9em;
}
</style>
