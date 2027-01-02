import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createServer } from 'node:http'
import { spawn } from 'node:child_process'
import { access, readdir } from 'node:fs/promises'

const client = new URL('../', import.meta.url)
const listen = (server) => new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server.address().port)))
const close = (server) => new Promise((resolve) => server.close(resolve))

async function startClient(t, backendPort, runtimeOverrides = {}) {
  await access(new URL('.output/server/index.mjs', client))
  const reservation = createServer()
  const port = await listen(reservation)
  await close(reservation)
  const origin = `http://127.0.0.1:${port}`
  const child = spawn(process.execPath, ['.output/server/index.mjs'], {
    cwd: client,
    env: {
      PATH: process.env.PATH,
      NODE_ENV: 'production', NITRO_HOST: '127.0.0.1', NITRO_PORT: String(port),
      NUXT_PUBLIC_API_BASE: `http://127.0.0.1:${backendPort}`,
      NUXT_PRIVATE_API_BASE: `http://127.0.0.1:${backendPort}`,
      NUXT_PUBLIC_APP_URL: origin,
      NUXT_PUBLIC_ENV: 'testing', NUXT_API_SECRET: 'local-test-only',
      ...runtimeOverrides
    }
  })
  t.after(async () => {
    if (child.exitCode !== null || child.signalCode !== null) return
    const exited = new Promise((resolve) => child.once('exit', resolve))
    child.kill('SIGTERM')
    await exited
  })
  let output = ''
  child.stdout.on('data', (data) => { output += data })
  child.stderr.on('data', (data) => { output += data })
  for (let i = 0; i < 100; i++) {
    if (output.includes('Listening on')) return origin
    if (child.exitCode !== null) assert.fail(`Nuxt exited with ${child.exitCode}: ${output}`)
    await new Promise((resolve) => setTimeout(resolve, 100))
  }
  assert.fail(`Nuxt did not start: ${output}`)
}

test('built Nuxt exits setup immediately, then reuses configuration across SSR pages and 404s', { timeout: 30000 }, async (t) => {
  const calls = new Map()
  let setupRequired = true
  const backend = createServer((req, res) => {
    calls.set(req.url, (calls.get(req.url) || 0) + 1)
    res.setHeader('content-type', 'application/json')
    res.end(JSON.stringify(req.url === '/content/feature-flags'
      ? { self_hosted: true, setup_required: setupRequired, services: {}, billing: { enabled: false }, license: null }
      : req.url === '/content/plans' ? { tiers: { free: { name: 'Free' } } } : { data: [] }))
  })
  try {
    const origin = await startClient(t, await listen(backend))
    const pending = await fetch(`${origin}/cache-test-missing-page`, { redirect: 'manual' })
    assert.equal(pending.status, 302)
    assert.equal(pending.headers.get('location'), '/setup')
    const setup = await fetch(`${origin}/setup`)
    assert.equal(setup.status, 200)
    await setup.text()
    assert.equal(calls.get('/content/feature-flags'), 2)

    // Model registration completing in Laravel while the same Nuxt process runs.
    setupRequired = false
    for (const path of ['/', '/', '/cache-test-missing-page', '/cache-test-missing-page', '/']) {
      const response = await fetch(`${origin}${path}`, { signal: AbortSignal.timeout(5000) })
      const html = await response.text()
      assert.equal(response.status, path === '/' ? 200 : 404)
      assert.ok(html.includes('featureFlags') && html.includes('planCatalog'), 'SSR includes hydrated configuration')
    }
    assert.equal(calls.get('/content/feature-flags'), 3)
    assert.equal(calls.get('/content/plans'), 1)
    const assets = new Set(await readdir(new URL('.output/public/_nuxt/', client)))
    const hashedFile = [...assets].find(name => name.endsWith('.js') && assets.has(`${name}.br`))
    assert.ok(hashedFile, 'Nuxt emits at least one JavaScript asset with a Brotli variant')
    const script = await fetch(`${origin}/_nuxt/${hashedFile}`, { headers: { 'accept-encoding': 'br' } })
    assert.equal(script.status, 200)
    assert.equal(script.headers.get('cache-control'), 'public, max-age=31536000, immutable')
    assert.equal(script.headers.get('content-encoding'), 'br')
    assert.ok((await script.text()).length > 0)
    const regular = await fetch(`${origin}/img/logo.svg`)
    assert.equal(regular.status, 200)
    assert.equal(regular.headers.get('cache-control'), 'public, max-age=3600')
    const conditional = await fetch(`${origin}/img/logo.svg`, { headers: { 'if-none-match': regular.headers.get('etag') } })
    assert.equal(conditional.status, 304)
    const missing = await fetch(`${origin}/img/does-not-exist.png`)
    assert.equal(missing.status, 404)
    assert.ok(!/immutable|max-age=[1-9]/.test(missing.headers.get('cache-control') || ''))
    const login = await fetch(`${origin}/login`)
    assert.equal(login.headers.get('cache-control'), 'private, no-store')
  } finally {
    await close(backend)
  }
})

