import { enableAutoUnmount, mount } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import UButton from '@nuxt/ui/components/Button.vue'
import { defineShortcuts } from '@nuxt/ui/composables/defineShortcuts'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { NuxtLink } from '#components'
import NavigationList from '~/components/global/NavigationList.vue'

const { logEvent, navigate } = vi.hoisted(() => ({ logEvent: vi.fn(), navigate: vi.fn() }))
mockNuxtImport('useAmplitude', () => () => ({ logEvent }))
mockNuxtImport('navigateTo', () => navigate)

vi.mock('@nuxt/ui/components/Icon.vue', () => ({ default: {} }))
vi.mock('@nuxt/ui/components/Avatar.vue', () => ({ default: {} }))

enableAutoUnmount(afterEach)
beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.stubGlobal('defineShortcuts', defineShortcuts)
  vi.spyOn(window, 'open').mockReturnValue(null)
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
  vi.clearAllMocks()
})

function mountList(item: Record<string, unknown>, props = {}) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/', component: {} }, { path: '/create', name: 'create', component: {} }],
  })
  const wrapper = mount(NavigationList, {
    props: { items: [item], ...props },
    global: {
      plugins: [router],
      components: { UButton, NuxtLink },
      stubs: { UKbd: true, USkeleton: true },
    },
  })
  const push = vi.spyOn(router, 'push').mockResolvedValue(undefined)
  // Observe the browser's default action after the link and tracking handlers,
  // then cancel it so jsdom never follows the synthetic URL.
  const nativeClick = vi.fn()
  wrapper.element.addEventListener('click', event => {
    if (!event.defaultPrevented) nativeClick()
    event.preventDefault()
  })
  return { wrapper, push, nativeClick }
}

function pressKey(key: string, modifiers: KeyboardEventInit = {}) {
  // Vue ignores a bubbling click timestamped at or before listener attachment.
  // Native .click() from a shortcut can otherwise share the mount millisecond in jsdom.
  vi.setSystemTime(Date.now() + 1)
  window.dispatchEvent(new KeyboardEvent('keydown', { key, cancelable: true, ...modifiers }))
}

const create = { label: 'Create', to: { name: 'create' }, kbd: ['N'] }
const helpUrl = 'https://example.test/help'

it.each(['click', 'shortcut'])('routes once for an internal %s', async (action) => {
  const { wrapper, push, nativeClick } = mountList(create, {
    trackingName: 'sidebar_nav_click',
    trackingProperties: (item: typeof create) => ({ label: item.label, source: 'sidebar' }),
  })
  expect(wrapper.get('a').attributes('href')).toBe('/create')
  if (action === 'click') await wrapper.get('a').trigger('click')
  else pressKey('n')

  expect(push).toHaveBeenCalledExactlyOnceWith(create.to)
  expect(nativeClick).not.toHaveBeenCalled()
  expect(navigate).not.toHaveBeenCalled()
  expect(logEvent).toHaveBeenCalledExactlyOnceWith('sidebar_nav_click', { label: 'Create', source: 'sidebar' })
  expect(wrapper.emitted('item-click')).toEqual([[create]])
})

it.each([
  { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 },
])('leaves modified clicks (%j) to the browser', async (modifier) => {
  const { wrapper, push, nativeClick } = mountList(create)
  await wrapper.get('a').trigger('click', modifier)

  expect(nativeClick).toHaveBeenCalledTimes(1)
  expect(push).not.toHaveBeenCalled()
  expect(navigate).not.toHaveBeenCalled()
  expect(logEvent).toHaveBeenCalledTimes(1)
  expect(wrapper.emitted('item-click')).toEqual([[create]])
})

it.each(['to', 'href'])('uses only the native new tab link for external %s', async (prop) => {
  const item = { label: 'Help', [prop]: helpUrl, target: '_blank', kbd: ['H'] }
  const { wrapper, push, nativeClick } = mountList(item)
  const anchor = wrapper.get('a')
  expect(anchor.attributes('href')).toBe(helpUrl)
  expect(anchor.attributes('target')).toBe('_blank')
  expect(anchor.attributes('rel')).toContain('noopener')

  await anchor.trigger('click')
  expect(nativeClick).toHaveBeenCalledTimes(1)
  pressKey('h')
  expect(nativeClick).toHaveBeenCalledTimes(2)
  expect(push).not.toHaveBeenCalled()
  expect(navigate).not.toHaveBeenCalled()
  expect(window.open).not.toHaveBeenCalled()
  expect(logEvent.mock.calls).toEqual(Array(2).fill(['navigation_click', { label: 'Help' }]))
  expect(wrapper.emitted('item-click')).toEqual([[item], [item]])
})

it('runs a widget once per click or shortcut and respects modifiers', async () => {
  const item = { label: 'Support', onClick: vi.fn(), kbd: ['Ctrl', 'K'] }
  const { wrapper, push } = mountList(item)
  await wrapper.setProps({ items: [create, item] })
  await wrapper.get('button').trigger('click')
  pressKey('k')
  expect(item.onClick).toHaveBeenCalledTimes(1)
  pressKey('k', { ctrlKey: true })
  expect(item.onClick).toHaveBeenCalledTimes(2)
  expect(logEvent).toHaveBeenCalledTimes(2)
  expect(wrapper.emitted('item-click')).toEqual([[item], [item]])
  expect(push).not.toHaveBeenCalled()
  expect(navigate).not.toHaveBeenCalled()
  expect(window.open).not.toHaveBeenCalled()
})

it('emits settings selections with tracking disabled', async () => {
  const item = { label: 'Profile', id: 'profile' }
  const { wrapper } = mountList(item, { trackingEnabled: false })
  await wrapper.get('button').trigger('click')
  expect(wrapper.emitted('item-click')).toEqual([[item]])
  expect(logEvent).not.toHaveBeenCalled()
})

it('does not activate skeletons or disabled items via shortcuts', async () => {
  const { wrapper, push } = mountList(create, { loading: true })
  pressKey('n')
  await wrapper.setProps({ loading: false, items: [{ ...create, disabled: true }] })
  pressKey('n')
  expect(push).not.toHaveBeenCalled()
  expect(navigate).not.toHaveBeenCalled()
  expect(logEvent).not.toHaveBeenCalled()
  expect(wrapper.emitted('item-click')).toBeUndefined()
})
