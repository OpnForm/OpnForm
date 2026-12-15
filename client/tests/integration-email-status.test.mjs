import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { parse, compileScript } from '@vue/compiler-sfc'
import { createSSRApp } from 'vue'
import { renderToString } from '@vue/server-renderer'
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

// Compile once in memory. Node needs absolute module URLs for imports from a data URL.
async function loadEmailEvent() {
  const source = await readFile(new URL('../components/open/integrations/components/IntegrationEmailEvent.vue', import.meta.url), 'utf8')
  const { descriptor } = parse(source)
  const { content } = compileScript(descriptor, {
    id: 'email-event-test',
    inlineTemplate: true,
    templateOptions: { compilerOptions: { runtimeModuleName: import.meta.resolve('vue') } },
  })
  const script = content.replace('~/lib/integration-email-status', import.meta.resolve('../lib/integration-email-status.js'))
  const { default: component } = await import('data:text/javascript,' + encodeURIComponent(script))
  return component
}

const EmailEvent = await loadEmailEvent()

function renderEmailEvent(recipients, status = 'Error') {
  const event = { email_tracking: true, status, data: { email: { recipients } } }
  return renderToString(createSSRApp(EmailEvent, { event }))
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
  assert.equal(summary.match(/The message uses download links for some files/g)?.length, 4)
  const missing = summary.split('six@example.com')[1]
  assert.match(missing, /could not find one or more uploaded images/)
  assert.doesNotMatch(missing, /download links/)
  assert.match(details, /Unavailable images: 2/)
  assert.match(summary, /server had too little memory/)
  assert.match(summary, /could not include one or more requested PDFs/)
  assert.match(details, /Images listed as links only: 2/)
  assert.match(details, /PDFs listed as links only: 1/)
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
  assert.match(html, /Unavailable PDFs: 1/)
  assert.match(html, /Retry started · 2026-12-10T12:00:00Z/)
  assert.doesNotMatch(html, /download links|switched to links|shared by link|listed as links/i)
})

test('describes the contents of rejected and cancelled messages without implying a file was shared', async () => {
  const html = await renderEmailEvent({
    first: {
      address: 'one@example.com', status: 'rejected', linked_images: 1,
      size_fallback: { cause: 'provider', original_bytes: 36_800, at: '2026-12-10T12:00:00Z' },
    },
    second: { address: 'two@example.com', status: 'blocked', linked_pdfs: 2 },
  })

  assert.match(html, /Rejected by email provider/)
  assert.match(html, /Cancelled by application · not sent/)
  assert.match(html, /Images listed as links only: 1/)
  assert.match(html, /PDFs listed as links only: 2/)
  assert.doesNotMatch(html, /shared by link|links (sent|delivered)/i)
})

test('confirmed errors stay prominent when another recipient has an uncertain stale result', () => {
  const event = { email_tracking: true, status: 'Error', data: { email: { recipients: { a: { status: 'sending', updated_at: '2020-01-01T00:00:00Z' } } } } }
  assert.equal(eventLabel(event), 'Action needed')
  assert.equal(eventColor(event), 'error')
})
