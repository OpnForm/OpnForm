import { mount } from '@vue/test-utils'
import { defineComponent, nextTick } from 'vue'
import { afterEach, expect, it, vi } from 'vitest'
import { useResizable } from '~/composables/components/useResizable'

const storageKey = 'formEditorSidebarWidth'
const Sidebar = defineComponent({
  setup: () => useResizable({ storageKey, defaultWidth: 315 }),
  template: '<div>{{ width }}</div>',
})

afterEach(() => {
  vi.restoreAllMocks()
  window.localStorage.removeItem(storageKey)
})

it('keeps the editor sidebar usable when the browser denies access to storage', async () => {
  const denied = new DOMException('Storage is disabled', 'SecurityError')
  vi.spyOn(window, 'localStorage', 'get').mockImplementation(() => { throw denied })
  const log = vi.spyOn(console, 'error').mockImplementation(() => {})
  const wrapper = mount(Sidebar)
  expect(wrapper.text()).toBe('315')
  wrapper.vm.setWidth(385)
  await nextTick()
  expect(wrapper.text()).toBe('385')
  expect(log).toHaveBeenCalledWith(denied)
  wrapper.unmount()
})

it('restores and persists the sidebar width when storage is available', async () => {
  window.localStorage.setItem(storageKey, '350')
  const wrapper = mount(Sidebar)
  expect(wrapper.text()).toBe('350')
  wrapper.vm.setWidth(420)
  await nextTick()
  expect(window.localStorage.getItem(storageKey)).toBe('420')
  wrapper.unmount()
})
