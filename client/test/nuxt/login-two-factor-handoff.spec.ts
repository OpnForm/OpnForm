import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { defineComponent, h, ref } from 'vue'
import LoginForm from '~/components/pages/auth/components/LoginForm.vue'
import GoogleOneTap from '~/components/vendor/GoogleOneTap.vue'

// The pending 2FA state is shared by every useAuthFlow() caller, as in the real composable
const { authFlow, completeLinkIfNeededSpy, widgetCallbackSpy, featureFlagValues } = vi.hoisted(() => ({
  authFlow: {} as Record<string, any>,
  completeLinkIfNeededSpy: vi.fn(() => Promise.resolve(true)),
  widgetCallbackSpy: vi.fn(),
  featureFlagValues: {} as Record<string, unknown>,
}))

mockNuxtImport('useIntendedUrl', () => () => () => null)
mockNuxtImport('useAlert', () => () => ({ success: vi.fn(), error: vi.fn() }))

vi.mock('~/composables/useAuthFlow', () => ({
  useAuthFlow: () => authFlow,
  useIsAuthenticated: () => ({ isAuthenticated: ref(false) }),
}))

vi.mock('~/composables/useOidcLinking', () => ({
  useOidcLinking: () => ({
    linkToken: ref(null),
    startLink: vi.fn(),
    clearLinkToken: vi.fn(),
    completeLinkIfNeeded: completeLinkIfNeededSpy,
  }),
}))

vi.mock('~/composables/query/useAuth', () => ({
  useAuth: () => ({
    user: () => ({ data: ref(null) }),
    login: () => vi.fn(),
  }),
}))

vi.mock('~/composables/query/useOAuth', () => ({
  useOAuth: () => ({
    guestConnect: vi.fn(),
    widgetCallback: () => ({ mutateAsync: widgetCallbackSpy }),
  }),
}))

vi.mock('~/composables/useFeatureFlag.js', () => ({
  useFeatureFlag: (flag: string, defaultValue: unknown = null) => featureFlagValues[flag] ?? defaultValue,
}))

const TwoFactorModalStub = defineComponent({
  name: 'TwoFactorVerificationModal',
  props: ['show', 'pendingAuthToken'],
  emits: ['verified', 'cancel'],
  setup: () => () => h('div', { role: 'dialog' }),
})

const challenge = { requires_2fa: true, pending_auth_token: 'pending-token' }
const verified = { token: 'verified-token', new_user: false }

