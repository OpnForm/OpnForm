import { describe, expect, it, vi } from 'vitest'
import { createBrowserNoiseFilter } from '../../lib/telemetry/browser-noise.js'

const moduleFailure = 'Failed to fetch dynamically imported module: https://assets.example/_nuxt/form.js?v=1'
const cssFailure = 'Unable to preload CSS for /_nuxt/form.css'
const safariFailure = 'Importing a module script failed.'
const rejection = 'Non-Error promise rejection captured with value: Object Not Found Matching Id:1234, MethodName:update, ParamCount:4'
const bot = { userAgent: 'Mozilla/5.0 (compatible; Googlebot/2.1)' }

function exception (value: string, type = 'TypeError') {
  return { exception: { values: [{ type, value }] } }
}

describe('browser noise', () => {
  it.each([
    'meta-webindexer/1.1', 'Googlebot/2.1', 'crawler', 'GoogleOther', 'bingbot',
    'Baiduspider', 'Mediapartners-Google', 'AdsBot-Google-Mobile', 'Storebot-Google',
    'HeadlessChrome/128.0', 'Amazonbot', 'Applebot', 'YisouSpider', 'DuckDuckBot',
  ])('drops only asset failures for %s', (userAgent) => {
    const drop = createBrowserNoiseFilter()
    for (const value of [moduleFailure, cssFailure, safariFailure, 'error loading dynamically imported module: /_nuxt/app.mjs']) {
      expect(drop(exception(value), { userAgent })).toBe(true)
      expect(drop(exception(value), { userAgent: 'Mozilla/5.0' })).toBe(false)
    }
    expect(drop(exception('Cannot read properties of undefined'), { userAgent })).toBe(false)
  })

  it.each([
    ['FetchError', '[POST] /api/submissions: 422 Unprocessable Entity'],
    ['FetchError', '[GET] /api/auth: 401 Unauthorized'],
    ['FetchError', '[POST] /api/payments/422: 500 Server Error'],
    ['TypeError', 'Failed to fetch'],
    ['Error', 'Failed to load resource'],
    ['TypeError', 'Load failed'],
    ['Error', 'Script error.'],
    ['Error', 'Unable to preload CSS for /api/payments'],
    ['TypeError', 'Failed to fetch dynamically imported module: /api/auth'],
    ['Error', 'Submission failed: ' + moduleFailure],
    ['FetchError', moduleFailure],
  ])('retains %s %s even on a crawler or repeat capture', (type, value) => {
    const drop = createBrowserNoiseFilter()
    expect(drop(exception(value, type), bot)).toBe(false)
    expect(drop(exception(value, type), bot)).toBe(false)
  })

  it('deduplicates across wrappers without extending the window and preserves the resource and release', () => {
    const drop = createBrowserNoiseFilter()
    const first = { ...exception(moduleFailure), release: 'test-release' }
    const original = structuredClone(first)
    const wrapped = exception(moduleFailure)
    wrapped.exception.values.push({ type: 'NuxtError', value: 'TypeError: ' + moduleFailure })

    expect(drop(first, { now: 0 })).toBe(false)
    expect(first).toEqual({ ...original, fingerprint: ['nuxt-asset', 'js'] })
    expect(drop(exception(moduleFailure, 'Error'), { now: 200 })).toBe(true)
    expect(drop(wrapped, { now: 999 })).toBe(true)
    expect(drop(wrapped, { now: 1000 })).toBe(false)
    expect(drop(exception(moduleFailure, 'NuxtError'), { now: 1001 })).toBe(true)

    const mixed = exception(moduleFailure)
    mixed.exception.values.push({ type: 'Error', value: 'Payment failed' })
    expect(drop(mixed, bot)).toBe(false)
  })

  it.each([cssFailure, safariFailure, moduleFailure])('scopes repeats of %s to the page and resource', (value) => {
    const drop = createBrowserNoiseFilter()
    const page = { now: 1, pageUrl: '/forms/a', userAgent: 'MyRobotBrowser' }
    expect(drop(exception(value), page)).toBe(false)
    expect(drop(exception(value), page)).toBe(true)
    expect(drop(exception(value), { ...page, pageUrl: '/forms/b' })).toBe(false)
    expect(drop(exception(moduleFailure.replace('v=1', 'v=2')), page)).toBe(false)
    expect(drop(exception(cssFailure.replace('form', 'other')), page)).toBe(false)
  })

  it('bounds the number of recently recorded keys', () => {
    const drop = createBrowserNoiseFilter()
    for (let n = 0; n < 200; n++) {
      expect(drop(exception(moduleFailure), { now: 0, pageUrl: String(n) })).toBe(false)
    }
    expect(drop(exception(moduleFailure), { now: 1, pageUrl: '0' })).toBe(false)
    expect(drop(exception(moduleFailure), { now: 1, pageUrl: '199' })).toBe(true)
  })

  it('keeps 5% of only the exact frameless rejection', () => {
    const drop = createBrowserNoiseFilter()
    const event = exception(rejection, 'UnhandledRejection')
    expect(drop(event, { random: () => 0.0499 })).toBe(false)
    expect(drop(event, { random: () => 0.05 })).toBe(true)

    const random = vi.fn(() => 0.99)
    const stacktrace = { frames: [{ filename: '/_nuxt/app.js' }] }
    const framed = { ...event.exception.values[0], stacktrace }
    for (const other of [
      exception(rejection, 'Error'),
      exception(rejection + ' extra', 'UnhandledRejection'),
      ...['1234', 'update', 'ParamCount:4'].map(part => exception(rejection.replace(part, 'other'), 'UnhandledRejection')),
      { exception: { values: [framed] } },
      { exception: { values: [...event.exception.values, framed] } },
      { ...event, stacktrace },
      { ...event, threads: { values: [{ stacktrace }] } },
      { message: rejection },
    ]) {
      expect(drop(other, { random })).toBe(false)
    }
    expect(random).not.toHaveBeenCalled()
  })
})

it('runs the filter in beforeSend and preserves API failures, resource diagnostics and release data', async () => {
  const init = vi.fn()
  vi.doMock('@sentry/nuxt', () => ({ init, thirdPartyErrorFilterIntegration: vi.fn() }))
  vi.stubGlobal('useRuntimeConfig', () => ({ public: {}, app: {} }))
  vi.stubGlobal('useAuthStore', () => ({}))
  vi.stubGlobal('window', { location: { origin: 'https://app.example' } })
  vi.stubGlobal('navigator', { userAgent: 'Mozilla/5.0' })
  try {
    await import('../../sentry.client.config')
    const { beforeSend } = init.mock.calls[0][0]
    for (const error of [
      exception('[POST] /api/submissions: 422', 'FetchError'),
      exception('[POST] /api/auth: 401', 'FetchError'),
      exception('[POST] /api/payments/401: 500', 'FetchError'),
      exception('Failed to load resource', 'Error'),
    ]) {
      expect(beforeSend(error, {})).toBe(error)
    }
    const asset = { ...exception(moduleFailure), release: 'test-release' }
    expect(beforeSend(asset, {})).toEqual({ ...exception(moduleFailure), release: 'test-release', fingerprint: ['nuxt-asset', 'js'] })
    expect(beforeSend(exception(moduleFailure, 'Error'), {})).toBeNull()
    vi.stubGlobal('navigator', bot)
    expect(beforeSend(exception(safariFailure), {})).toBeNull()
  } finally {
    vi.doUnmock('@sentry/nuxt')
    vi.unstubAllGlobals()
  }
})
