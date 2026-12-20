import { beforeEach, afterEach, describe, it, expect, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { ref, nextTick, reactive } from 'vue'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import FeatureBase from '~/components/vendor/FeatureBase.vue'
import { useSharedNavigation } from '~/composables/components/useSharedNavigation.js'

const state = vi.hoisted(() => ({ user: null, auth: null }))
mockNuxtImport('useAuth', () => () => ({ user: () => ({ data: state.user }) }))
mockNuxtImport('useCrisp', () => () => null)
mockNuxtImport('useFeatureFlag', () => () => false)

beforeEach(() => {
  useRuntimeConfig().public.featureBaseOrganization = 'local-test'
  state.user = ref({ id: 1, name: 'QA', email: 'qa@example.test' })
  state.auth = reactive({ isImpersonating: false, token: 'local' })
  vi.stubGlobal('useAuthStore', () => state.auth)
  vi.stubGlobal('useAppStore', () => ({ featureBaseButtonVisible: true, featureBaseEnabled: true }))
  useState('featurebase-requested-widget').value = null
})
afterEach(() => {
  document.getElementById('featurebase-sdk')?.remove()
  delete window.Featurebase
  vi.restoreAllMocks()
  vi.useRealTimers()
})

function mountWidget() {
  return mount(FeatureBase, {
    global: { stubs: { Icon: true, UButton: true, UModal: { template: '<div><slot name="body" /></div>' } } },
  })
}

function navItem(label) {
  return useNuxtApp().runWithContext(() => useSharedNavigation().sharedNavigationSections.value
    .flatMap(section => section.items).find(item => item.label === label))
}

function requestChangelog() {
  navItem("What's new").onClick()
}

describe('feedback SDK loading', () => {
  it('loads once on first intent and opens the feedback widget once it is ready', async () => {
    const sdk = vi.fn()
    window.Featurebase = sdk
    const wrapper = mountWidget()
    expect(document.getElementById('featurebase-sdk')).toBeNull()
    await wrapper.get('button').trigger('click')
    const script = document.getElementById('featurebase-sdk')
    await wrapper.get('button').trigger('click')
    expect(document.querySelectorAll('#featurebase-sdk')).toHaveLength(1)
    script.dispatchEvent(new Event('load'))
    const init = sdk.mock.calls.find(call => call[0] === 'initialize_feedback_widget')
    expect(init).toBeTruthy()
    const post = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    init[2](null, { action: 'widgetReady' })
    expect(post).toHaveBeenCalledExactlyOnceWith({
      target: 'FeaturebaseWidget', data: { action: 'openFeedbackWidget', setBoard: undefined },
    }, window.location.origin)
    wrapper.unmount()
  })
  it('reuses the loaded SDK after remount while rebuilding the widgets', async () => {
    const sdk = vi.fn()
    window.Featurebase = sdk
    let wrapper = mountWidget()
    await wrapper.get('button').trigger('click')
    const script = document.getElementById('featurebase-sdk')
    script.dispatchEvent(new Event('load'))
    wrapper.unmount()
    expect(sdk).toHaveBeenCalledWith('destroy_feedback_widget')
    sdk.mockClear()
    wrapper = mountWidget()
    await wrapper.get('button').trigger('click')
    expect(document.getElementById('featurebase-sdk')).toBe(script)
    expect(sdk.mock.calls.some(call => call[0] === 'initialize_feedback_widget')).toBe(true)
    wrapper.unmount()
  })
  it('allows retrying a failed SDK download', async () => {
    const wrapper = mountWidget()
    await wrapper.get('button').trigger('click')
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('error'))
    expect(document.getElementById('featurebase-sdk')).toBeNull()
    await wrapper.get('button').trigger('click')
    expect(document.querySelectorAll('#featurebase-sdk')).toHaveLength(1)
    wrapper.unmount()
  })
  it('allows retrying when the component remounts during a failed SDK download', async () => {
    let wrapper = mountWidget()
    await wrapper.get('button').trigger('click')
    const script = document.getElementById('featurebase-sdk')
    wrapper.unmount()
    wrapper = mountWidget()
    await wrapper.get('button').trigger('click')
    expect(document.getElementById('featurebase-sdk')).toBe(script)
    script.dispatchEvent(new Event('error'))
    await wrapper.get('button').trigger('click')
    expect(document.querySelectorAll('#featurebase-sdk')).toHaveLength(1)
    expect(document.getElementById('featurebase-sdk')).not.toBe(script)
    wrapper.unmount()
  })
  it('loads and opens changelog as the first interaction, including intent before vendor mount', async () => {
    requestChangelog()
    expect(document.getElementById('featurebase-sdk')).toBeNull()
    const wrapper = mountWidget()
    const script = document.getElementById('featurebase-sdk')
    expect(script).not.toBeNull()
    const sdk = vi.fn()
    window.Featurebase = sdk
    script.dispatchEvent(new Event('load'))
    const initialize = sdk.mock.calls.find(call => call[0] === 'initialize_changelog_widget')
    expect(initialize).toBeTruthy()
    expect(sdk).not.toHaveBeenCalledWith('manually_open_changelog_popup')
    initialize[2](null, { action: 'unreadChangelogsCountChanged', unreadCount: 0 })
    expect(sdk.mock.calls.filter(call => call[0] === 'manually_open_changelog_popup')).toHaveLength(1)
    requestChangelog()
    await nextTick()
    expect(sdk.mock.calls.filter(call => call[0] === 'manually_open_changelog_popup')).toHaveLength(2)
    wrapper.unmount()
  })
  it('retains changelog intent while the user query is loading', async () => {
    state.user.value = null
    requestChangelog()
    const wrapper = mountWidget()
    expect(document.getElementById('featurebase-sdk')).toBeNull()
    state.user.value = { id: 1, email: 'qa@example.test' }
    await nextTick()
    expect(document.getElementById('featurebase-sdk')).not.toBeNull()
    wrapper.unmount()
  })
  it('retries a failed changelog download on another navigation click', async () => {
    const wrapper = mountWidget()
    requestChangelog()
    await nextTick()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('error'))
    requestChangelog()
    await nextTick()
    expect(document.querySelectorAll('#featurebase-sdk')).toHaveLength(1)
    wrapper.unmount()
  })

  it('handles the first Feature Requests click and a change of mind without duplicating setup', async () => {
    window.Featurebase = vi.fn()
    navItem('Feature Requests').onClick()
    const wrapper = mountWidget()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('load'))
    requestChangelog()
    state.user.value = { ...state.user.value }
    const calls = window.Featurebase.mock.calls
    expect(calls.filter(([action]) => action === 'identify')).toHaveLength(1)
    const post = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    calls.find(([action]) => action === 'initialize_feedback_widget')[2](null, { action: 'widgetReady' })
    expect(post).not.toHaveBeenCalled()
    calls.find(([action]) => action === 'initialize_changelog_widget')[2](null, { action: 'unreadChangelogsCountChanged' })
    expect(window.Featurebase).toHaveBeenCalledWith('manually_open_changelog_popup')
    wrapper.unmount()
  })

  it('opens the configured feature board directly and leaves general feedback unfiltered', async () => {
    useRuntimeConfig().public.featureBaseOrganization = 'opnform'
    window.Featurebase = vi.fn()
    const post = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    const wrapper = mountWidget()
    navItem('Feature Requests').onClick()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('load'))
    const init = window.Featurebase.mock.calls.find(([action]) => action === 'initialize_feedback_widget')
    init[2](null, { action: 'widgetReady' })
    expect(post.mock.calls[0][0].data.setBoard).toBe('65451351dabdda910ef00521')
    await wrapper.get('button').trigger('click')
    expect(post.mock.calls[1][0].data.setBoard).toBeUndefined()
    wrapper.unmount()
  })

  it('leaves a public board link when widgets are disabled', () => {
    vi.stubGlobal('useAppStore', () => ({ featureBaseEnabled: false }))
    expect(navItem('Feature Requests')).toMatchObject({ to: 'https://feedback.opnform.com/', target: '_blank' })
    expect(navItem("What's new")).toBeUndefined()
    expect(document.getElementById('featurebase-sdk')).toBeNull()
  })

  it('opens the two hosted widgets immediately when the stylesheet fails', async () => {
    useRuntimeConfig().public.featureBaseOrganization = 'opnform'
    window.Featurebase = vi.fn()
    const wrapper = mountWidget()
    requestChangelog()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('load'))
    const css = document.createElement('link')
    css.href = 'https://do.featurebase.app/js/sdk.css'
    document.head.appendChild(css)
    css.dispatchEvent(new Event('error'))
    css.remove()
    await nextTick()
    expect(wrapper.get('iframe').attributes('src')).toBe('https://feedback.opnform.com/en/widget/changelogWidgetSSR?theme=light')
    navItem('Feature Requests').onClick()
    await nextTick()
    expect(wrapper.get('iframe').attributes('src')).toBe('https://feedback.opnform.com/en/widget/feedbackWidgetSSR?theme=light&defaultBoard=65451351dabdda910ef00521')
    wrapper.unmount()
  })

  it('uses the configured organization and ignores delayed readiness after timeout', async () => {
    vi.useFakeTimers()
    window.Featurebase = vi.fn()
    const wrapper = mountWidget()
    navItem('Feature Requests').onClick()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('load'))
    const init = window.Featurebase.mock.calls.find(([action]) => action === 'initialize_feedback_widget')
    const post = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    vi.advanceTimersByTime(2500)
    await nextTick()
    expect(wrapper.get('iframe').attributes('src')).toBe('https://local-test.featurebase.app/en/widget/feedbackWidgetSSR?theme=light')
    init[2](null, { action: 'widgetReady' })
    expect(post).not.toHaveBeenCalled()
    state.auth.isImpersonating = true
    await nextTick()
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.find('button').exists()).toBe(false)
    expect(navItem('Feature Requests').to).toBe('https://feedback.opnform.com/')
    wrapper.unmount()
  })

  it('ignores callbacks from an earlier login and does not identify a new account before its first click', async () => {
    window.Featurebase = vi.fn()
    const wrapper = mountWidget()
    requestChangelog()
    document.getElementById('featurebase-sdk').dispatchEvent(new Event('load'))
    const init = window.Featurebase.mock.calls.find(([action]) => action === 'initialize_changelog_widget')
    state.auth.token = 'new session'
    state.user.value = { id: 2, name: 'New user' }
    init[2](null, { action: 'unreadChangelogsCountChanged' })
    expect(window.Featurebase).not.toHaveBeenCalledWith('manually_open_changelog_popup')
    expect(window.Featurebase.mock.calls.filter(([action]) => action === 'identify')).toHaveLength(1)
    requestChangelog()
    expect(window.Featurebase).toHaveBeenCalledWith('identify', expect.objectContaining({ id: '2' }))
    wrapper.unmount()
  })
})
