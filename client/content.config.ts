import { defineCollection, defineContentConfig, z } from '@nuxt/content'
import { defaultPublicLocale, getFeatureCollection, getIntegrationCollection, publicSiteLocales } from './lib/public-site-routes.js'

const featureSchema = z.object({
  category: z.string(),
  order: z.number(),
  benefit: z.string(),
  availability: z.string(),
  demo: z.object({
    scene: z.string(),
    mark: z.string().optional(),
    brand: z.string(),
    event: z.string(),
    icon: z.string(),
    label: z.string(),
    before: z.string(),
    after: z.string(),
    toggle: z.string(),
    variant: z.enum(['domain', 'partial', 'sender', 'change', 'field', 'code', 'notification', 'report']),
    control: z.enum(['checkbox', 'radio', 'switch', 'upload', 'signature', 'rating', 'scale', 'slider', 'progress', 'button']).optional(),
    percent: z.number().min(0).max(100).optional(),
    detail: z.string(),
    fallback: z.string().optional(),
  }),
})

export default defineContentConfig({
  collections: Object.fromEntries(publicSiteLocales.filter(locale => locale.coverage === 'full').flatMap(({ code }) => {
    const isDefault = code === defaultPublicLocale
    return [
      [getIntegrationCollection(code), defineCollection({
        source: isDefault ? 'integrations/*.md' : { include: `integrations/${code}/*.md`, prefix: `/${code}/integrations` },
        type: 'page',
      })],
      [getFeatureCollection(code), defineCollection({
        source: isDefault ? 'features/*.mdx' : { include: `features/${code}/*.mdx`, prefix: `/${code}/features` },
        type: 'page',
        schema: featureSchema,
      })],
    ]
  })),
})
