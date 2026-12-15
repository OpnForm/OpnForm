import { defineCollection, defineContentConfig } from '@nuxt/content'
import { defaultPublicLocale, getIntegrationCollection, publicSiteLocales } from './lib/public-site-routes.js'

const translatedCollections = publicSiteLocales
  .filter(locale => locale.code !== defaultPublicLocale && locale.coverage === 'full')
  .map(({ code }) => [getIntegrationCollection(code), defineCollection({
    source: { include: `integrations/${code}/*.md`, prefix: `/${code}/integrations` },
    type: 'page',
  })])

export default defineContentConfig({
  collections: {
    features: defineCollection({
      source: 'features/*.md',
      type: 'page',
    }),
    integrations: defineCollection({
      source: 'integrations/*.md',
      type: 'page',
    }),
    ...Object.fromEntries(translatedCollections),
  },
})
