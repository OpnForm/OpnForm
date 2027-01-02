import { fetchInstallationConfig } from '../utils/fetchInstallationConfig.js'

// Global installation configuration: never forward cookies, tokens or custom domains.
const getFeatureFlags = defineCachedFunction(() => {
  return fetchInstallationConfig('/content/feature-flags').then((flags) => {
    if (!flags || typeof flags.self_hosted !== 'boolean') {
      throw createError({ statusCode: 502, statusMessage: 'Invalid feature flags response' })
    }
    return flags
  })
}, {
  maxAge: 10 * 60,
  name: 'feature-flags',
  // Arbitrary public query parameters must not create a new upstream fetch.
  getKey: () => 'global',
  // Instance settings and license changes must be visible to signed-out visitors immediately.
  validate: (entry) => entry.value !== undefined && entry.value.setup_required !== true && !entry.value.branding,
  swr: true
})

export default defineEventHandler((event) => {
  // Browsers and reverse proxies must not retain the pre-registration flag.
  setHeader(event, 'cache-control', 'no-store')
  return getFeatureFlags()
})