describe('two-factor modal on the sign-in page', () => {
  let router: { push: ReturnType<typeof vi.fn> }
  const setToken = vi.fn()

  beforeEach(async () => {
    vi.clearAllMocks()
    Object.keys(featureFlagValues).forEach((key) => delete featureFlagValues[key])
    const token = ref<string | null>(null)
    setToken.mockImplementation((value: string) => { token.value = value })
    vi.stubGlobal('useAuthStore', () => ({ setToken, get token() { return token.value } }))
    const { useAuthFlow } = await vi.importActual<typeof import('~/composables/useAuthFlow')>('~/composables/useAuthFlow')
    const flow = useAuthFlow()
    flow.handleTwoFactorCancel()
    Object.assign(authFlow, flow, {
      handleAuthSuccess: vi.fn(flow.handleAuthSuccess),
      handleTwoFactorVerified: vi.fn(flow.handleTwoFactorVerified),
    })

    router = useRouter() as any
    const nuxtApp = useNuxtApp()
    if (!nuxtApp.$utm) nuxtApp.provide('utm', ref({}))
    vi.spyOn(router, 'push').mockResolvedValue(undefined)
    vi.stubGlobal('useRoute', () => ({ query: {} }))
    vi.stubGlobal('useForm', () => ({ email: '', password: '', remember: false, busy: false, post: vi.fn(), mutate: vi.fn() }))
    vi.stubGlobal('useWindowMessage', () => ({ listen: vi.fn(), send: vi.fn() }))
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    delete (window as any).google
    delete (window as any)._googleOneTapLoadPromise
  })

  describe('LoginForm', () => {
    // One Tap, standing in: hands over a challenge as the real component does on the sign-in page
    const oneTapNextStep = vi.fn()
    const OneTapStub = defineComponent({
      name: 'GoogleOneTap',
      props: ['context'],
      emits: ['twoFactorRequired'],
      setup: () => () => h('div'),
    })

    const mountLoginForm = () => mount(LoginForm, {
      global: {
        stubs: {
          ForgotPasswordModal: true,
          TwoFactorVerificationModal: TwoFactorModalStub,
          VForm: { template: '<form><slot /></form>', props: ['form'] },
          TextInput: true,
          CheckboxInput: true,
          UButton: true,
          UAlert: true,
          VTransition: true,
          NuxtLink: true,
          ClientOnly: { template: '<div><slot /></div>' },
          GoogleOneTap: OneTapStub,
        },
      },
    })

    it('shows the one modal for a challenge One Tap hands over, and lets One Tap redirect', async () => {
      const wrapper = mountLoginForm()
      await authFlow.handleAuthSuccess(challenge, 'google_one_tap', false)
      wrapper.findComponent(OneTapStub).vm.$emit('twoFactorRequired', {
        challengeToken: challenge.pending_auth_token,
        onVerified: oneTapNextStep,
      })
      await flushPromises()

      expect(wrapper.findAll('[role="dialog"]')).toHaveLength(1)

      wrapper.findComponent(TwoFactorModalStub).vm.$emit('verified', verified, challenge.pending_auth_token)
      await flushPromises()

      expect(authFlow.handleTwoFactorVerified).toHaveBeenCalledWith(verified)
      expect(oneTapNextStep).toHaveBeenCalledWith(verified)
      expect(completeLinkIfNeededSpy).not.toHaveBeenCalled()
      expect(router.push).not.toHaveBeenCalled()
    })

    it('uses the password continuation when a later password challenge replaces One Tap', async () => {
      const wrapper = mountLoginForm()
      await authFlow.handleAuthSuccess(challenge, 'google_one_tap', false)
      wrapper.findComponent(OneTapStub).vm.$emit('twoFactorRequired', {
        challengeToken: challenge.pending_auth_token,
        onVerified: oneTapNextStep,
      })

      const passwordChallenge = { ...challenge, pending_auth_token: 'password-pending-token' }
      await authFlow.handleAuthSuccess(passwordChallenge, 'credentials', false)
      await flushPromises()
      const modal = wrapper.findComponent(TwoFactorModalStub)
      expect(modal.props('pendingAuthToken')).toBe(passwordChallenge.pending_auth_token)
      modal.vm.$emit('verified', verified, passwordChallenge.pending_auth_token)
      await flushPromises()

      expect(oneTapNextStep).not.toHaveBeenCalled()
      expect(completeLinkIfNeededSpy).toHaveBeenCalledOnce()
      expect(router.push).toHaveBeenCalledWith({ name: 'home' })
    })

    it('after a cancelled One Tap challenge, a password sign-in redirects as usual', async () => {
      const wrapper = mountLoginForm()
      await authFlow.handleAuthSuccess(challenge, 'google_one_tap', false)
      wrapper.findComponent(OneTapStub).vm.$emit('twoFactorRequired', {
        challengeToken: challenge.pending_auth_token,
        onVerified: oneTapNextStep,
      })
      await flushPromises()
      wrapper.findComponent(TwoFactorModalStub).vm.$emit('cancel')
      await flushPromises()
      expect(wrapper.find('[role="dialog"]').exists()).toBe(false)

      await authFlow.handleAuthSuccess(challenge, 'credentials', false)
      await flushPromises()
      wrapper.findComponent(TwoFactorModalStub).vm.$emit('verified', verified, challenge.pending_auth_token)
      await flushPromises()

      expect(oneTapNextStep).not.toHaveBeenCalled()
      expect(completeLinkIfNeededSpy).toHaveBeenCalled()
      expect(router.push).toHaveBeenCalledWith({ name: 'home' })
    })
  })

  describe('GoogleOneTap', () => {
    // Google's script, standing in: One Tap passes it the callback that receives the credential
    const signInWithOneTap = async (context: string) => {
      Object.assign(featureFlagValues, {
        'services.google.auth': true,
        'services.google.client_id': 'client-id',
        self_hosted: false,
      })
      let credentialCallback: (response: { credential: string }) => void = () => {}
      ;(window as any).google = {
        accounts: {
          id: {
            initialize: vi.fn((options) => { credentialCallback = options.callback }),
            prompt: vi.fn(),
            cancel: vi.fn(),
          },
        },
      }
      ;(window as any)._googleOneTapLoadPromise = Promise.resolve()
      widgetCallbackSpy.mockRejectedValue({ response: { status: 422, _data: challenge } })

      const wrapper = mount(GoogleOneTap, {
        props: { context },
        global: { stubs: { TwoFactorVerificationModal: TwoFactorModalStub } },
      })
      await flushPromises()
      credentialCallback({ credential: 'google-jwt' })
      await flushPromises()
      return wrapper
    }

    it('on the sign-in page hands its challenge to the login form instead of opening a modal', async () => {
      const wrapper = await signInWithOneTap('signin')

      expect(authFlow.handleAuthSuccess).toHaveBeenCalledWith(challenge, 'google_one_tap', undefined)
      expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
      const handedOver = wrapper.emitted('twoFactorRequired')
      expect(handedOver).toHaveLength(1)
      expect(handedOver?.[0][0]).toMatchObject({ challengeToken: challenge.pending_auth_token })

      // its next step, run by the login form once the code is verified: One Tap's own redirect
      ;(handedOver![0][0] as { onVerified: (data: object) => void }).onVerified(verified)
      expect(router.push).toHaveBeenCalledWith({ name: 'home' })
    })

    it('dismisses the One Tap challenge when a concurrent password login succeeds', async () => {
      const wrapper = await signInWithOneTap('signin')
      expect(wrapper.emitted('twoFactorRequired')).toHaveLength(1)
      expect(authFlow.showTwoFactorModal.value).toBe(true)

      await authFlow.handleAuthSuccess({ token: 'password-session' }, 'credentials')
      expect(authFlow.showTwoFactorModal.value).toBe(false)
      expect(authFlow.pendingAuthToken.value).toBeNull()
      expect(setToken).toHaveBeenCalledExactlyOnceWith('password-session', undefined)
    })

    it.each([200, 422])('ignores a late One Tap %i after password login while the profile loads', async (status) => {
      const widget = Promise.withResolvers()
      widgetCallbackSpy.mockReturnValueOnce(widget.promise)
      const wrapper = await signInWithOneTap('signin')
      await authFlow.handleAuthSuccess({ token: 'password-session' }, 'credentials')
      if (status === 200) widget.resolve(verified)
      else widget.reject({ response: { status: 422, _data: challenge } })
      await flushPromises()

      expect(setToken).toHaveBeenCalledExactlyOnceWith('password-session', undefined)
      expect(authFlow.pendingAuthToken.value).toBeNull()
      expect(wrapper.emitted('twoFactorRequired')).toBeUndefined()
      expect(router.push).not.toHaveBeenCalled()
    })

    it('ignores a late One Tap 422 when a password challenge has taken over', async () => {
      const widget = Promise.withResolvers()
      widgetCallbackSpy.mockReturnValueOnce(widget.promise)
      const wrapper = await signInWithOneTap('signin')
      const passwordChallenge = { ...challenge, pending_auth_token: 'password-pending-token' }
      await authFlow.handleAuthSuccess(passwordChallenge, 'credentials')
      widget.reject({ response: { status: 422, _data: challenge } })
      await flushPromises()

      expect(authFlow.pendingAuthToken.value).toBe(passwordChallenge.pending_auth_token)
      expect(wrapper.emitted('twoFactorRequired')).toBeUndefined()
    })

    it('ignores a late One Tap success after the password challenge was cancelled', async () => {
      const widget = Promise.withResolvers()
      widgetCallbackSpy.mockReturnValueOnce(widget.promise)
      await signInWithOneTap('signin')
      await authFlow.handleAuthSuccess(challenge, 'credentials')
      authFlow.handleTwoFactorCancel()
      widget.resolve(verified)
      await flushPromises()

      expect(setToken).not.toHaveBeenCalled()
      expect(router.push).not.toHaveBeenCalled()
    })

    it('ignores a late One Tap 422 after leaving the page', async () => {
      const widget = Promise.withResolvers()
      widgetCallbackSpy.mockReturnValueOnce(widget.promise)
      const wrapper = await signInWithOneTap('signin')
      wrapper.unmount()
      widget.reject({ response: { status: 422, _data: challenge } })
      await flushPromises()

      expect(authFlow.pendingAuthToken.value).toBeNull()
      expect(authFlow.showTwoFactorModal.value).toBe(false)
    })

    it('signs in directly when One Tap returns a token without a challenge', async () => {
      widgetCallbackSpy.mockResolvedValueOnce(verified)
      await signInWithOneTap('signin')

      expect(setToken).toHaveBeenCalledWith(verified.token, undefined)
      expect(router.push).toHaveBeenCalledWith({ name: 'home' })
    })

    it('on the sign-up page keeps its own modal and only accepts the current challenge', async () => {
      const wrapper = await signInWithOneTap('signup')

      expect(wrapper.findAll('[role="dialog"]')).toHaveLength(1)
      expect(wrapper.emitted('twoFactorRequired')).toBeUndefined()
      const modal = wrapper.findComponent(TwoFactorModalStub)
      modal.vm.$emit('verified', verified, 'superseded-token')
      await flushPromises()
      expect(setToken).not.toHaveBeenCalled()

      modal.vm.$emit('verified', verified, challenge.pending_auth_token)
      await flushPromises()
      expect(setToken).toHaveBeenCalledWith(verified.token, undefined)
      expect(router.push).toHaveBeenCalledWith({ name: 'home' })
    })
  })
})