test('built Nuxt redirects an unpublished form temporarily and serves it after publication', { timeout: 30000 }, async (t) => {
  const form = { id: 1, slug: 'pending-form', title: 'Published form', language: 'en', properties: [] }
  const path = `/forms/${form.slug}`
  let published = false
  const backend = createServer((req, res) => {
    let data = {}
    if (req.url === '/content/feature-flags') {
      data = { self_hosted: true, setup_required: false, services: {}, billing: { enabled: false }, license: null }
    } else if (req.url === '/content/plans') {
      data = { tiers: { free: { name: 'Free' } } }
    } else if (req.url === path) {
      res.statusCode = published ? 200 : 404
      if (published) data = form
    }
    res.setHeader('content-type', 'application/json')
    res.end(JSON.stringify(data))
  })
  t.after(() => close(backend))
  const target = 'https://example.test/landing'
  const origin = await startClient(t, await listen(backend), { NUXT_PUBLIC_ROOT_REDIRECT_URL: target })
  const read = (route) => fetch(`${origin}${route}`, { redirect: 'manual', signal: AbortSignal.timeout(5000) })

  const draft = await read(path)
  assert.equal(draft.status, 302)
  assert.equal(draft.headers.get('location'), target)
  await draft.text()

  published = true
  const live = await read(path)
  assert.equal(live.status, 200)
  assert.match(await live.text(), /Published form/)

  const home = await read('/')
  assert.equal(home.status, 301)
  assert.equal(home.headers.get('location'), target)
  await home.text()
})

test('cold SSR renders with fallback configuration during persistent connection refusal', { timeout: 15000 }, async (t) => {
  const backend = createServer()
  const port = await listen(backend)
  await close(backend)
  const origin = await startClient(t, port)
  const response = await fetch(`${origin}/`, { signal: AbortSignal.timeout(5000) })
  assert.equal(response.status, 200)
  const html = await response.text()
  assert.ok(html.includes('featureFlags') && html.includes('planCatalog'))
})

