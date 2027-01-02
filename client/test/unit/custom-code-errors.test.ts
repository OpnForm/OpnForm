// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { appendCustomCode, customCodeBoundary, shouldDropCustomCodeError, trackCustomCodeBlock, trackCustomCodeErrors } from '../../lib/telemetry/custom-code-errors.js'
import { locateCustomCodeBlocks } from '../../lib/telemetry/custom-code-positions.js'

const inline = 'opnform-custom-code:///inline.js'
const app = 'https://assets.example/_nuxt/app.js'
const widget = 'https://forms.example/widgets/opnform-local.js'
const external = 'https://forms.example/customer.js?v=1'

function exception (...filenames: string[]) {
  return { stacktrace: { frames: filenames.map(filename => ({ filename })) } }
}

function report (...values: ReturnType<typeof exception>[]) {
  return { exception: { values } }
}

afterEach(() => {
  document.head.replaceChildren()
  document.body.replaceChildren()
})

it('keeps script content unchanged when telemetry is disabled', async () => {
  vi.resetModules()
  const disabled = await import('../../lib/telemetry/custom-code-errors.js')
  disabled.appendCustomCode('<script>window.value = 123</script>')
  expect(document.scripts[0].text).toBe('window.value = 123')
  expect(disabled.shouldDropCustomCodeError(report(exception(inline)))).toBe(false)
})

describe('custom code attribution', () => {
  beforeAll(trackCustomCodeErrors)

  it('keeps scripts unmodified if the document has no known inline boundary', () => {
    appendCustomCode('<script>window.value = 123</script>')
    expect(document.scripts[0].text).toBe('window.value = 123')
  })

  it('only owns the exact script positions in adjacent SSR blocks, preserving the original HTML', () => {
    const marker = crypto.randomUUID()
    const wrappers = ['<script>first()</script>', '<p>text</p>\r\n<script>second()</script>']
      .map(value => `<div data-opnform-code="${marker}">${value}</div>`)
    const html = `<script>before()</script>${wrappers.join('')}<script>after()</script>`
    const rendered = locateCustomCodeBlocks(html, marker)
    expect(rendered.replace(/\d+:\d+/g, marker)).toBe(html)
    document.body.innerHTML = rendered
    for (const div of document.querySelectorAll('div')) trackCustomCodeBlock(div, div.innerHTML)
    const matches = (text: string) => {
      const before = html.slice(0, html.indexOf(text)).split('\n')
      const frame = { filename: document.URL, lineno: before.length, colno: before.at(-1)!.length + 1 }
      return shouldDropCustomCodeError({ exception: { values: [{ stacktrace: { frames: [frame] } }] } })
    }
    expect(matches('before()')).toBe(false)
    expect(matches('first()')).toBe(true)
    expect(matches('second()')).toBe(true)
    expect(matches('after()')).toBe(false)
    document.body.replaceChildren()
    expect(matches('first()')).toBe(true)
    expect(matches('second()')).toBe(true)
    expect(matches('after()')).toBe(false)
  })

  it('preserves asset diagnostics in linked exceptions from custom code', () => {
    const asset = { ...exception(inline), type: 'Error', value: 'Unable to preload CSS for /_nuxt/app.css' }
    expect(shouldDropCustomCodeError(report(asset, exception(inline)))).toBe(false)
  })

  it('preserves order, global scope, attributes and non-JavaScript script bodies', () => {
    const marker = document.createElement('script')
    marker.id = customCodeBoundary.id
    marker.dataset.line = '0'
    document.body.append(marker)
    appendCustomCode(`<script nonce="abc">"use strict";var workspace = 1</script>
      <script type="module">import "./local.js"</script>
      <script async src="${external}"></script>
      <script type="application/ld+json">{"@type":"Form"}</script>
      <script type="importmap">{"imports":{}}</script>
      <script type="text/template">Hi</script>`)
    const [classic, module, remote, schema, imports, template] = document.scripts
    expect(classic.nonce).toBe('abc')
    expect(classic.text).toBe(`//# sourceURL=${inline}\n"use strict";var workspace = 1`)
    expect(module.type).toBe('module')
    expect(module.text).toContain(`//# sourceURL=${inline}\nimport "./local.js"`)
    expect(remote.hasAttribute('async')).toBe(true)
    expect(remote.src).toBe(external)
    expect(remote.text).toBe('')
    expect(schema.text).toBe('{"@type":"Form"}')
    expect(imports.text).toBe('{"imports":{}}')
    expect(template.text).toBe('Hi')
  })

  it('only filters errors with a customer throw site for every cause', () => {
    const customer = exception(app, inline, '[native code]')
    expect(shouldDropCustomCodeError(report(customer, exception(inline)))).toBe(true)
    for (const other of [app, widget, location.href, '<anonymous>', '', 'blob:https://example/a']) {
      expect(shouldDropCustomCodeError(report(exception(inline, other)))).toBe(false)
      expect(shouldDropCustomCodeError(report(customer, exception(other)))).toBe(false)
    }
    expect(shouldDropCustomCodeError(report(exception('[native code]')))).toBe(false)
    expect(shouldDropCustomCodeError(report(exception()))).toBe(false)
    expect(shouldDropCustomCodeError({ message: 'Script error.' })).toBe(false)
  })

  it('keeps the previous DataCloneError signature without positive attribution', () => {
    const dataClone = {
      ...exception('<anonymous>'),
      type: 'DataCloneError',
      value: "Failed to execute 'postMessage' on 'Window': MessageEvent object could not be cloned.",
      mechanism: { type: 'auto.browser.browserapierrors.addEventListener' },
    }
    expect(shouldDropCustomCodeError({ ...report(dataClone), transaction: '/forms/:slug()' })).toBe(false)
  })

  it('requires an exact, exclusively custom script URL and protects Nuxt and SDK files', () => {
    const event = report(exception(app, external))
    expect(shouldDropCustomCodeError(event)).toBe(false)
    appendCustomCode([app, widget, external].map(src => `<script src="${src}"></script>`).join(''))
    expect(shouldDropCustomCodeError(event)).toBe(true)
    for (const url of [app, widget, external.replace('v=1', 'v=2')]) {
      expect(shouldDropCustomCodeError(report(exception(url)))).toBe(false)
    }
    const shared = document.createElement('script')
    shared.src = external
    document.head.append(shared)
    expect(shouldDropCustomCodeError(event)).toBe(false)
  })
})
