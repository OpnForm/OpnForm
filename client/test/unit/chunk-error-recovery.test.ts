import { describe, expect, it, vi } from 'vitest'
import { createChunkErrorRecovery, hasChunkReload } from '../../lib/chunk-error-recovery.js'

describe('createChunkErrorRecovery', () => {
  it('reloads immediately with persistent loop protection', () => {
    const reload = vi.fn()
    const recover = createChunkErrorRecovery({ reload, isReloadBlocked: () => false })

    const error = new TypeError('Importing a module script failed.')
    expect(recover({ error })).toBe(true)
    expect(hasChunkReload(error)).toBe(true)
    expect(hasChunkReload(new Error(error.message, { cause: error }))).toBe(true)
    expect(hasChunkReload(new Error(error.message))).toBe(false)
    expect(reload).toHaveBeenCalledWith({
      persistState: true,
      ttl: 60_000,
    })
  })

  it('deduplicates chunk errors while recovery is already in progress', () => {
    const reload = vi.fn()
    const recover = createChunkErrorRecovery({ reload, isReloadBlocked: () => false })

    expect(recover({ error: new Error('Importing a module script failed.') })).toBe(true)
    const secondError = new Error('Second failure')
    expect(recover({ error: secondError })).toBe(false)
    expect(hasChunkReload(secondError)).toBe(true)
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('reports CSS preload failures once when reload loop protection blocks recovery', () => {
    const reload = vi.fn()
    const reportBlockedCss = vi.fn()
    const recover = createChunkErrorRecovery({ reload, isReloadBlocked: () => true, reportBlockedCss })
    const error = new Error('Unable to preload CSS for /_nuxt/example.css')

    expect(recover({ error })).toBe(false)
    expect(hasChunkReload(error)).toBe(false)
    expect(recover({ error })).toBe(false)
    expect(reportBlockedCss).toHaveBeenCalledExactlyOnceWith(error)
    expect(reload).not.toHaveBeenCalled()
  })

  it('reports later failures and allows recovery again if the document did not unload', () => {
    vi.useFakeTimers()
    try {
      const reload = vi.fn()
      const reportBlockedCss = vi.fn()
      const isReloadBlocked = vi.fn().mockReturnValueOnce(false).mockReturnValueOnce(true).mockReturnValue(false)
      const recover = createChunkErrorRecovery({ reload, isReloadBlocked, reportBlockedCss })

      expect(recover({ error: new Error('First failure') })).toBe(true)
      vi.advanceTimersByTime(1_001)

      const blockedError = new Error('Unable to preload CSS for /_nuxt/example.css')
      expect(recover({ error: blockedError })).toBe(false)
      expect(hasChunkReload(blockedError)).toBe(false)
      expect(reportBlockedCss).toHaveBeenCalledExactlyOnceWith(blockedError)
      expect(reload).toHaveBeenCalledTimes(1)

      vi.advanceTimersByTime(60_000)
      expect(recover({ error: new Error('Later failure') })).toBe(true)
      expect(reload).toHaveBeenCalledTimes(2)
    } finally {
      vi.useRealTimers()
    }
  })
})

vi.mock('@sentry/nuxt', () => ({ captureException: vi.fn() }))

it.each(['input', 'change'])('protects unsaved data after %s while reporting blocked CSS and retries', async (name) => {
  const reload = vi.fn()
  const hook = vi.fn()
  const browser = new EventTarget()
  vi.stubGlobal('window', browser)
  vi.stubGlobal('defineNuxtPlugin', plugin => plugin)
  vi.stubGlobal('reloadNuxtApp', reload)
  try {
    const { default: plugin } = await import('../../plugins/0.error-handler.client.js')
    const { captureException } = await import('@sentry/nuxt')
    vi.mocked(captureException).mockClear()
    plugin({ hook })
    const recover = hook.mock.calls[0][1]
    browser.dispatchEvent(new Event(name))
    const errors = ['first', 'second', 'first'].map(asset => new Error(`Unable to preload CSS for /_nuxt/${asset}.css`))
    for (const error of errors) {
      expect(recover({ error })).toBe(false)
      expect(hasChunkReload(error)).toBe(false)
    }
    expect(reload).not.toHaveBeenCalled()
    expect(vi.mocked(captureException).mock.calls.map(([error]) => error)).toEqual(errors)
  } finally {
    vi.unstubAllGlobals()
  }
})
