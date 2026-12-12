import { expect, test, type Frame, type Page } from '@playwright/test'
import { buildSync } from 'esbuild'
import { resolve } from 'node:path'

// Each SDK iframe runs its own copy of the real manager. Only the API, Nuxt
// services and the already confirmed payment are synthetic.
const stub = resolve('test/fixtures/payment-services.js')
const script = buildSync({
  bundle: true, write: false,
  define: { 'import.meta.client': 'true', 'import.meta.server': 'false' },
  alias: {
    '~': process.cwd(), '~/api': stub, '#app': stub, 'vue-i18n': stub,
    '~/composables/useAmplitude': stub, '~/composables/useConfetti': stub,
  },
  stdin: { resolveDir: process.cwd(), contents: `
    import { reactive, createApp } from 'vue'
    import { useFormManager } from '~/lib/forms/composables/useFormManager'
    import { OpnFormLocalSDK } from '~/lib/sdk/useSdkBridge'
    window.reactive = reactive
    createApp({
      setup() {
        window.manager = useFormManager({
          slug: 'first', form_pending_submission_key: 'first', auto_save: true, enable_partial_submissions: window.partials,
          properties: [{ type: 'payment', id: 'payment', amount: 10, currency: 'USD' }, { type: 'nf-page-break', id: 'break' }, { type: 'email', id: 'email' }]
        }, undefined, { onRecoveredSubmission: (...args) => { window.confirmation = args } })
        window.sdkForm = new OpnFormLocalSDK()._registerForm('first', { formManager: manager })
        window.ready = manager.initialize()
        return () => null
      }
    }).mount('#app')
  ` },
}).outputFiles[0].text

test.beforeEach(async ({ page }) => {
  await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
  await page.goto('https://shop.example.test/')
})

async function widget(page: Page, token: string, partials = false) {
  const loaded = page.waitForEvent('framenavigated', frame => frame.name() === token)
  await page.evaluate(token => {
    const iframe = document.createElement('iframe')
    iframe.name = token
    iframe.src = 'https://forms.example.test/forms/first?_sdkParentOrigin=https%3A%2F%2Fshop.example.test&_sdkToken=' + token
    document.body.append(iframe)
  }, token)
  const frame = await loaded
  await frame.evaluate(enabled => { window.partials = enabled }, partials)
  await frame.addScriptTag({ content: script })
  await frame.evaluate(() => window.ready)
  return frame
}

async function submit(frame: Frame, email: string) {
  await frame.evaluate(email => {
    window.manager.state.currentPage = 1
    window.manager.form.email = email
    window.request = null
    window.finished = window.manager.submit().catch(error => error.status ?? error.message)
  }, email)
}

async function startPayment(page: Page, hash?: string) {
  const first = await widget(page, 'first', !!hash)
  await first.evaluate(hash => {
    const { manager } = window
    manager.form.update({ payment: 'pi_test', stripe_payment_intent_id: 'pi_test', payment_status: 'succeeded' })
    manager.payment.setReceipt('pi_test', { amount: 1000, currency: 'usd' })
    if (hash) manager.partialSubmission.setSubmissionHash(hash)
  }, hash)
  await submit(first, 'paid@example.test')
  await first.waitForFunction(() => window.request)
  expect(await first.evaluate(() => window.posted.payment)).toBe('pi_test')
  const second = await widget(page, 'second')
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
  return { first, second }
}

async function finish(frame: Frame, outcome: string) {
  await frame.evaluate(outcome => {
    if (outcome === 'success') window.request.resolve({ submission_id: 'private', pdf_download_url: '/signed' })
    else if (outcome === 'offline') window.request.reject(new Error('offline'))
    else window.request.reject({ status: Number(outcome) })
    return window.finished
  }, outcome)
}

for (const outcome of ['422', 'success', 'removed', 'storage denied']) {
  test(`SDK payment across two documents during a pending POST (${outcome})`, async ({ page }) => {
    const { first, second } = await startPayment(page)
    expect(await second.evaluate(() => {
      window.manager.resumePayment()
      return window.manager.submit().catch(error => error)
    })).toBe('Processing')

    if (outcome === 'storage denied') {
      await second.evaluate(() => {
        const read = Storage.prototype.getItem
        Storage.prototype.getItem = function (key) {
          if (this === sessionStorage) throw new DOMException('Denied', 'SecurityError')
          return read.call(this, key)
        }
        window.restoreStorage = () => { Storage.prototype.getItem = read }
      })
    }
    if (outcome === 'removed') {
      await page.locator('iframe[name=first]').evaluate(element => element.remove())
    } else {
      await finish(first, outcome === 'success' ? 'success' : '422')
    }
    if (outcome === 'success') {
      await second.waitForFunction(() => window.manager.state.isSubmitted)
      expect(await second.evaluate(() => window.confirmation)).toEqual([undefined, undefined])
    } else {
      await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
      await second.evaluate(() => {
        window.manager.resumePayment()
        window.restoreStorage?.()
        window.manager.state.currentPage = 1
        window.finished = window.manager.submit()
      })
      await second.waitForFunction(() => window.request)
      await finish(second, 'success')
      expect(await second.evaluate(() => window.posted)).toMatchObject({ payment: 'pi_test', email: 'paid@example.test' })
    }
    await expect.poll(() => second.evaluate(() => sessionStorage.length)).toBe(0)
    expect(await second.evaluate(() => JSON.stringify(localStorage))).not.toContain('pi_test')
  })
}

