import { afterEach, describe, expect, it, vi } from 'vitest'

afterEach(() => {
  vi.unstubAllEnvs()
  vi.unstubAllGlobals()
  vi.resetModules()
})

describe('sitemap API source', () => {
  it.each(['https://api.opnform.com', 'https://forms.example.com/api/', '/api', '', undefined])(
    'fetches the cached template inventory from runtime API base %s',
    async (base) => {
      const urls = [{ loc: '/templates/contact' }]
      const fetch = vi.fn().mockResolvedValue(urls)
      vi.stubGlobal('$fetch', fetch)
      vi.stubGlobal('useRuntimeConfig', () => ({ public: { apiBase: base } }))
      vi.stubGlobal('defineCachedFunction', handler => handler)
      vi.stubGlobal('defineEventHandler', handler => handler)

      const { default: source } = await import('../../server/api/sitemap-template-urls.get.js')
      const { default: sitemap } = await import('../../sitemap.js')

      expect(await source()).toBe(urls)
      expect(fetch).toHaveBeenCalledWith('/sitemap-urls', { baseURL: base, timeout: 5000 })
      expect(sitemap.sources).toEqual(['/api/sitemap-template-urls'])
      expect(sitemap.cacheMaxAgeSeconds).toBe(false)
    },
  )
})

describe('self-hosted sitemap', () => {
  it('excludes redirected marketing pages and keeps the local template catalog', async () => {
    vi.stubEnv('SELF_HOSTED', 'true')
    vi.resetModules()
    const { default: sitemap } = await import('../../sitemap.js')
    const { createFilter } = await import('nuxtseo-shared/utils')
    const include = createFilter({ exclude: sitemap.exclude })

    for (const path of ['/', '/enterprise', '/pricing', '/industry', '/mcp', '/form-builder-for-chatgpt', '/features', '/features/custom-smtp', '/integrations', '/integrations/slack', '/opnform-vs-typeform', '/privacy-policy', '/terms-conditions']) {
      expect(include(path), path).toBe(false)
    }
    expect(include('/templates')).toBe(true)
    expect(include('/templates/contact')).toBe(true)
    const urls = await sitemap.urls()
    expect(urls.some(({ url }) => url === '/form-builder-for-chatgpt')).toBe(false)
    for (const path of ['/open-source-form-builder', '/self-hosted-form-builder']) {
      expect(include(path)).toBe(false)
      expect(urls.some(({ url }) => url === path)).toBe(false)
    }
    expect(urls.some(({ url }) => url.startsWith('/integrations'))).toBe(false)
    expect(urls.some(({ url }) => url.startsWith('/features'))).toBe(false)
    expect(urls.some(({ url }) => url.startsWith('/templates'))).toBe(true)
  })

  it.each(['https://api.opnform.com', '/api'])('keeps cloud marketing pages with API base %s', async (apiBase) => {
    vi.stubEnv('SELF_HOSTED', 'false')
    vi.stubEnv('NUXT_PUBLIC_SELF_HOSTED', 'false')
    vi.stubEnv('NUXT_PUBLIC_API_BASE', apiBase)
    vi.resetModules()
    const { default: sitemap } = await import('../../sitemap.js')
    const { createFilter } = await import('nuxtseo-shared/utils')
    const include = createFilter({ exclude: sitemap.exclude })
    expect(include('/')).toBe(true)
    expect(include('/enterprise')).toBe(true)
    expect(include('/opnform-vs-typeform')).toBe(true)
    expect(include('/chatgpt')).toBe(false)
    const urls = await sitemap.urls()
    expect(urls.some(({ url }) => url === '/form-builder-for-chatgpt')).toBe(true)
    for (const path of ['/open-source-form-builder', '/self-hosted-form-builder']) {
      expect(include(path)).toBe(true)
      expect(urls.some(({ url }) => url === path)).toBe(true)
    }
    expect(include('/self-hosted-form-builder/license')).toBe(false)
    expect(urls.some(({ url }) => url.startsWith('/integrations'))).toBe(true)
    expect(urls.some(({ url }) => url === '/features/custom-smtp')).toBe(true)
    const features = urls.map(({ url }) => url).filter(url => url.startsWith('/features/'))
    expect(features).toContain('/features/rest-api')
    for (const slug of ['account-registration', 'account-recovery', 'profile-settings', 'personal-api-tokens', 'manage-api-tokens', 'plans-and-billing']) {
      expect(features).not.toContain(`/features/${slug}`)
    }
  })
})


