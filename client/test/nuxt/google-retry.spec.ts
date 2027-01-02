import FormImportModal from '~/components/forms/import/FormImportModal.vue'
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { flushPromises, mount } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { afterEach, expect, it, vi } from 'vitest'
import ConnectionModal from '~/components/users/settings/ConnectionModal.vue'

const { connect, success } = vi.hoisted(() => ({ connect: vi.fn(), success: vi.fn() }))
vi.mock('~/api/oauth', () => ({ oauthApi: { connect, list: async () => [] } }))
mockNuxtImport('useFeatureFlag', () => (key: string) => key !== 'self_hosted')
mockNuxtImport('useIsAuthenticated', () => () => ({ isAuthenticated: ref(true) }))
mockNuxtImport('usePublicSite', () => () => ({ publicCopy: (key: string) => key, publicFormatLocale: ref('en-US') }))
mockNuxtImport('useAlert', () => () => ({ success, error: vi.fn() }))

afterEach(() => {
  vi.unstubAllGlobals()
  vi.clearAllMocks()
  localStorage.clear()
  vi.restoreAllMocks()
})

it('allows retrying a cancelled Google connection from the same modal without reporting success', async () => {
  const popup = { document: {}, location: { replace: vi.fn() }, closed: false } as unknown as Window
  vi.spyOn(window, 'open').mockReturnValue(popup)
  connect.mockResolvedValue({ state: 'attempt', url: 'https://example.test/authorize' })
  const client = new QueryClient()
  const wrapper = mount(ConnectionModal, {
    props: { modelValue: true },
    global: {
      plugins: [[VueQueryPlugin, { queryClient: client }]],
      stubs: { UModal: { template: '<div><slot name="body" /></div>' }, Loader: true, UButton: true, Icon: true },
    },
  })
  try {
    await wrapper.get('[role="button"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Connecting your account')
    const cancel = async (origin: string, source: Window) => {
      window.dispatchEvent(new MessageEvent('message', { source, origin, data: 'oauth-provider-cancelled' }))
      await flushPromises()
    }
    await cancel('https://unrelated.test', popup)
    await cancel(window.location.origin, window)
    expect(wrapper.text()).toContain('Connecting your account')
    await cancel(window.location.origin, popup)
    expect(wrapper.text()).not.toContain('Connecting your account')
    expect(success).not.toHaveBeenCalled()
    expect(wrapper.emitted('close')).toBeUndefined()
    await wrapper.get('[role="button"]').trigger('click')
    await flushPromises()
    expect(connect).toHaveBeenCalledTimes(2)
  } finally {
    wrapper.unmount()
    client.clear()
  }
})

it('unlocks the Google import button on cancellation without refreshing providers', async () => {
  vi.stubGlobal('useAppStore', () => ({}))
  const popup = { document: {}, location: { replace: vi.fn() }, closed: false } as unknown as Window
  vi.spyOn(window, 'open').mockReturnValue(popup)
  connect.mockResolvedValue({ state: 'import', url: 'https://example.test/authorize' })
  const client = new QueryClient()
  client.setQueryData(['oauth', 'providers'], [])
  const invalidate = vi.spyOn(client, 'invalidateQueries')
  const wrapper = mount(FormImportModal, {
    props: { show: true },
    global: {
      plugins: [[VueQueryPlugin, { queryClient: client }]],
      stubs: {
        UModal: { template: '<div><slot name="body" /></div>' },
        Icon: true,
        UButton: { props: ['loading', 'label'], template: '<button type="button" :data-label="label" :disabled="loading" />' },
      },
    },
  })
  try {
    await flushPromises()
    await wrapper.get('input').setValue('https://docs.google.com/forms/d/fixture/edit')
    await flushPromises()
    const button = wrapper.get('[data-label="connectGoogle"]')
    await button.trigger('click')
    await flushPromises()
    expect(button.element.disabled).toBe(true)
    window.dispatchEvent(new MessageEvent('message', {
      source: popup, origin: window.location.origin, data: 'oauth-provider-cancelled',
    }))
    await flushPromises()
    expect(button.element.disabled).toBe(false)
    expect(invalidate).not.toHaveBeenCalled()
    await button.trigger('click')
    await flushPromises()
    expect(connect).toHaveBeenCalledTimes(2)
  } finally {
    wrapper.unmount()
    client.clear()
  }
})
