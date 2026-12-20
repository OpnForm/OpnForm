import { mount } from '@vue/test-utils'
import { h, nextTick, ref } from 'vue'
import { afterEach, expect, it, vi } from 'vitest'
import VTransition from '~/components/global/transitions/VTransition.vue'

afterEach(() => vi.unstubAllGlobals())

it('retargets a field when its skeleton is replaced and stops observing on close', async () => {
  let resize: () => void
  const disconnect = vi.fn()
  const observe = vi.fn()
  vi.stubGlobal('ResizeObserver', class {
    constructor(callback: () => void) { resize = callback }
    observe = observe
    disconnect = disconnect
  })

  const open = ref(false)
  const wrapper = mount(VTransition, {
    props: { name: 'fadeHeight' },
    slots: {
      default: () => open.value
        ? h('div', [h('div', { 'data-transition-content': '' })])
        : null,
    },
    global: { stubs: { transition: false } },
  })
  open.value = true
  await nextTick()
  const field = wrapper.element as HTMLElement
  const content = field.firstElementChild
  expect(observe).toHaveBeenCalledWith(content)
  let height = 150
  Object.defineProperty(content, 'offsetHeight', { get: () => height })
  resize!()
  expect(field.style.height).toBe('150px')
  height = 40
  resize!()
  expect(field.style.height).toBe('40px')

  open.value = false
  await nextTick()
  expect(disconnect).toHaveBeenCalledOnce()
  expect(field.style.transitionDuration).toBe('')
  wrapper.unmount()
})