test('self-hosted robots and sitemap use the public host and omit Cloud marketing pages', { timeout: 30000 }, async (t) => {
  const backend = createServer((req, res) => {
    res.setHeader('content-type', 'application/json')
    if (req.url === '/sitemap-urls') return res.end('["/templates/survey"]')
    res.end(JSON.stringify(req.url === '/content/feature-flags' ? { self_hosted: true } : { tiers: {} }))
  })
  t.after(() => close(backend))
  const origin = await startClient(t, await listen(backend), { NUXT_PUBLIC_APP_URL: '/' })
  const headers = { 'x-forwarded-host': 'forms.example.test', 'x-forwarded-proto': 'https' }
  const get = async path => {
    const response = await fetch(origin + path, { headers })
    assert.equal(response.status, 200)
    return response.text()
  }
  assert.match(await get('/robots.txt'), /^Sitemap: https:\/\/forms\.example\.test\/sitemap\.xml$/m)
  const sitemap = await get('/sitemap.xml')
  assert.ok(sitemap.includes('<loc>https://forms.example.test/templates/survey</loc>'))
  assert.doesNotMatch(sitemap, /<loc>[^<]*\/features[/<]/)
  const home = await get('/')
  assert.match(home, /href="\/login"/)
  assert.doesNotMatch(home, /https:\/\/opnform\.com\/#software/)
})

test('login branding follows the self-hosted instance and never overrides Cloud', { timeout: 30000 }, async (t) => {
  const flags = {
    self_hosted: true, setup_required: false, services: {}, billing: { enabled: false },
    branding: { name: 'Atelier Forms', favicon_url: 'https://example.test/atelier.png', hide_attribution: true }
  }
  const backend = createServer((req, res) => {
    res.setHeader('content-type', 'application/json')
    res.end(JSON.stringify(req.url === '/content/feature-flags' ? flags : { tiers: {} }))
  })
  t.after(() => close(backend))
  const origin = await startClient(t, await listen(backend))
  const login = async () => {
    const response = await fetch(origin + '/login')
    assert.equal(response.status, 200)
    return response.text()
  }
  const branded = await login()
  assert.match(branded, /<title>Login - Atelier Forms<\/title>/)
  assert.match(branded, /Log in to Atelier Forms/)
  assert.match(branded, /rel="manifest"/)
  const manifest = await fetch(origin + '/api/instance.webmanifest')
  const app = await manifest.json()
  assert.equal(app.name, 'Atelier Forms')
  assert.deepEqual(app.icons, [{ src: flags.branding.favicon_url, sizes: '512x512', type: 'image/png' }])
  assert.match(branded, /rel="apple-touch-icon"[^>]+atelier.png/)
  flags.self_hosted = false
  const cloud = await login()
  assert.match(cloud, /<title>Login - OpnForm<\/title>/)
  assert.match(cloud, /Log in to OpnForm/)
  assert.doesNotMatch(cloud, /rel="manifest"/)
  assert.equal((await fetch(origin + '/api/instance.webmanifest')).status, 404)
})

test('template HTML follows license changes on self-hosted and remains cached on Cloud', { timeout: 30000 }, async (t) => {
  const flags = { self_hosted: true, setup_required: false, branding: { name: 'Acme Forms' } }
  const backend = createServer((req, res) => {
    res.setHeader('content-type', 'application/json')
    res.end(JSON.stringify(req.url === '/content/feature-flags' ? flags : { tiers: {}, data: [] }))
  })
  t.after(() => close(backend))
  const origin = await startClient(t, await listen(backend))
  const templates = () => fetch(origin + '/templates')
  const branded = await templates()
  const brandedHtml = await branded.text()
  assert.match(brandedHtml, /<title>Form Templates - Acme Forms<\/title>/)
  assert.doesNotMatch(brandedHtml, /"@type":"CollectionPage"/)
  flags.branding.name = null
  const unlicensed = await templates()
  assert.match(await unlicensed.text(), /<title>Form Templates - OpnForm<\/title>/)
  assert.match(unlicensed.headers.get('cache-control'), /no-store/)

  flags.self_hosted = false
  delete flags.branding
  const cloud = await templates()
  const cloudHtml = await cloud.text()
  assert.match(cloudHtml, /<title>Free Online Form Templates - OpnForm<\/title>/)
  assert.match(cloudHtml, /"@type":"CollectionPage"/)
  assert.match(cloud.headers.get('cache-control'), /s-maxage=3600/)
})

for (const selfHosted of [true, false]) {
  const mode = selfHosted ? 'Self-hosted' : 'Cloud'
  test(`${mode} template categories and details render with the expected structured data`, { timeout: 30000 }, async (t) => {
    const flags = { self_hosted: selfHosted, setup_required: false }
    const faq = { question: 'Who can sign up?', answer: '<strong>Anyone</strong>' }
    const templates = new Map([
      ['/templates/signup', [faq]],
      ['/templates/wrapped', { questions: [faq] }],
      ['/templates/legacy', { questions_and_answers: [faq] }],
      ['/templates/empty', { questions: [null, { question: 'Incomplete' }] }]
    ])
    const backend = createServer((req, res) => {
      res.setHeader('content-type', 'application/json')
      if (req.url === '/content/feature-flags') return res.end(JSON.stringify(flags))
      if (templates.has(req.url)) {
        return res.end(JSON.stringify({
          slug: req.url.split('/').pop(), name: 'Signup', short_description: 'Collect registrations',
          structure: { title: 'Signup', properties: [] }, questions: templates.get(req.url)
        }))
      }
      res.end(JSON.stringify({ tiers: {}, data: [] }))
    })
    t.after(() => close(backend))
    const origin = await startClient(t, await listen(backend))
    for (const [path, type] of [
      ['/templates/types/lead_generation_forms', 'CollectionPage'],
      ['/templates/industries/charity_forms', 'CollectionPage'],
      ...Array.from(templates.keys(), path => [path, 'CreativeWork'])
    ]) {
      await t.test(path, async () => {
        const response = await fetch(origin + path, { redirect: 'manual' })
        const html = await response.text()
        assert.equal(response.status, 200)
        assert.doesNotMatch(html, /We could not find this (type|industry|template)/)
        assert.equal(html.includes(`"@type":"${type}"`), !selfHosted)
        if (type !== 'CreativeWork') return

        const hasFaq = path !== '/templates/empty'
        assert.equal(html.includes('Frequently asked questions'), hasFaq)
        assert.equal(html.includes('"@type":"FAQPage"'), hasFaq && !selfHosted)
        if (!hasFaq) return

        assert.match(html, /<dt[^>]*>Who can sign up\?<\/dt>/)
        const answer = path === '/templates/signup' ? '<strong>Anyone</strong>' : '&lt;strong&gt;Anyone&lt;/strong&gt;'
        assert.ok(html.includes(`>${answer}</dd>`))
      })
    }
  })
}
