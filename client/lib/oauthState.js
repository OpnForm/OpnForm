import { getPublicLocale } from './public-site-routes.js'

const PREFIX = 'opnform:oauth-state:'
const TTL = 5 * 60 * 1000

export function rememberOAuthState(provider, state, { locale, returnPath, storage = window.localStorage, now = Date.now() } = {}) {
  if (typeof state !== 'string' || !state) throw new Error('Missing OAuth state')
  storage.setItem(PREFIX + state, JSON.stringify({ provider, expiresAt: now + TTL, locale: getPublicLocale(locale)?.code, returnPath }))
}

export function consumeOAuthState(provider, state, storage = window.localStorage, now = Date.now()) {
  if (typeof state !== 'string' || !state) return null
  const value = storage.getItem(PREFIX + state)
  storage.removeItem(PREFIX + state)
  try {
    const flow = JSON.parse(value)
    if (flow?.provider !== provider || !(flow.expiresAt > now)) return null
    const result = { locale: getPublicLocale(flow.locale)?.code ?? null }
    if (typeof flow.returnPath === 'string' && /^\/(?![/\\])[^\\\r\n]*$/.test(flow.returnPath)) {
      result.returnPath = flow.returnPath
    }
    return result
  } catch {
    return null
  }
}
