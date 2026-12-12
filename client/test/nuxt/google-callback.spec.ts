import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { rememberOAuthState } from '~/lib/oauthState'
import Callback from '~/pages/oauth/[provider]/callback.vue'

const { callback, route } = vi.hoisted(() => ({
  callback: vi.fn(),
  route: { params: { provider: 'google' }, query: {} },
}))
vi.mock('~/api/auth', () => ({ authApi: { oauth: { callback } } }))
mockNuxtImport('useRoute', () => () => route)
mockNuxtImport('useWindowMessage', () => () => ({ send: vi.fn() }))
mockNuxtImport('useAlert', () => () => ({ error: vi.fn() }))
mockNuxtImport('useIntendedUrl', () => () => () => null)

let router: ReturnType<typeof useRouter>

async function renderCallback(query = {}, provider = 'google') {
  route.params.provider = provider
  route.query = { state: 'attempt', ...query }
  const wrapper = mount(Callback, {
    global: {
      stubs: {
        Loader: true,
        TwoFactorVerificationModal: { props: ['pendingAuthToken'], template: '<div role="dialog">{{ pendingAuthToken }}</div>' },
        UButton: { props: ['label'], template: '<button>{{ label }}</button>' },
      },
    },
  })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  vi.clearAllMocks()
  router = useRouter()
  vi.spyOn(router, 'push').mockResolvedValue(undefined)
  vi.spyOn(router, 'replace').mockResolvedValue(undefined)
  rememberOAuthState('google', 'attempt', { locale: 'en' })
})

afterEach(() => {
  useAuthFlow().handleTwoFactorCancel()
  localStorage.clear()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

it('reports a denial once and returns to the opener without sending a code or provider text', async () => {
  vi.stubGlobal('opener', { closed: false, postMessage: vi.fn() })
  const close = vi.spyOn(window, 'close').mockImplementation(() => {})
  callback.mockRejectedValueOnce({ response: { status: 400, _data: { error: 'oauth_access_denied' } } })
  const page = await renderCallback({ error: 'access_denied', code: 'ignored', error_description: 'untrusted' })

  expect(callback).toHaveBeenCalledWith('google', { state: 'attempt', error: 'access_denied' }, expect.anything())
  expect(page.get('[role="alert"]').text()).toContain('declined')
  expect(window.opener.postMessage).toHaveBeenCalledExactlyOnceWith('oauth-provider-cancelled', window.location.origin)
  await page.get('button').trigger('click')
  expect(close).toHaveBeenCalledOnce()
  expect(router.replace).not.toHaveBeenCalled()
  const replay = await renderCallback({ code: 'later' })
  expect(replay.text()).toContain('expired')
  expect(callback).toHaveBeenCalledOnce()
})

it.each([{}, { code: ' ' }, { code: ['a', 'b'] }])('consumes an incomplete callback %j and returns to the integration', async query => {
  rememberOAuthState('google', 'attempt', { returnPath: '/forms/example/integrations' })
  callback.mockRejectedValueOnce({ response: { status: 400, _data: { error: 'oauth_incomplete' } } })
  const page = await renderCallback(query)

  expect(callback).toHaveBeenCalledWith('google', { state: 'attempt' }, undefined)
  expect(page.get('[role="alert"]').text()).toContain('complete authorization')
  await page.get('button').trigger('click')
  expect(router.replace).toHaveBeenCalledWith('/forms/example/integrations')
  expect(callback).toHaveBeenCalledOnce()
})

it('gives an expired server state priority over a refusal and falls back to login', async () => {
  callback.mockRejectedValueOnce({ response: { status: 419 } })
  const page = await renderCallback({ error: 'access_denied' })
  expect(page.text()).toContain('expired')
  await page.get('button').trigger('click')
  expect(router.replace).toHaveBeenCalledWith({ name: 'login' })
})

it('discards an unknown provider error and conflicting code before reporting the incomplete return', async () => {
  callback.mockRejectedValueOnce({ response: { status: 400, _data: { error: 'oauth_incomplete' } } })
  const page = await renderCallback({ error: 'untrusted', code: 'ignored' })
  expect(callback).toHaveBeenCalledWith('google', { state: 'attempt', error: 'unknown' }, expect.anything())
  expect(page.text()).not.toContain('untrusted')
})

it('hands a valid Google callback to the two-factor challenge without redirecting', async () => {
  callback.mockRejectedValueOnce({ response: { status: 422, _data: { requires_2fa: true, pending_auth_token: 'pending' } } })
  const page = await renderCallback({ code: 'opaque-code' })

  expect(callback).toHaveBeenCalledWith('google', { state: 'attempt', code: 'opaque-code' }, expect.anything())
  expect(page.get('[role="dialog"]').text()).toBe('pending')
  expect(router.push).not.toHaveBeenCalled()
})

it('keeps the redirect payload unchanged for Stripe', async () => {
  rememberOAuthState('stripe', 'attempt')
  callback.mockResolvedValueOnce({ provider: { name: 'Stripe' }, autoClose: true })
  const close = vi.spyOn(window, 'close').mockImplementation(() => {})
  await renderCallback({ code: 'stripe-code' }, 'stripe')
  expect(callback).toHaveBeenCalledWith('stripe', { state: 'attempt', code: 'stripe-code' }, undefined)
  expect(close).toHaveBeenCalledOnce()
})
