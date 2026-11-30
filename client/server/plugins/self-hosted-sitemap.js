import { filterSelfHostedSitemapUrls } from '~/lib/self-hosted-public.js'
import { defaultPublicLocale, getPublicLocalePrefix, getPublicPageLocales, isIndexablePublicSitePath, localizedPublicPath } from '~/lib/public-site-routes.js'

export default defineNitroPlugin((nitroApp) => {
  // Preserve the last known deployment mode during a transient API failure.
  const configuredMode = process.env.SELF_HOSTED ?? process.env.NUXT_PUBLIC_SELF_HOSTED
  const cloudAppUrl = /^https:\/\/(?:www\.)?opnform\.com\/?$/i.test(process.env.NUXT_PUBLIC_APP_URL ?? '')
  let selfHosted = configuredMode === 'true'
    ? true
    : configuredMode === 'false' || cloudAppUrl ? false : undefined
  nitroApp.hooks.hook('sitemap:resolved', (context) => {
    // Published Docker images discover the deployment mode at runtime. The API
    // path alone cannot distinguish cloud from a self-hosted installation.
    return $fetch('/api/feature-flags', { retry: 0 })
      .then((flags) => {
        selfHosted = flags.self_hosted
      })
      .catch(() => {})
      .then(() => {
        if (selfHosted === undefined) return
        if (selfHosted) {
          context.urls = filterSelfHostedSitemapUrls(context.urls)
          return
        }
        context.urls = [...context.urls, ...getLocalizedSitemapUrls(context.urls)]
      })
  })
})

function getLocalizedSitemapUrls(urls) {
  return urls.flatMap((entry) => {
    const url = new URL(entry.loc, 'https://opnform.com')
    const path = url.pathname.replace(/\/$/, '') || '/'
    if (getPublicLocalePrefix(path) || !isIndexablePublicSitePath(path)) return []
    return getPublicPageLocales(path).filter(locale => locale.code !== defaultPublicLocale).map(locale => {
      const localized = new URL(url)
      localized.pathname = localizedPublicPath(path.replace(/\/$/, '') || '/', locale.code)
      return { ...entry, loc: entry.loc.startsWith('/') ? localized.pathname : localized.href }
    })
  })
}
