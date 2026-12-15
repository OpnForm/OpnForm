import { afterEach, expect, it, vi } from 'vitest'
import { fetchInstallationConfig } from '../../server/utils/fetchInstallationConfig.js'

const refused = { cause: { cause: { code: 'ECONNREFUSED' } } }
const privateApiBase = 'http://backend.test'
const path = '/content/plans'

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

it('propagates a persistent refusal after one bounded retry on the same origin', async () => {
  vi.useFakeTimers()
  vi.stubGlobal('useRuntimeConfig', () => ({ privateApiBase }))
  const lastError = new Error('still unavailable', { cause: refused.cause })
  const fetch = vi.fn().mockRejectedValueOnce(refused).mockRejectedValue(lastError)
  vi.stubGlobal('$fetch', fetch)

  const result = expect(fetchInstallationConfig(path)).rejects.toBe(lastError)
  await vi.runAllTimersAsync()
  await result
  expect(fetch).toHaveBeenCalledTimes(2)
  expect(fetch).toHaveBeenLastCalledWith(path, expect.objectContaining({
    baseURL: privateApiBase, retry: 0, signal: expect.any(AbortSignal),
  }))
})

it.each([
  [privateApiBase, { response: { status: 500 } }],
  [privateApiBase, { cause: { cause: { code: 'ENOTFOUND' } } }],
  [null, refused],
])('does not retry HTTP errors, DNS errors or public API reads (%s, %j)', async (base, error) => {
  vi.stubGlobal('useRuntimeConfig', () => ({ privateApiBase: base, public: { apiBase: 'https://public.test' } }))
  const fetch = vi.fn().mockRejectedValue(error)
  vi.stubGlobal('$fetch', fetch)
  await expect(fetchInstallationConfig(path)).rejects.toBe(error)
  expect(fetch).toHaveBeenCalledTimes(1)
})
