import { describe, it, expect } from 'vitest'
import { rememberOAuthState, consumeOAuthState } from '../../lib/oauthState'

function storage() {
  const values = new Map()
  return { getItem: (key) => values.get(key) ?? null, setItem: (key, value) => values.set(key, value), removeItem: (key) => values.delete(key) }
}

describe('OAuth browser initiation', () => {
  it('accepts the initiated provider once', () => {
    const cache = storage()
    rememberOAuthState('google', 'state', { storage: cache, now: 0, locale: 'pt' })
    expect(consumeOAuthState('google', 'state', cache, 1)).toEqual({ locale: 'pt' })
    expect(consumeOAuthState('google', 'state', cache, 2)).toBeNull()
  })
  it('rejects unsolicited, cross-provider, malformed and expired states', () => {
    const cache = storage()
    expect(consumeOAuthState('google', 'unsolicited', cache, 1)).toBeNull()
    rememberOAuthState('stripe', 'state', { storage: cache, now: 0 })
    expect(consumeOAuthState('google', 'state', cache, 1)).toBeNull()
    rememberOAuthState('google', 'expired', { storage: cache, now: 0 })
    expect(consumeOAuthState('google', 'expired', cache, 300001)).toBeNull()
    cache.setItem('opnform:oauth-state:broken', '{')
    expect(consumeOAuthState('google', 'broken', cache, 1)).toBeNull()
    cache.setItem('opnform:oauth-state:missing-expiry', JSON.stringify({ provider: 'google' }))
    expect(consumeOAuthState('google', 'missing-expiry', cache, 1)).toBeNull()
  })
  it('accepts existing states without a locale', () => {
    const cache = storage()
    cache.setItem('opnform:oauth-state:legacy', JSON.stringify({ provider: 'google', expiresAt: 100 }))
    expect(consumeOAuthState('google', 'legacy', cache, 1)).toEqual({ locale: null })
  })
  it.each(['https://example.test', '//example.test', '/\\example.test', '/\n/example.test'])('ignores a non-local recovery path %j', returnPath => {
    const cache = storage()
    rememberOAuthState('google', 'state', { storage: cache, returnPath })
    expect(consumeOAuthState('google', 'state', cache)).toEqual({ locale: null })
  })
})