test('SDK reset before a 422 releases the waiting document without confirming or offering a missing receipt', async ({ page }) => {
  const { first, second } = await startPayment(page)
  expect(await first.evaluate(() => window.sdkForm.reset())).toBe(true)
  await finish(first, '422')
  await second.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
  expect(await second.evaluate(() => ({
    submitted: window.manager.state.isSubmitted,
    recovery: window.manager.state.paymentRecovery,
    confirmed: !!window.confirmation,
    payment: !!window.manager.form.payment,
  }))).toEqual({ submitted: false, recovery: null, confirmed: false, payment: false })
})

for (const concurrent of [false, true]) {
  test(`SDK retries post only once across documents after a 422 (concurrent=${concurrent})`, async ({ page }) => {
    const { first, second } = await startPayment(page, 'original-hash')
    const lockName = concurrent && await first.evaluate(async () => (await navigator.locks.query()).held[0].name)
    await finish(first, '422')
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await second.evaluate(() => window.manager.resumePayment())
    if (concurrent) {
      // Hold the real lock so both retries queue before either can update the receipt.
      await second.evaluate(name => new Promise<void>(resolve => {
        window.barrier = Promise.withResolvers()
        navigator.locks.request(name, () => {
          resolve()
          return window.barrier.promise
        })
      }), lockName)
    }
    await submit(second, 'second@example.test')
    if (concurrent) {
      await submit(first, 'stale@example.test')
      await first.waitForFunction(async () => (await navigator.locks.query()).pending.length === 2)
      expect(await first.evaluate(() => !!window.request)).toBe(false)
      expect(await second.evaluate(() => !!window.request)).toBe(false)
      expect(await first.evaluate(() => JSON.stringify(sessionStorage))).toContain('paid@example.test')
      await second.evaluate(() => {
        window.manager.form.email = 'latest@example.test'
        window.barrier.resolve()
      })
    }
    await second.waitForFunction(() => window.request)
    expect(await second.evaluate(() => window.posted)).not.toHaveProperty('submission_hash')
    if (concurrent) {
      expect(await second.evaluate(() => window.posted.email)).toBe('latest@example.test')
      expect(await first.evaluate(() => JSON.stringify(sessionStorage))).toContain('latest@example.test')
      expect(await first.evaluate(async () => (await navigator.locks.query()).pending.length)).toBe(1)
      expect(await first.evaluate(() => !!window.request)).toBe(false)
    }
    await finish(second, 'success')
    if (!concurrent) await submit(first, 'stale@example.test')
    await first.waitForFunction(() => window.request || !window.manager.state.isProcessing)
    expect(await first.evaluate(() => !!window.request)).toBe(false)
    expect(await first.evaluate(() => window.confirmation)).toBeUndefined()
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  })
}

for (const outcome of ['422', '500']) {
  test(`SDK keeps the draft hash in the active document only after a definitive rejection (${outcome})`, async ({ page }) => {
    const { first, second } = await startPayment(page, 'original-hash')
    expect(await first.evaluate(() => window.posted.submission_hash)).toBe('original-hash')
    await finish(first, outcome)
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    expect(await second.evaluate(() => JSON.stringify([sessionStorage, localStorage]))).not.toContain('original-hash')
    await submit(first, 'corrected@example.test')
    await first.waitForFunction(() => window.request)
    const posted = await first.evaluate(() => window.posted)
    expect(posted.email).toBe('corrected@example.test')
    expect(posted.submission_hash).toBe(outcome === '422' ? 'original-hash' : undefined)
    await finish(first, 'offline')
    await submit(first, 'last@example.test')
    await first.waitForFunction(() => window.request)
    expect(await first.evaluate(() => window.posted)).not.toHaveProperty('submission_hash')
    await finish(first, 'success')
    // B still has an old prompt, but the receipt was consumed before the click.
    await second.evaluate(() => window.manager.resumePayment())
    expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
    expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
  })
}
