const crawler = /\b(?:meta-webindexer|REIKAIntelBot|Google-InspectionTool|CCBot|meta-externalagent|Googlebot|GoogleOther|bingbot|Baiduspider|Mediapartners-Google|AdsBot-Google|Storebot(?:-Google)?|HeadlessChrome|Amazonbot|Applebot|YisouSpider|crawler|DuckDuckBot|YandexBot|PetalBot|AhrefsBot|SemrushBot|GPTBot|OAI-SearchBot|ClaudeBot|Bytespider|facebookexternalhit|Twitterbot|LinkedInBot|Chrome-Lighthouse)\b/i
const updateRejection = /^Non-Error promise rejection captured with value: Object Not Found Matching Id:\d+, MethodName:update, ParamCount:4$/
const maxRecentFailures = 100

export function failedAsset (exception) {
  if (!['Error', 'TypeError', 'NuxtError', 'H3Error'].includes(exception?.type) || typeof exception.value !== 'string') return

  // Nuxt may stringify the cause or Sentry may report it as a linked exception.
  const message = exception.value.replace(/^(?:(?:NuxtError|Error|TypeError): )+/, '')
  if (/^Importing a module script failed\.?$/.test(message)) return 'safari-import' // Safari omits the URL.

  const module = /^(?:Failed to fetch dynamically imported module|error loading dynamically imported module): ([^\s?#]+\.m?js(?:[?#]\S*)?)$/.exec(message)
  const css = /^Unable to preload CSS for ([^\s?#]+\.css(?:[?#]\S*)?)$/.exec(message)
  return module?.[1] ?? css?.[1]
}

export function createBrowserNoiseFilter () {
  const recent = new Map()

  return (event, {
    userAgent = globalThis.navigator?.userAgent ?? '',
    now = Date.now(),
    pageUrl = globalThis.location?.href ?? event?.request?.url ?? '',
    random = Math.random,
  } = {}) => {
    const values = event?.exception?.values
    if (!Array.isArray(values) || !values[0]) return false

    if (values.length === 1) {
      const exception = values[0]
      const frames = exception.stacktrace?.frames ?? []
      if (exception.type === 'UnhandledRejection' && updateRejection.test(exception.value) &&
        !frames.length && !event.stacktrace?.frames?.length &&
        !event.threads?.values?.some(thread => thread.stacktrace?.frames?.length)) {
        if (random() >= 0.05) return true
        if (!event.fingerprint?.length) event.fingerprint = ['unhandled-update-rejection']
        return false
      }
    }

    // Never hide a separate application error with an asset failure in its cause chain.
    const asset = failedAsset(values[0])
    if (!asset || values.slice(1).some(value => failedAsset(value) !== asset)) return false
    if (crawler.test(userAgent)) return true

    // Anchor the window to the reported event so continuous failures remain visible.
    const key = JSON.stringify([pageUrl, asset])
    const previous = recent.get(key)
    if (previous !== undefined && now >= previous && now - previous < 1000) return true
    // Keep the original URL in the exception but group hashed Nuxt bundles across builds.
    if (!event.fingerprint?.length && /^(?:https?:\/\/[^/]+)?\/_nuxt\//.test(asset)) {
      event.fingerprint = ['nuxt-asset', /\.css(?:[?#]|$)/.test(asset) ? 'css' : 'js']
    }
    recent.delete(key)
    recent.set(key, now)
    if (recent.size > maxRecentFailures) recent.delete(recent.keys().next().value)
    return false
  }
}
