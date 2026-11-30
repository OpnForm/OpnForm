import { useSubdomainRedirect } from '~/composables/useSubdomainRedirect'
import { unlocalizedPublicPath } from '~/lib/public-site-routes'

const nonIndexablePathPatterns = [
  /^\/admin(?:\/|$)/,
  /^\/forms\/create(?:\/|$)/,
  /^\/forms\/[^/]+\/(?:edit|pdf-editor|show)(?:\/|$)/,
  /^\/home(?:\/|$)/,
  /^\/login(?:\/|$)/,
  /^\/password(?:\/|$)/,
  /^\/redirect(?:\/|$)/,
  /^\/register(?:\/|$)/,
  /^\/self-hosted\/checkout(?:\/|$)/,
  /^\/setup(?:\/|$)/,
  /^\/subscriptions(?:\/|$)/,
  /^\/templates\/my-templates(?:\/|$)/,
]

export const useOpnSeoMeta = (meta, alwaysEnabled = false) => {
  const { shouldRedirect } = useSubdomainRedirect()
  const route = useRoute()
  const canonicalBaseUrl = resolveCanonicalBaseUrl()

  if (!alwaysEnabled && shouldRedirect()) {
    return
  }

  useHead(() => {
    const canonicalUrl = resolveCanonicalUrl(toValue(meta).canonical, route, canonicalBaseUrl)

    return {
      link: canonicalUrl
        ? [
            {
              key: 'canonical',
              rel: 'canonical',
              href: canonicalUrl,
            },
          ]
        : [],
    }
  })

  const get = key => resolveMetaValue(toValue(meta)[key])
  const metadataKeys = Object.keys(toValue(meta)).filter(key => key !== 'canonical')
  const metadata = Object.fromEntries(metadataKeys.map(key => [key, () => get(key)]))

  return useSeoMeta({
    ogTitle: () => get('title'),
    twitterTitle: () => get('title'),
    ogDescription: () => get('description'),
    twitterDescription: () => get('description'),
    twitterImage: () => get('ogImage'),
    ...metadata,
    robots: () => resolveRobots(get('robots'), route),
  })
}

function resolveRobots (robots, route) {
  const resolvedRobots = resolveMetaValue(robots)
  if (resolvedRobots) {
    return resolvedRobots
  }

  return isNonIndexablePath(route.path) ? 'noindex, nofollow' : null
}

function resolveCanonicalUrl (canonical, route, canonicalBaseUrl) {
  const resolvedCanonical = resolveMetaValue(canonical)
  if (resolvedCanonical === false) {
    return null
  }

  if (typeof resolvedCanonical === 'string' && resolvedCanonical) {
    return normalizeCanonicalUrl(resolvedCanonical, canonicalBaseUrl)
  }

  return joinCanonicalUrl(canonicalBaseUrl, route.path)
}

export function resolveCanonicalBaseUrl () {
  const configuredAppUrl = useRuntimeConfig().public.appUrl
  if (configuredAppUrl && configuredAppUrl !== '/') {
    return configuredAppUrl
  }

  if (import.meta.server) {
    const event = useRequestEvent()
    const forwardedHost = event?.node.req.headers['x-forwarded-host']
    const host = forwardedHost || event?.node.req.headers.host
    const protocol = event?.node.req.headers['x-forwarded-proto'] || 'https'

    return host ? `${protocol}://${host}` : ''
  }

  return import.meta.client ? window.location.origin : ''
}

function normalizeCanonicalUrl (url, canonicalBaseUrl) {
  if (/^https?:\/\//.test(url)) {
    return url
  }

  return joinCanonicalUrl(canonicalBaseUrl, url)
}

function joinCanonicalUrl (baseUrl, path) {
  if (!baseUrl) {
    return null
  }

  const normalizedBaseUrl = baseUrl.replace(/\/+$/, '')
  const normalizedPath = path === '/' ? '/' : `/${path.replace(/^\/+|\/+$/g, '')}`

  return `${normalizedBaseUrl}${normalizedPath}`
}

function isNonIndexablePath (path) {
  return nonIndexablePathPatterns.some((pattern) => pattern.test(unlocalizedPublicPath(path)))
}

function resolveMetaValue (value) {
  return typeof value === 'function' ? value() : value
}
