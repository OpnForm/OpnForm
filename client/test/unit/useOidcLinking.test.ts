import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { computed } from 'vue'
import { useOidcLinking } from '../../composables/useOidcLinking.js'

vi.mock('~/api', () => ({
  oidcApi: {
    link: vi.fn(),
  },
}))

describe('useOidcLinking', () => {
  let router
  let route
  let alert

  beforeEach(() => {
    router = {
      push: vi.fn(),
      replace: vi.fn(),
    }
    route = {
      query: {},
    }
    alert = {
      success: vi.fn(),
      error: vi.fn(),
    }

    globalThis.computed = computed
    globalThis.useRouter = () => router
    globalThis.useRoute = () => route
    globalThis.useAlert = () => alert
  })

  afterEach(() => {
    vi.clearAllMocks()
    delete globalThis.computed
    delete globalThis.useRouter
    delete globalThis.useRoute
    delete globalThis.useAlert
  })

  it('starts linking by pushing login with token', () => {
    const { startLink } = useOidcLinking()
    startLink('token-123')

    expect(router.push).toHaveBeenCalledWith({
      path: '/login',
      query: { oidc_link_token: 'token-123' },
    })

    startLink('token-123', 'fr')
    expect(router.push).toHaveBeenLastCalledWith({
      path: '/fr/login',
      query: { oidc_link_token: 'token-123' },
    })
  })

  it('links account and clears query on success', async () => {
    const { oidcApi } = await import('~/api')
    oidcApi.link.mockResolvedValue({ linked: true })

    route.query = { oidc_link_token: 'token-123', extra: 'keep' }
    const { completeLinkIfNeeded } = useOidcLinking()

    await completeLinkIfNeeded()

    expect(oidcApi.link).toHaveBeenCalledWith('token-123', undefined)
    expect(alert.success).toHaveBeenCalled()
    expect(router.replace).toHaveBeenCalledWith({
      query: { extra: 'keep' },
    })
  })

  it('localizes a domain verification error if the domain changes before linking', async () => {
    const { oidcApi } = await import('~/api')
    oidcApi.link.mockRejectedValueOnce({
      response: { _data: { error: 'oidc_domain_verification_required', message: 'Verify the domain' } },
    })
    route.query = { oidc_link_token: 'token-123' }
    const { completeLinkIfNeeded } = useOidcLinking({
      publicLocale: { value: 'fr' },
      publicCopy: (key: string) => key,
    })

    expect(await completeLinkIfNeeded()).toBe(false)
    expect(alert.error).toHaveBeenCalledWith('oidcDomainVerificationRequired')
    expect(router.replace).toHaveBeenCalledWith({ query: {} })
  })

  it('shows error when linking fails', async () => {
    const { oidcApi } = await import('~/api')
    oidcApi.link.mockRejectedValue({
      response: {
        _data: {
          message: 'Link failed',
        },
      },
    })

    route.query = { oidc_link_token: 'token-123' }
    const { completeLinkIfNeeded } = useOidcLinking()

    await completeLinkIfNeeded()

    expect(alert.error).toHaveBeenCalledWith('Link failed')
    expect(router.replace).toHaveBeenCalledWith({
      query: {},
    })
  })
})
