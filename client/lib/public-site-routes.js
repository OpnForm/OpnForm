import publicLocales from '../data/public-site/locales.json' with { type: 'json' }
import translatedRouteSlugs from '../data/public-site/translated-route-slugs.json' with { type: 'json' }

export const defaultPublicLocale = 'en'
export const publicSiteLocales = publicLocales

const publicSitePaths = new Set([
  '/', '/pricing', '/enterprise', '/industry', '/ai-form-builder', '/mcp',
  '/features', '/features/:slug', '/integrations', '/integrations/:slug', '/self-hosted/license',
  '/open-source-form-builder', '/self-hosted-form-builder', '/self-hosted-form-builder/license',
  '/form-builder-for-chatgpt', '/privacy-policy', '/terms-conditions', '/report-abuse',
])
const englishOnlyPaths = new Set(['/privacy-policy', '/terms-conditions'])
const coreSitePaths = new Set(['/', '/pricing'])
const entryPaths = new Set([
  '/login', '/register', '/password/email', '/password/reset/:token', '/forms/create/guest',
  '/self-hosted/checkout/success', '/self-hosted/checkout/canceled',
  '/subscriptions/error',
])
const comparisonPath = /^\/opnform-vs-[a-z0-9-]+$/
const translatedIntegrationSlugs = new Set(translatedRouteSlugs.integrations)

export function getPublicLocale(code) {
  return publicSiteLocales.find(locale => locale.code === code)
}

export function matchPublicBrowserLocale(languages) {
  const available = getPublicPageLocales('/')
  for (const language of languages) {
    const [code] = language.toLowerCase().split('-')
    const match = available.find(locale => locale.code === code)
    if (match) return match
  }
  return null
}

export function getPublicLocalePrefix(path) {
  if (typeof path !== 'string') return null
  const prefix = path.match(/^\/([^/?#]+)/)?.[1]
  return prefix !== defaultPublicLocale && getPublicLocale(prefix) ? prefix : null
}

export function unlocalizedPublicPath(path) {
  const prefix = getPublicLocalePrefix(path)
  if (!prefix) return path
  const remainder = path.slice(prefix.length + 1)
  return remainder.startsWith('/') ? remainder : '/' + remainder
}

export function localizedPublicPath(path, code) {
  const original = unlocalizedPublicPath(path)
  if (code === defaultPublicLocale) return original
  return `/${code}${/^\/(?:[?#]|$)/.test(original) ? original.slice(1) : original}`
}

function getRoutePattern(path) {
  const original = unlocalizedPublicPath(path).split(/[?#]/, 1)[0].replace(/\/$/, '') || '/'
  return original
    .replace(/^\/features\/[^/]+$/, '/features/:slug')
    .replace(/^\/integrations\/[^/]+$/, '/integrations/:slug')
    .replace(/^\/password\/reset\/[^/]+$/, '/password/reset/:token')
}

export function isIndexablePublicSitePath(path) {
  const pattern = getRoutePattern(path)
  return publicSitePaths.has(pattern) || comparisonPath.test(pattern)
}

export function getPublicPageLocales(path) {
  const original = unlocalizedPublicPath(path).split(/[?#]/, 1)[0].replace(/\/$/, '') || '/'
  const pattern = getRoutePattern(original)
  const isEntry = entryPaths.has(pattern)
  if (englishOnlyPaths.has(pattern)) return publicSiteLocales.filter(locale => locale.code === defaultPublicLocale)
  if (!isEntry && !isIndexablePublicSitePath(original)) return []

  return publicSiteLocales.filter(locale => {
    if (isEntry || coreSitePaths.has(pattern)) return true
    if (locale.coverage !== 'full') return false
    if (locale.code === defaultPublicLocale) return true
    if (pattern === '/features' || pattern === '/features/:slug') {
      const slugs = translatedRouteSlugs.features[locale.code] ?? []
      return original === pattern ? slugs.length > 0 : slugs.includes(original.split('/').at(-1))
    }
    return pattern !== '/integrations/:slug' || original === pattern || translatedIntegrationSlugs.has(original.split('/').at(-1))
  })
}

export function getPublicFallbackRedirect(path) {
  const pattern = getRoutePattern(path)
  if (pattern === '/chatgpt') {
    return path.replace(/\/chatgpt\/?(?=[?#]|$)/, '/form-builder-for-chatgpt')
  }

  return getPublicLocalePrefix(path) && englishOnlyPaths.has(pattern)
    ? unlocalizedPublicPath(path)
    : null
}

export function hasPublicSiteTranslation(path, code) {
  return getPublicPageLocales(path).some(locale => locale.code === code)
}

export function getFeatureCollection(code) {
  return code === defaultPublicLocale ? 'features' : `features_${code}`
}

export function getIntegrationCollection(code) {
  return code === defaultPublicLocale ? 'integrations' : `integrations_${code}`
}

export function configurePublicSiteRoutes(pages) {
  for (const page of pages) {
    const locales = getPublicPageLocales(page.path.replaceAll('()', '')).map(locale => locale.code)
    page.meta ??= {}
    page.meta.i18n = locales.length ? { locales } : false
  }
}
