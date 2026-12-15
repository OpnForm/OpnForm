import { getPublicLocale } from './public-site-routes.js'

const PREFIX = 'opnform:oauth-state:'
const TTL = 5 * 60 * 1000

export function rememberOAuthState(provider, state, { locale, storage = window.localStorage, now = Date.now() } = {}) {
  if (typeof state !== 'string' || !state) throw new Error('Missing OAuth state')
  storage.setItem(PREFIX + state, JSON.stringify({ provider, expiresAt: now + TTL, locale: getPublicLocale(locale)?.code }))
}

export function consumeOAuthState(provider, state, storage = window.localStorage, now = Date.now()) {
  if (typeof state !== 'string' || !state) return null
  const value = storage.getItem(PREFIX + state)
  storage.removeItem(PREFIX + state)
  try {
    const flow = JSON.parse(value)
    if (flow?.provider !== provider || !(flow.expiresAt > now)) return null
    return { locale: getPublicLocale(flow.locale)?.code ?? null }
  } catch {
    return null
  }
}
