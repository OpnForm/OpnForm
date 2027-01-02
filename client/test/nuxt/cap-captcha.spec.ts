import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { useRuntimeConfig } from '#imports'
import { flushPromises, mount } from '@vue/test-utils'
import CaptchaInput from '../../components/forms/heavy/components/CaptchaInput.vue'

declare global {
  interface Window {
    CAP_CUSTOM_WASM_URL?: string
    CAP_CUSTOM_HASHWX_URL?: string
    CAP_DISABLE_WIDGET_REF?: boolean
  }
}

// Stands in for Cap's widget, which its script from the Cap server defines
class FakeCapWidget extends HTMLElement {
  reset() {
    this.dispatchEvent(new CustomEvent('reset'))
  }
}
if (!customElements.get('cap-widget')) customElements.define('cap-widget', FakeCapWidget)

const ENDPOINT = 'https://cap.example.com/0123456789/'

describe('CaptchaInput with Cap', () => {
  beforeEach(() => {
    useRuntimeConfig().public.capApiEndpoint = ENDPOINT
  })

  afterEach(() => {
    useRuntimeConfig().public.capApiEndpoint = null
    delete window.CAP_CUSTOM_WASM_URL
    delete window.CAP_CUSTOM_HASHWX_URL
    delete window.CAP_DISABLE_WIDGET_REF
  })

  const mountCaptcha = async (form: Record<string, unknown>) => {
    const wrapper = mount(CaptchaInput, {
      props: { provider: 'cap', form, language: 'fr' },
      global: { stubs: { HasError: true } },
      attachTo: document.body,
    })
    await flushPromises()
    return wrapper
  }

  it('shows the widget for the endpoint, with its WebAssembly from the same Cap server', async () => {
    const wrapper = await mountCaptcha({ errors: { has: () => false, get: () => null } })

    const widget = wrapper.find('cap-widget')
    expect(widget.attributes('data-cap-api-endpoint')).toBe(ENDPOINT)
    expect(widget.attributes('data-cap-lang')).toBe('fr')
    expect(window.CAP_CUSTOM_WASM_URL).toBe('https://cap.example.com/assets/cap_wasm_bg.wasm')
    expect(window.CAP_CUSTOM_HASHWX_URL).toBe('https://cap.example.com/assets/hashwx.wasm')
    expect(window.CAP_DISABLE_WIDGET_REF).toBe(true)
    wrapper.unmount()
  })

  it('puts the token in cap-token when solved and takes it out when the widget resets', async () => {
    const form: Record<string, unknown> = { errors: { has: () => false, get: () => null } }
    const wrapper = await mountCaptcha(form)
    const widget = wrapper.find('cap-widget').element

    widget.dispatchEvent(new CustomEvent('solve', { detail: { token: '0123456789:abc:def' } }))
    expect(form['cap-token']).toBe('0123456789:abc:def')

    widget.dispatchEvent(new CustomEvent('reset'))
    expect(form['cap-token']).toBeNull()
    wrapper.unmount()
  })
})
