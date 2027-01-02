<template>
  <div>
    <section class="relative">
      <div class="relative z-2 px-4 pt-9 pb-3 sm:px-12 sm:py-16">
        <SiteHero>
          <template #title>{{ publicCopy('connectOpnformToYourWorkflow') }}</template>
          <template #description>{{ publicCopy('sendResponsesInstantlyToYourToolsAutomatefd13f3') }}</template>
          <template #actions>
            <SiteButton
              :to="publicPath({ name: authenticated ? 'forms-create' : 'forms-create-guest' })"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              :label="publicCopy('createAForm')"
            />
            <SiteButton
              :to="publicPath({ name: 'pricing' })"
              variant="outline"
              color="neutral"
              :label="publicCopy('viewPricing5c1258')"
            />
          </template>
        </SiteHero>
      </div>
      <div class="pointer-events-none absolute inset-0 h-full w-full bg-linear-to-b from-white from-35% via-blue-50 via-60% to-white to-85%" />
    </section>

    <div class="px-4 sm:px-8 lg:px-12">
      <ChatgptPluginPromo />
    </div>

    <section class="px-4 pb-12 sm:px-8 sm:pb-16 lg:px-12">
      <div class="mx-auto max-w-7xl">
        <div
          v-if="isLoading"
          class="mt-6 grid gap-3 sm:mt-10 sm:gap-5 sm:grid-cols-2 lg:grid-cols-3"
        >
          <USkeleton
            v-for="index in 6"
            :key="index"
            class="h-60 rounded-3xl"
          />
        </div>

        <div
          v-else-if="sortedIntegrations.length"
          class="mt-6 grid gap-3 sm:mt-10 sm:gap-5 sm:grid-cols-2 lg:grid-cols-3"
        >
          <IntegrationCard
            v-for="integration in sortedIntegrations"
            :key="integration.slug"
            :integration="integration"
          />
        </div>

        <div
          v-else
          class="mt-12 rounded-[28px] border border-neutral-200 bg-neutral-50 p-5 sm:p-8 text-center"
        >
          <h3 class="text-xl font-semibold text-neutral-950">
            {{ publicCopy('noIntegrationsFound') }}
          </h3>
          <p class="mt-2 text-neutral-600">
            {{ publicCopy('integrationGuidesWillAppearHereOnceThey') }}
          </p>
        </div>
      </div>
    </section>

    <section class="border-y border-neutral-200 bg-neutral-50 px-4 py-9 sm:px-8 sm:py-16 lg:px-12">
      <div class="mx-auto max-w-4xl text-center">
        <p class="text-sm font-semibold uppercase tracking-[0.16em] text-blue-600">
          {{ publicCopy('needHelp') }}
        </p>
        <SiteSectionTitle compact class="mt-3">
          {{ publicCopy('wantHelpConnectingYourTools') }}
        </SiteSectionTitle>
        <p class="mx-auto mt-4 max-w-2xl text-base leading-7 text-neutral-600">
          {{ publicCopy('visitOurHelpCenterForDetailedDocumentation') }}
        </p>
        <UButton
          :label="publicCopy('openHelpCenter')"
          trailing-icon="i-heroicons-arrow-up-right-20-solid"
          class="mt-8"
          size="lg"
          @click="crisp.openHelpdesk()"
        />
      </div>
    </section>

    <OpenFormFooter />
  </div>
</template>

<script setup>
import { filterPublishedIntegrations, sortIntegrations } from '~/lib/integrations.js'
import { getIntegrationCollection } from '~/lib/public-site-routes.js'

const { publicCopy, publicPath, publicLocale } = usePublicSite()

defineRouteRules({
  swr: 3600,
})

useOpnSeoMeta({
  title: publicCopy('integrations'),
  description: publicCopy('connectOpnformWithNotificationAutomationPaymentAnd'),
})

const crisp = useCrisp()
const { isAuthenticated: authenticated } = useIsAuthenticated()

const { data: integrations, pending: isLoading } = await useAsyncData(`integrations-list-${publicLocale.value}`, () => {
  return queryCollection(getIntegrationCollection(publicLocale.value)).all().then((documents) => {
    return filterPublishedIntegrations(documents).sort(sortIntegrations)
  })
})

const sortedIntegrations = computed(() => integrations.value ?? [])

const integrationsSchema = computed(() => buildSchemaGraph([
  buildCollectionPageSchema({
    name: publicCopy('integrations'),
    description: publicCopy('connectOpnformWithNotificationAutomationPaymentAnd'),
    path: publicPath({ name: 'integrations' }),
  }),
  buildBreadcrumbSchema([
    { name: publicCopy('home'), path: publicPath({ name: 'index' }) },
    { name: publicCopy('integrations'), path: publicPath({ name: 'integrations' }) },
  ]),
  buildItemListSchema(
    sortedIntegrations.value.map((integration) => ({
      name: integration.title,
      path: publicPath({ name: 'integrations-slug', params: { slug: integration.slug } }),
    })),
    {
      path: publicPath({ name: 'integrations' }),
      name: publicCopy('integrations'),
    },
  ),
]))

useJsonLd('integrations-schema', integrationsSchema)
</script>
