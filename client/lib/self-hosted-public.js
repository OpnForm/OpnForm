import { hasPublicSiteTranslation, getPublicLocalePrefix, isIndexablePublicSitePath, unlocalizedPublicPath } from './public-site-routes.js'

export const selfHostedMarketingPaths = [
  '/pricing',
  '/enterprise',
  '/industry',
  '/ai-form-builder',
  '/mcp',
  '/form-builder-for-chatgpt',
  '/self-hosted/license',
  '/open-source-form-builder', '/self-hosted-form-builder', '/self-hosted-form-builder/license',
  '/self-hosted/checkout/success',
  '/self-hosted/checkout/canceled',
]

const marketingPaths = new Set(selfHostedMarketingPaths)

export function httpUrl(value) {
  if (!value) return null
  try {
    const url = new URL(value)
    return ['http:', 'https:'].includes(url.protocol) ? url.href : null
  } catch {
    return null
  }
}

export function getSelfHostedPublicRedirect(path, config = {}) {
  const normalizedPath = unlocalizedPublicPath(path).replace(/\/+$/, '') || '/'

  if (normalizedPath === '/privacy-policy') return httpUrl(config.privacyPolicyUrl) || '/'
  if (normalizedPath === '/terms-conditions') return httpUrl(config.termsUrl) || '/'

  const isMarketingPage = marketingPaths.has(normalizedPath)
    || /^\/(?:features|integrations)(?:\/|$)/.test(normalizedPath)
    || /^\/opnform-vs-[a-z0-9-]+$/.test(normalizedPath)

  const prefix = getPublicLocalePrefix(path)
  const isLocalizedMarketingPage = prefix && isIndexablePublicSitePath(path) && hasPublicSiteTranslation(path, prefix)
  if (!isMarketingPage && !isLocalizedMarketingPage) return null
  if (httpUrl(config.rootRedirectUrl)) return httpUrl(config.rootRedirectUrl)

  // Only carry the known page path. Instance queries can contain private data.
  const cloudPath = prefix ? path : normalizedPath
  return `https://opnform.com${cloudPath}?utm_source=self_hosted&utm_medium=instance&utm_campaign=public_pages`
}

export function filterSelfHostedSitemapUrls(urls) {
  return urls.filter(({ loc }) => {
    const path = new URL(loc, 'https://opnform.com').pathname.replace(/\/+$/, '') || '/'
    return path !== '/' && path !== '/report-abuse' && !getSelfHostedPublicRedirect(path)
  })
}
