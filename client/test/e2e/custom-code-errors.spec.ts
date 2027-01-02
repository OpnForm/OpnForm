import { expect, test } from '@playwright/test'
import { buildSync } from 'esbuild'
import { createHash } from 'node:crypto'
import { customCodeBoundary } from '../../lib/telemetry/custom-code-errors.js'
import { locateCustomCodeBlocks } from '../../lib/telemetry/custom-code-positions.js'

type TestWindow = typeof window & { inject: (source: string) => void, dropped: boolean[] }

// The E2E app disables Sentry. Exercise the real client config and SDK on an
// isolated origin so that we get each browser's actual stacks and no uploads.
const hashedSource = 'document.body.textContent = "executed"'
const hash = (source: string) => `'sha256-${createHash('sha256').update(source).digest('base64')}'`
const marker = '00000000-0000-0000-0000-000000000001'
const block = `<script>window.blockRuns = (window.blockRuns || 0) + 1
  addEventListener('message', event => {
    if (event.data.type === 'from-block') window.parent.postMessage(event, '*')
  })</script>`
const app = buildSync({
  stdin: {
    resolveDir: process.cwd(),
    contents: `
      import './sentry.client.config.ts'
      import { getClient } from '@sentry/nuxt'
      import { appendCustomCode, trackCustomCodeBlock } from './lib/telemetry/custom-code-errors.js'
      const options = getClient().getOptions()
      const filter = options.beforeSend
      window.dropped = []
      options.beforeSend = (event, hint) => {
        window.dropped.push(filter(event, hint) === null)
        return null
      }
      window.inject = appendCustomCode
      window.appFailure = () => { throw new Error('app failure') }
      const block = document.querySelector('[data-opnform-code]')
      if (block) trackCustomCodeBlock(block, ${JSON.stringify(block)})
    `,
  },
  define: {
    'import.meta.dev': 'false',
    'process.env.NODE_ENV': '"production"',
    'process.env.SENTRY_ENVIRONMENT': '"test"',
  },
  banner: { js: 'window.useRuntimeConfig = () => ({ public: { SENTRY_DSN_PUBLIC: "https://test@errors.invalid/1" }, app: {} });' },
  bundle: true,
  minify: true,
  write: false,
}).outputFiles[0].text

