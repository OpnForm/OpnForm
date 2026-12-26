import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  buildHCaptchaScriptUrl,
  DEFAULT_HCAPTCHA_SCRIPT_URL,
} from '../../lib/captcha/hcaptcha.js'

afterEach(() => {
  vi.unstubAllEnvs()
  vi.resetModules()
})

describe('hCaptcha script endpoint', () => {
  it('keeps the hCaptcha loader as the default', () => {
    const url = new URL(buildHCaptchaScriptUrl(undefined, 'ready', 'https://forms.example.test'))

    expect(`${url.origin}${url.pathname}`).toBe(DEFAULT_HCAPTCHA_SCRIPT_URL)
    expect(Object.fromEntries(url.searchParams)).toEqual({
      render: 'explicit',
      onload: 'ready',
      recaptchacompat: 'off',
    })
  })

  it('uses an administrator-configured compatible loader and preserves its query parameters', () => {
    const url = new URL(buildHCaptchaScriptUrl(
      'https://captcha.example.test/1/api.js?tenant=opnform',
      'fcaptchaReady',
      'https://forms.example.test'
    ))

    expect(`${url.origin}${url.pathname}`).toBe('https://captcha.example.test/1/api.js')
    expect(Object.fromEntries(url.searchParams)).toEqual({
      tenant: 'opnform',
      render: 'explicit',
      onload: 'fcaptchaReady',
      recaptchacompat: 'off',
    })
  })

  it('exposes the hCaptcha loader through runtime configuration by default', async () => {
    vi.stubEnv('NUXT_PUBLIC_H_CAPTCHA_SCRIPT_URL', '')

    const { default: config } = await import('../../runtimeConfig.js')

    expect(config.public.hCaptchaScriptUrl).toBe(DEFAULT_HCAPTCHA_SCRIPT_URL)
  })

  it('exposes an administrator-configured loader through runtime configuration', async () => {
    vi.stubEnv('NUXT_PUBLIC_H_CAPTCHA_SCRIPT_URL', 'https://captcha.example.test/1/api.js')

    const { default: config } = await import('../../runtimeConfig.js')

    expect(config.public.hCaptchaScriptUrl).toBe('https://captcha.example.test/1/api.js')
  })
})
