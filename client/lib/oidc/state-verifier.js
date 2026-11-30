import { getPublicLocale } from '../public-site-routes.js'

const stateVerifierStorageKey = (slug, state) => `oidc_state_verifier:${slug}:${state}`
const automaticRetryStorageKey = (slug) => `oidc_automatic_retry:${slug}`

export const storeOidcStateVerifier = (slug, state, verifier, locale) => {
  if (import.meta.server || !slug || !state || !verifier) {
    return
  }

  try {
    sessionStorage.setItem(stateVerifierStorageKey(slug, state), JSON.stringify({ verifier, locale: getPublicLocale(locale)?.code }))
  } catch {
    // Ignore storage failures. The callback API will reject the state if the verifier cannot be saved.
  }
}

export const consumeOidcStateVerifier = (slug, state) => {
  if (import.meta.server || !slug || !state) {
    return null
  }

  try {
    const key = stateVerifierStorageKey(slug, state)
    const stored = sessionStorage.getItem(key)
    if (!stored) return null
    sessionStorage.removeItem(key)

    try {
      const { verifier, locale } = JSON.parse(stored)
      return typeof verifier === 'string' && verifier
        ? { verifier, locale: getPublicLocale(locale)?.code ?? null }
        : null
    } catch {
      // A sign-in started before the locale was stored only saved its verifier.
      return { verifier: stored, locale: null }
    }
  } catch {
    return null
  }
}

export const canAutomaticallyRetryOidcSignIn = (slug) => {
  if (import.meta.server || !slug) {
    return false
  }

  try {
    return !sessionStorage.getItem(automaticRetryStorageKey(slug))
  } catch {
    return false
  }
}

export const markOidcAutomaticRetry = (slug) => {
  if (import.meta.server || !slug) {
    return
  }

  try {
    sessionStorage.setItem(automaticRetryStorageKey(slug), '1')
  } catch {
    // Ignore storage failures and fall back to the manual recovery screen.
  }
}

export const clearOidcAutomaticRetry = (slug) => {
  if (import.meta.server || !slug) {
    return
  }

  try {
    sessionStorage.removeItem(automaticRetryStorageKey(slug))
  } catch {
    // Ignore storage failures. A fresh manual login can still continue normally.
  }
}