test.describe('custom code error attribution', () => {
  // HeadlessChrome would exercise the separate crawler filter for asset failures.
  test.use({ userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 11_3) AppleWebKit/605.1.15 Version/14.1 Safari/605.1.15' })

  test.beforeEach(async ({ page }) => {
    await page.route('**/*', route => {
      const url = new URL(route.request().url())
      if (url.pathname === '/_nuxt/app.js') return route.fulfill({ contentType: 'application/javascript', body: app })
      if (url.pathname === '/forms/dependency.js') return route.fulfill({
        contentType: 'application/javascript', body: 'export const value = 42',
      })
      if (url.pathname === '/customer.js' || url.pathname === '/widgets/opnform-local.js') return route.fulfill({
        contentType: 'application/javascript',
        body: 'setTimeout(() => { throw new Error("customer") })',
      })
      if (url.pathname !== '/forms/demo') return route.abort()
      const markerHash = url.searchParams.has('allow-marker') ? hash(customCodeBoundary.innerHTML) : ''
      const ssr = url.searchParams.has('block') ? `<div data-opnform-code="${marker}">${block}</div>` : ''
      return route.fulfill({
        headers: url.searchParams.has('hash')
          ? { 'Content-Security-Policy': `script-src 'self' ${hash(hashedSource)} ${markerHash}` } : {},
        contentType: 'text/html',
        body: locateCustomCodeBlocks(`<!doctype html><head>
          <script>window.syntaxFailure = () => { throw new SyntaxError('app') }; window.existing = new SyntaxError('app')</script>
          <script>window.unrelated = function onerror () { throw new Error('app') }; window.addEventListener('click', function onclick () { throw new Error('parent') })</script>
          <script defer src="/_nuxt/app.js"></script>
        </head><body>${'\n'.repeat(1020)}
          <script>window.inlineFailure = () => { throw new Error('app') }</script>${ssr}
          <script id="${customCodeBoundary.id}">${customCodeBoundary.innerHTML}</script>
        </body>`, marker),
      })
    })
    await page.goto('https://forms.example.test/forms/demo?ref=test')
  })

  for (const policy of ['hash', 'hash&allow-marker', 'meta']) {
    test(`preserves the bytes of a script authorized by CSP (${policy})`, async ({ page }) => {
      await page.goto(`https://forms.example.test/forms/demo?${policy}`)
      const meta = policy === 'meta'
        ? `<meta http-equiv="Content-Security-Policy" content="script-src ${hash(hashedSource)}">` : ''
      await page.evaluate(source => (window as TestWindow).inject(source), `${meta}<script>${hashedSource}</script>`)
      await expect(page.locator('body')).toHaveText('executed')
    })
  }

  test('keeps the SSR listener origin when submission unmounts the block before message delivery', async ({ page }) => {
    await page.goto('https://forms.example.test/forms/demo?block')
    await page.evaluate(() => {
      window.postMessage({ type: 'from-block' }, location.origin)
      document.querySelector('[data-opnform-code]')!.remove()
    })
    await expect.poll(() => page.evaluate(() => (window as TestWindow).dropped)).toEqual([true])
    await page.evaluate(() => (window as TestWindow).inject('<script>window.inlineFailure()</script>'))
    await expect.poll(() => page.evaluate(() => (window as TestWindow).dropped)).toEqual([true, false])
    expect(await page.evaluate(() => (window as TestWindow & { blockRuns: number }).blockRuns)).toBe(1)
  })

  test('named form controls cannot stop later scripts from executing', async ({ page }) => {
    await page.evaluate(() => (window as TestWindow).inject(`
      <form onsubmit="return false"><input name="attributes"><input name="addEventListener"></form>
      <script>document.body.textContent = 'executed'</script>
    `))
    await expect(page.locator('body')).toHaveText('executed')
  })

  test('leaves legacy data scripts intact for their consumers', async ({ page }) => {
    await page.evaluate(() => (window as TestWindow).inject(`
      <script language="json" id="data">{"value":"executed"}</script>
      <script>document.body.textContent = JSON.parse(document.getElementById('data').textContent).value</script>
    `))
    await expect(page.locator('body')).toHaveText('executed')
  })

  test('preserves script order, global scope and relative module imports', async ({ page }) => {
    await page.evaluate(() => (window as TestWindow).inject(`
      <script>const workspace = ['workspace']</script>
      <script data-source="form">workspace.push(document.currentScript.dataset.source)</script>
      <script type="module">
        import { value } from './dependency.js'
        document.body.textContent = [...workspace, value].join('/')
      </script>
    `))
    await expect(page.locator('body')).toHaveText('workspace/form/42')
    expect(await page.evaluate(() => (window as TestWindow).dropped)).toEqual([])
  })

  for (const [label, html, drop] of [
    ['form-submitted listener', `<script>
      addEventListener('message', event => {
        if (event.data.type === 'form-submitted') window.parent.postMessage(event, '*')
      })
      window.postMessage({ type: 'form-submitted' }, location.origin)
    </script>`, true],
    ['async callback', '<script>setTimeout(() => { throw new TypeError("async") })</script>', true],
    ['native JSON.parse from custom code', '<script>setTimeout(() => JSON.parse("invalid"))</script>', true],
    ['promise', '<script>Promise.resolve().then(() => { throw new Error("promise") })</script>', true],
    ['module', '<script type="module">throw new Error("module")</script>', true],
    ['syntax error', '<script>var = !</script>', true],
    ['external script', '<script src="/customer.js"></script>', true],
    ['OpnForm SDK', '<script src="/widgets/opnform-local.js"></script>', false],
    ['inline handler', '<img src="/missing" onerror="throw new Error(1)">', true],
    ['unrelated handler with the same name', '<img onerror="void 0"><script>setTimeout(window.unrelated)</script>', false],
    ['handler calling an app function with the same name', '<img src="/missing" onerror="window.unrelated()">', false],
    ['event bubbling to an app listener', '<button onclick="void 0">X</button><script>document.querySelector("button").click()</script>', false],
    ['application callee', '<script>window.appFailure()</script>', false],
    ['application syntax error', '<script>window.syntaxFailure()</script>', false],
    ['rethrown application syntax error', '<script>try { window.syntaxFailure() } catch (e) { throw e }</script>', false],
    ['previously constructed application syntax error', '<script>throw window.existing</script>', false],
    ['wrapped Nuxt import failure', '<script>import("/_nuxt/missing.js").catch(e => { throw new Error(e.message) })</script>', false],
    ['CSS preload failure', '<script>throw new Error("Unable to preload CSS for /_nuxt/style.css")</script>', false],
    ['application syntax error called from a named script', '<script>window.syntaxFailure()\n//# sourceURL=customer.js</script>', false],
    ['async application callback on a long page', '<script>setTimeout(window.inlineFailure); /* intentionally overlaps inline source coordinates */</script>', false],
    ['inline application callee', '<script>window.inlineFailure(); /* intentionally overlaps inline source coordinates */</script>', false],
    ['linked application cause', '<script>try { window.appFailure() } catch (cause) { throw new Error("wrapper", { cause }) }</script>', false],
    ['rejection without a source', '<script>Promise.reject("unknown")</script>', false],
  ] as const) {
    test(label, async ({ page }) => {
      await page.evaluate(source => (window as TestWindow).inject(source), html)
      await expect.poll(() => page.evaluate(() => (window as TestWindow).dropped)).toEqual([drop])
    })
  }
})
