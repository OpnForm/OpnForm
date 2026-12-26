import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import HCaptchaV2 from '../../components/forms/heavy/components/HCaptchaV2.vue'

describe('HCaptchaV2', () => {
  const render = vi.fn(() => 'widget-1')

  beforeEach(() => {
    render.mockClear()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  // useIsIframe: a page in a frame has a frameElement
  const inFrame = () => {
    vi.spyOn(window, 'frameElement', 'get').mockReturnValue(document.createElement('iframe'))
  }

  // The component loads hCaptcha's script, then hCaptcha calls back the function it names
  const mountAndLoad = async () => {
    const wrapper = mount(HCaptchaV2, { props: { sitekey: 'site-key' }, attachTo: document.body })
    await flushPromises()
    const onLoad = Object.keys(window).find(key => key.startsWith('hcaptchaOnLoad_'))
    window.hcaptcha = { render, reset: vi.fn(), remove: vi.fn() }
    window[onLoad]()
    await flushPromises()
    return wrapper
  }

  it('opens the challenge next to the checkbox in an embedded form', async () => {
    inFrame()
    const wrapper = await mountAndLoad()

    const box = wrapper.find('.hcaptcha-challenge')
    expect(box.exists()).toBe(true)
    expect(render.mock.calls[0][1]['challenge-container']).toBe(box.element)
    wrapper.unmount()
  })

  it('opens the challenge below the checkbox when there is not room above', async () => {
    inFrame()
    const wrapper = await mountAndLoad()
    vi.spyOn(wrapper.element, 'getBoundingClientRect').mockReturnValue({ top: 200 } as DOMRect)

    const challenge = document.createElement('iframe')
    Object.defineProperty(challenge, 'offsetHeight', { value: 580 })
    wrapper.find('.hcaptcha-challenge').element.append(challenge)
    await vi.waitFor(() => expect(wrapper.find('.hcaptcha-challenge--below').exists()).toBe(true))
    wrapper.unmount()
  })

  it('leaves the challenge to hCaptcha on a form opened on its own', async () => {
    const wrapper = await mountAndLoad()

    expect(wrapper.find('.hcaptcha-challenge').exists()).toBe(false)
    expect(render.mock.calls[0][1]).not.toHaveProperty('challenge-container')
    wrapper.unmount()
  })
})