describe('runtime sitemap policy for published images', () => {
  async function prepare(flags: unknown) {
    vi.stubGlobal('defineNitroPlugin', (plugin: unknown) => plugin)
    const fetch = vi.fn(() => Promise.resolve(flags))
    vi.stubGlobal('$fetch', fetch)
    const hook = vi.fn()
    const { default: register } = await import('../../server/plugins/self-hosted-sitemap.js')
    register({ hooks: { hook } })
    expect(hook.mock.calls[0][0]).toBe('sitemap:resolved')
    return { resolve: hook.mock.calls[0][1], fetch }
  }

  const translatedPaths = ['/', '/enterprise', '/pricing', '/features', '/features/rest-api', '/integrations/slack', '/opnform-vs-typeform', '/form-builder-for-chatgpt', '/report-abuse']
  const paths = [...translatedPaths, '/privacy-policy', '/templates', '/templates/contact', '/forms/contact']

  it('filters the rendered sitemap using the actual installation mode', async () => {
    const { resolve, fetch } = await prepare({ self_hosted: true })
    const context = { urls: paths.map(path => ({ loc: `https://forms.example.test${path}` })) }
    await resolve(context)
    expect(context.urls.map(url => new URL(url.loc).pathname)).toEqual(['/templates', '/templates/contact', '/forms/contact'])
    expect(fetch).toHaveBeenCalledWith('/api/feature-flags', { retry: 0 })
  })

  it('keeps the original URLs and adds localized versions only for available pages', async () => {
    const { resolve } = await prepare({ self_hosted: false })
    const urls = paths.map(loc => ({ loc }))
    const context = { urls }
    await resolve(context)
    expect(context.urls.map(({ loc }) => loc)).toEqual([
      ...paths,
      ...translatedPaths.flatMap(path => ['fr', 'es', 'de', 'pt', 'it', 'nl'].map(locale => `/${locale}${path === '/' ? '' : path}`)),
    ])
  })

  it('preserves the build-time fallback if the flags endpoint is unavailable', async () => {
    vi.stubEnv('SELF_HOSTED', 'false')
    const { resolve, fetch } = await prepare(null)
    try {
      fetch.mockRejectedValue(new Error('API unavailable'))
      const context = { urls: [{ loc: '/pricing' }, { loc: '/templates' }] }
      await resolve(context)
      expect(context.urls.map(({ loc }) => loc)).toEqual(['/pricing', '/templates', '/fr/pricing', '/es/pricing', '/de/pricing', '/pt/pricing', '/it/pricing', '/nl/pricing'])
    } finally {
      vi.unstubAllEnvs()
    }
  })

  it('keeps only the English URLs for legal documents', async () => {
    const { resolve, fetch } = await prepare({ self_hosted: false })
    const context = { urls: [{ loc: '/privacy-policy' }, { loc: '/terms-conditions' }] }
    await resolve(context)
    expect(context.urls.map(({ loc }) => loc)).toEqual(['/privacy-policy', '/terms-conditions'])
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it('preserves the original URLs if the installation mode is unknown', async () => {
    vi.stubEnv('SELF_HOSTED', undefined)
    vi.stubEnv('NUXT_PUBLIC_SELF_HOSTED', undefined)
    vi.stubEnv('NUXT_PUBLIC_APP_URL', undefined)
    try {
      const { resolve, fetch } = await prepare(null)
      fetch.mockRejectedValue(new Error('API unavailable'))
      const urls = [{ loc: '/pricing' }, { loc: '/templates' }]
      const context = { urls }
      await resolve(context)
      expect(context.urls).toBe(urls)
    } finally {
      vi.unstubAllEnvs()
    }
  })

  it('keeps filtering when a previously identified self-hosted API is unavailable', async () => {
    const { resolve, fetch } = await prepare({ self_hosted: true })
    const urls = [{ loc: '/pricing' }, { loc: '/templates' }]
    await resolve({ urls })
    fetch.mockRejectedValue(new Error('API unavailable'))
    const context = { urls }
    await resolve(context)
    expect(context.urls).toEqual([{ loc: '/templates' }])
  })
})
