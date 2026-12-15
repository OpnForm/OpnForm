import { test } from 'node:test'
import assert from 'node:assert/strict'
import { eventLabel, eventColor, isStale, recipientLabel } from '../lib/integration-email-status.js'

test('acceptance and legacy success do not imply mailbox delivery', () => {
  assert.equal(eventLabel({ status: 'Accepted' }), 'Accepted · delivery unconfirmed')
  assert.equal(eventLabel({ status: 'Success', legacy_email: true }), 'Completed · delivery untracked')
  assert.equal(eventColor({ status: 'Success', legacy_email: true }), 'neutral')
  assert.equal(eventLabel({ status: 'Success' }), 'Success')
})

test('abandoned processing becomes explicitly uncertain', () => {
  const event = { email_tracking: true, status: 'Processing', updated_at: '2026-01-01T00:00:00Z' }
  assert.equal(isStale(event, Date.parse('2026-01-01T00:11:00Z')), true)
  assert.equal(isStale(event, Date.parse('2026-01-01T00:01:00Z')), false)
  assert.equal(isStale({ ...event, email_tracking: false }, Date.now()), false)
})

test('a partial failure does not conceal an abandoned recipient', () => {
  const event = { email_tracking: true, status: 'Error', data: { email: { recipients: { a: { status: 'sending', updated_at: '2026-01-01T00:00:00Z' } } } } }
  assert.equal(isStale(event, Date.parse('2026-01-01T00:11:00Z')), true)
  assert.equal(recipientLabel('bounced'), 'Bounced')
  assert.equal(recipientLabel('unknown'), 'Outcome unknown')
})

async function renderEmailEvent(recipients, status = 'Error') {
  const { readFile, writeFile, mkdir, rm } = await import('node:fs/promises')
  const { pathToFileURL } = await import('node:url')
  const { resolve } = await import('node:path')
  const { parse, compileScript } = await import('@vue/compiler-sfc')
  const { createSSRApp } = await import('vue')
  const { renderToString } = await import('@vue/server-renderer')
  const source = await readFile(new URL('../components/open/integrations/components/IntegrationEmailEvent.vue', import.meta.url), 'utf8')
  const { descriptor } = parse(source)
  const compiled = compileScript(descriptor, { id: 'email-event-test', inlineTemplate: true })
  const generatedPath = resolve(`node_modules/.cache/email-event-test-${process.pid}.mjs`)
  await mkdir(resolve('node_modules/.cache'), { recursive: true })
  await writeFile(generatedPath, compiled.content.replace('~/lib/integration-email-status', pathToFileURL(resolve('lib/integration-email-status.js')).href))
  try {
    const { default: component } = await import(pathToFileURL(generatedPath).href)
    const event = { email_tracking: true, status, data: { email: { recipients } } }
    return await renderToString(createSSRApp(component, { event }))
  } finally {
    await rm(generatedPath)
  }
}

test('renders recipient evidence and the inbox limitation in the actual Vue component', async () => {
  const html = await renderEmailEvent({
    first: {
      address: 'one@example.com', status: 'delivered', provider_message_id: 'ses-123',
      size_fallback: { cause: 'provider', original_bytes: 3_120_000, at: '2026-12-10T12:00:00Z' },
      mime_bytes: 18_500, linked_images: 2,
    },
    second: { address: 'two@example.com', status: 'bounced', reason: 'Receiving server rejected the email.' },
    third: {
      address: 'three@example.com', status: 'accepted', linked_pdfs: 1,
      size_fallback: { cause: 'budget', original_bytes: 8_100_000, at: '2026-12-10T12:00:00Z' },
    },
    fourth: { address: 'four@example.com', status: 'accepted', linked_images: 3, unavailable_pdfs: 1 },
    fifth: {
      address: 'five@example.com', status: 'accepted', linked_images: 21,
      size_fallback: { cause: 'memory', original_bytes: null, at: '2026-12-10T12:00:00Z' },
    },
    sixth: { address: 'six@example.com', status: 'accepted', unavailable_images: 2 },
  })
  assert.match(html, /Delivered to mail server/)
  assert.match(html, /Bounced/)
  const [summary, details] = html.split('<details')
  assert.match(summary, /one@example.com/)
  assert.match(summary, /Delivered to mail server/)
  assert.match(summary, /Receiving server rejected the email/)
  assert.match(summary, /provider rejected the original email as too large.*retried without attachments/)
  assert.match(summary, /removed one or more attachments because the email exceeded 8 MB/)
  assert.equal(summary.match(/OpnForm included some files as download links/g)?.length, 4)
  const missing = summary.split('six@example.com')[1]
  assert.match(missing, /could not find one or more uploaded images/)
  assert.doesNotMatch(missing, /download links/)
  assert.match(details, /Unavailable images: 2/)
  assert.match(summary, /server had too little memory/)
  assert.match(summary, /could not include one or more requested PDFs/)
  assert.match(details, /Images shared by link only: 2/)
  assert.match(details, /PDFs shared by link only: 1/)
  assert.match(details, /Original email: 3\.12 MB/)
  assert.match(details, /Email size: 19 KB/)
  assert.doesNotMatch(details, /NaN|undefined|Original email: 0 KB/)
  assert.doesNotMatch(summary, /Message ID:|Event ID:/)
  assert.doesNotMatch(details.split('>')[0], /\bopen\b/)
  assert.match(details, /Delivery details/)
  assert.match(details, /ses-123/)
  assert.match(html, /not inbox placement/)
})

test('reports the retry without promising download links when a PDF copy fails', async () => {
  const html = await renderEmailEvent({
    first: {
      address: 'one@example.com', status: 'accepted', unavailable_pdfs: 1,
      size_fallback: { cause: 'provider', original_bytes: 36_800, at: '2026-12-10T12:00:00Z' },
    },
  }, 'Accepted')

  assert.match(html, /provider rejected the original email as too large/)
  assert.match(html, /could not include one or more requested PDFs/)
  assert.match(html, /Retry started · 2026-12-10T12:00:00Z/)
  assert.doesNotMatch(html, /download links|switched to links|shared by link/i)
})

test('confirmed errors stay prominent when another recipient has an uncertain stale result', () => {
  const event = { email_tracking: true, status: 'Error', data: { email: { recipients: { a: { status: 'sending', updated_at: '2020-01-01T00:00:00Z' } } } } }
  assert.equal(eventLabel(event), 'Action needed')
  assert.equal(eventColor(event), 'error')
})
