import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useRuntimeConfig } from '#imports'
import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import CaptchaInput from '../../components/forms/heavy/components/CaptchaInput.vue'

const HCaptchaStub = defineComponent({
  name: 'HCaptchaV2',
  emits: ['opened', 'closed', 'verify', 'expired'],
  setup: () => () => h('div'),
})

describe('CaptchaInput in an embedded form', () => {
  const size = vi.fn()
  let formHeight = 0

  beforeEach(() => {
    useRuntimeConfig().public.hCaptchaSiteKey = 'site-key'
    size.mockClear()
    window.parentIFrame = { size }
    // jsdom has no scrollIntoView; opening a challenge scrolls to it
    Element.prototype.scrollIntoView = vi.fn()
    vi.spyOn(window, 'self', 'get').mockReturnValue({} as Window & typeof globalThis)
    vi.spyOn(document.documentElement, 'scrollHeight', 'get').mockImplementation(() => formHeight)
  })

  afterEach(() => {
    delete window.parentIFrame
    vi.restoreAllMocks()
  })

  const mountCaptcha = async () => {
    const wrapper = mount(CaptchaInput, {
      props: { provider: 'hcaptcha', form: { errors: { has: () => false, get: () => null } }, language: 'en' },
      global: { stubs: { HCaptchaV2: HCaptchaStub, HasError: true } },
    })
    await flushPromises()
    return wrapper.findComponent(HCaptchaStub)
  }

  it('makes a short form tall enough for the challenge, then measures it again', async () => {
    formHeight = 300
    const captcha = await mountCaptcha()

    captcha.vm.$emit('opened')
    captcha.vm.$emit('closed')

    expect(size.mock.calls).toEqual([[500], []])
  })

  it('keeps a long form at its own height while the challenge is open', async () => {
    formHeight = 1400
    const captcha = await mountCaptcha()

    captcha.vm.$emit('opened')
    captcha.vm.$emit('closed')

    expect(size.mock.calls).toEqual([[], []])
  })
})
