import { unlocalizedPublicPath } from './public-site-routes.js'

// This allowlist never includes private app routes, auth callbacks or setup.
export function isMarketingRoute(route) {
  return /^\/(?:$|pricing\/?$|features(?:\/[a-z0-9-]+)?\/?$|enterprise\/?$|industry(?:\/|$)|integrations(?:\/|$)|opnform-vs-[a-z0-9-]+\/?$|(?:ai|open-source|self-hosted)-form-builder\/?$|mcp\/?$)/.test(unlocalizedPublicPath(route.path))
}
