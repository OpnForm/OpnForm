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
    window.useRequestURL = () => new URL(window.location.href)
    window.useRuntimeConfig = () => ({ public: {} })
    createApp({
      setup() {
        window.manager = useFormManager({
          slug: 'first', form_pending_submission_key: 'first', auto_save: window.autosave, enable_partial_submissions: window.partials,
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

async function widget(page: Page, token: string, partials = false, classic = false, autosave = !classic) {
  const loaded = page.waitForEvent('framenavigated', frame => frame.name() === token)
  await page.evaluate(({ token, classic }) => {
    const iframe = document.createElement('iframe')
    iframe.name = token
    iframe.src = 'https://forms.example.test/forms/first' + (classic ? '' : '?_sdkParentOrigin=https%3A%2F%2Fshop.example.test&_sdkToken=' + token)
    document.body.append(iframe)
  }, { token, classic })
  const frame = await loaded
  await frame.evaluate(({ partials, autosave }) => {
    window.partials = partials
    window.autosave = autosave
  }, { partials, autosave })
  await frame.addScriptTag({ content: script })
  await frame.evaluate(() => window.ready)
  return frame
}

async function denySessionReads(frame: Frame) {
  await frame.evaluate(() => {
    const read = Storage.prototype.getItem
    Storage.prototype.getItem = function (key) {
      if (this === sessionStorage) throw new DOMException('Denied', 'SecurityError')
      return read.call(this, key)
    }
    window.restoreStorage = () => { Storage.prototype.getItem = read }
  })
}

async function submit(frame: Frame, email: string) {
  await frame.evaluate(email => {
    window.manager.state.currentPage = 1
    window.manager.form.email = email
    window.request = null
    window.finished = window.manager.submit().catch(error => error.status ?? error.message)
  }, email)
}

async function expectPost(frame: Frame, payment: string, email: string) {
  await frame.waitForFunction(() => window.request || !window.manager.state.isProcessing)
  expect(await frame.evaluate(() => window.request ? window.posted : window.finished))
    .toMatchObject({ payment, stripe_payment_intent_id: payment, email })
}

async function pay(frame: Frame, intent: string, email: string, hash?: string) {
  await frame.evaluate(({ intent, hash }) => {
    const { manager } = window
    manager.form.update({ payment: intent, stripe_payment_intent_id: intent, payment_status: 'succeeded' })
    manager.payment.setReceipt(intent, { amount: 1000, currency: 'usd' })
    if (hash) manager.partialSubmission.setSubmissionHash(hash)
  }, { intent, hash })
  await submit(frame, email)
  await expectPost(frame, intent, email)
}

async function startPayment(page: Page, hash?: string) {
  const first = await widget(page, 'first', !!hash)
  await pay(first, 'pi_test', 'paid@example.test', hash)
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

test('resetting a waiting iframe preserves the payer’s retry after a rejection', async ({ page }) => {
  const { first, second } = await startPayment(page)
  expect(await second.evaluate(() => window.sdkForm.reset())).toBe(true)
  await second.waitForFunction(() => !window.manager.state.isProcessing)
  await finish(first, '422')
  await submit(first, 'corrected@example.test')
  await expectPost(first, 'pi_test', 'corrected@example.test')
  await finish(first, 'success')
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
  expect(await second.evaluate(() => window.confirmation)).toBeUndefined()
})

for (const resumed of [false, true]) {
  test(`reset during a sibling retry preserves the receipt (resumed=${resumed})`, async ({ page }) => {
    const { first, second } = await startPayment(page)
    await finish(first, '422')
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    if (resumed) await second.evaluate(() => window.manager.resumePayment())
    await submit(first, 'retry@example.test')
    await expectPost(first, 'pi_test', 'retry@example.test')
    await second.evaluate(() => window.manager.restart())
    await finish(first, '422')
    await submit(first, 'corrected@example.test')
    await expectPost(first, 'pi_test', 'corrected@example.test')
    await finish(first, 'success')
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
    expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
    expect(await second.evaluate(() => window.confirmation)).toBeUndefined()
  })
}

async function openBeforePayment(page: Page) {
  const first = await widget(page, 'first')
  const second = await widget(page, 'second')
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  await pay(first, 'pi_first', 'first@example.test')
  await finish(first, '422')
  return { first, second }
}

for (const other of ['empty reset', 'paid reset', 'paid retry']) {
  test(`SDK documents opened before payment isolate the first 422 from a second ${other}`, async ({ page }) => {
    const { first, second } = await openBeforePayment(page)
    if (other !== 'empty reset') {
      await pay(second, 'pi_second', 'second@example.test')
    }
    if (other !== 'paid retry') {
      if (other === 'paid reset') await finish(second, '422')
      expect(await second.evaluate(() => window.sdkForm.reset())).toBe(true)
      await second.waitForFunction(() => !window.manager.state.isProcessing)
    }

    await submit(first, 'corrected@example.test')
    await expectPost(first, 'pi_first', 'corrected@example.test')
    await finish(first, 'success')
    if (other === 'paid retry') {
      // The first retry can finish while the other intent still holds its own lock.
      await finish(second, '422')
      await submit(second, 'other@example.test')
      await expectPost(second, 'pi_second', 'other@example.test')
      await finish(second, 'success')
    }
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
    expect(await second.evaluate(() => window.confirmation)).toBeUndefined()
  })
}

test('SDK reinitialization keeps each document on its own rejected payment', async ({ page }) => {
  const { first, second } = await openBeforePayment(page)
  await pay(second, 'pi_second', 'second@example.test')
  await finish(second, '422')
  for (const [frame, intent] of [[first, 'pi_first'], [second, 'pi_second']] as const) {
    await frame.evaluate(() => window.manager.initialize())
    await frame.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await frame.evaluate(() => window.manager.resumePayment())
    expect(await frame.evaluate(() => window.manager.form.payment)).toBe(intent)
  }
})

async function reloadWidget(page: Page, frame: Frame) {
  const navigated = page.waitForEvent('framenavigated', f => f === frame)
  await frame.evaluate(() => location.reload())
  await navigated
  // A last partial save can also trigger a same-document history update.
  await frame.waitForFunction(() => !window.manager)
  await frame.waitForLoadState()
  await frame.evaluate(() => { window.autosave = true })
  await frame.addScriptTag({ content: script })
  await frame.evaluate(() => window.ready)
}

test('SDK reload keeps the receipt belonging to each frame and skips ambiguous receipts', async ({ page }) => {
  const { first, second } = await openBeforePayment(page)
  await pay(second, 'pi_second', 'second@example.test')
  await finish(second, '422')
  for (const [frame, name] of [[first, 'first'], [second, 'second']] as const) {
    await reloadWidget(page, frame)
    await frame.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await frame.evaluate(() => window.manager.resumePayment())
    expect(await frame.evaluate(() => window.manager.form.payment)).toBe('pi_' + name)
    expect(await frame.evaluate(() => window.manager.form.email)).toBe(name + '@example.test')
  }

  const unrelated = await widget(page, 'unrelated')
  await unrelated.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
  expect(await unrelated.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  expect(await unrelated.evaluate(() => window.sdkForm.reset())).toBe(true)
  expect(await second.evaluate(() => window.sdkForm.reset())).toBe(true)
  await submit(first, 'corrected@example.test')
  await expectPost(first, 'pi_first', 'corrected@example.test')
  await finish(first, 'success')
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
})

test('SDK keeps only the receipt across a real reload and serializes competing retries when the snapshot cannot fit', async ({ page }) => {
  await page.addInitScript(() => {
    const write = Storage.prototype.setItem
    Storage.prototype.setItem = function (key, value) {
      if (this === sessionStorage && value.includes('"email"')) throw new DOMException('Full', 'QuotaExceededError')
      return write.call(this, key, value)
    }
    history.replaceState = () => { throw new DOMException('Denied', 'SecurityError') }
  })
  const first = await widget(page, 'first')
  await pay(first, 'pi_small', 'private@example.test')
  await finish(first, '422')
  await reloadWidget(page, first)
  await first.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
  expect(await first.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
  const second = await widget(page, 'second')
  for (const frame of [first, second]) {
    await frame.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await frame.evaluate(() => window.manager.resumePayment())
    expect(await frame.evaluate(() => window.manager.payment.receipt)).toEqual({ status: 'succeeded', id: 'pi_small', amount: 1000, currency: 'usd' })
    expect(await frame.evaluate(() => window.manager.form.email)).toBeFalsy()
  }
  await submit(first, 'corrected@example.test')
  await expectPost(first, 'pi_small', 'corrected@example.test')
  await submit(second, 'duplicate@example.test')
  await first.waitForFunction(async () => (await navigator.locks.query()).pending.length === 1)
  await finish(first, 'success')
  await second.waitForFunction(() => !window.manager.state.isProcessing)
  await expectNoPost(second)
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  await reloadWidget(page, first)
  expect(await first.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
})

for (const denial of ['session storage', 'missing lock', 'rejected lock']) {
  test(`SDK keeps the history receipt through a second rejection and a reload (${denial})`, async ({ page }) => {
    await page.addInitScript(denial => {
      const deny = () => { throw new DOMException('Denied', 'SecurityError') }
      if (denial === 'session storage') Object.defineProperty(window, 'sessionStorage', { get: deny })
      if (denial === 'missing lock') Object.defineProperty(navigator, 'locks', { value: undefined })
      if (denial === 'rejected lock') {
        Object.defineProperty(navigator, 'locks', { value: { request: async () => deny() } })
      }
    }, denial)
    const frame = await widget(page, 'first')
    await pay(frame, 'pi_history', 'first@example.test')
    await finish(frame, '422')
    await submit(frame, 'second@example.test')
    await expectPost(frame, 'pi_history', 'second@example.test')
    await finish(frame, '422')
    await reloadWidget(page, frame)
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await frame.evaluate(() => window.manager.resumePayment())
    expect(await frame.evaluate(() => window.manager.form.email)).toBe('second@example.test')
    await submit(frame, 'fixed@example.test')
    await expectPost(frame, 'pi_history', 'fixed@example.test')
    await finish(frame, 'success')
    expect(await frame.evaluate(() => JSON.stringify(history.state))).not.toContain('pi_history')
  })
}

for (const fallback of ['history', 'memory']) {
  test(`SDK recovers through ${fallback} when session storage is denied from the start`, async ({ page }) => {
    await page.addInitScript(fallback => {
      const deny = () => { throw new DOMException('Denied', 'SecurityError') }
      Object.defineProperty(window, 'sessionStorage', { get: deny })
      if (fallback === 'memory') history.replaceState = deny
    }, fallback)
    const frame = await widget(page, 'first')
    await pay(frame, 'pi_denied', 'initial@example.test')
    await finish(frame, '422')
    expect(await frame.evaluate(() => JSON.stringify(history.state).includes('pi_denied'))).toBe(fallback === 'history')
    await frame.evaluate(() => window.manager.initialize())
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await frame.evaluate(() => window.manager.resumePayment())
    await submit(frame, 'retry@example.test')
    await expectPost(frame, 'pi_denied', 'retry@example.test')
    await finish(frame, 'success')
    await frame.evaluate(() => window.manager.initialize())
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  })
}

for (const action of ['reset', 'resume']) {
  test(`SDK ${action} stays bound to the offered receipt after another document pays`, async ({ page }) => {
    const { first, second } = await openBeforePayment(page)
    const replacement = await widget(page, 'rotated')
    await replacement.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await pay(second, 'pi_second', 'second@example.test')
    await finish(second, '422')

    if (action === 'reset') {
      expect(await replacement.evaluate(() => window.sdkForm.reset())).toBe(true)
      await submit(first, 'stale@example.test')
      await first.waitForFunction(() => window.request || !window.manager.state.isProcessing)
      expect(await first.evaluate(() => !!window.request)).toBe(false)
    } else {
      await replacement.evaluate(() => window.manager.resumePayment())
      expect(await replacement.evaluate(() => window.manager.form.payment)).toBe('pi_first')
      await submit(replacement, 'resumed@example.test')
      await expectPost(replacement, 'pi_first', 'resumed@example.test')
      await finish(replacement, 'success')
    }

    const remaining = await widget(page, 'new-token')
    await remaining.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await remaining.evaluate(() => window.manager.resumePayment())
    expect(await remaining.evaluate(() => window.manager.form.payment)).toBe('pi_second')
    await submit(remaining, 'second-retry@example.test')
    await expectPost(remaining, 'pi_second', 'second-retry@example.test')
    await finish(remaining, 'success')
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
    expect(await first.evaluate(() => window.confirmation)).toBeUndefined()
  })
}

for (const outcome of ['422', 'success', 'removed', 'storage denied']) {
  test(`SDK payment across two documents during a pending POST (${outcome})`, async ({ page }) => {
    const { first, second } = await startPayment(page)
    expect(await second.evaluate(() => {
      window.manager.resumePayment()
      return window.manager.submit().catch(error => error)
    })).toBe('Processing')

    if (outcome === 'storage denied') {
      await denySessionReads(second)
    }
    if (outcome === 'removed') {
      await page.locator('iframe[name=first]').evaluate(element => element.remove())
    } else {
      await finish(first, outcome === 'success' ? 'success' : '422')
    }
    if (outcome === 'success') {
      await second.waitForFunction(() => window.manager.state.isSubmitted)
      expect(await second.evaluate(() => window.confirmation)).toEqual([undefined, undefined, {}])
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

for (const autosave of [false, true]) {
  test(`a different confirmed payment can be sent after a sibling completed the previous retry (autosave=${autosave})`, async ({ page }) => {
    const first = await widget(page, 'first', true, false, autosave)
    await pay(first, 'pi_test', 'paid@example.test', 'independent-draft')
    const second = await widget(page, 'second', false, false, autosave)
    await finish(first, '422')
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await second.evaluate(() => window.manager.resumePayment())
    await submit(second, 'second@example.test')
    await expectPost(second, 'pi_test', 'second@example.test')
    await finish(second, 'success')

    await submit(first, 'updated@example.test')
    expect(await first.evaluate(() => window.finished)).toBe('Payment already submitted')
    expect(await first.evaluate(() => window.manager.form.email)).toBe('updated@example.test')
    expect(await first.evaluate(() => window.manager.payment.receipt)).toBeNull()
    await pay(first, 'pi_new', 'updated@example.test')
    expect(await first.evaluate(() => window.posted.submission_hash)).toBe('independent-draft')
    await finish(first, '422')
    await submit(first, 'corrected@example.test')
    await expectPost(first, 'pi_new', 'corrected@example.test')
    await finish(first, 'success')
  })
}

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

test('classic embeds wait for an in-flight payment without SDK URL parameters or autosave', async ({ page }) => {
  const first = await widget(page, 'first', false, true)
  await pay(first, 'pi_classic', 'first@example.test')
  const second = await widget(page, 'second', false, true)
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
  await second.evaluate(() => window.manager.resumePayment())
  expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
  await finish(first, 'success')
  await second.waitForFunction(() => window.manager.state.isSubmitted)
  expect(await second.evaluate(() => window.confirmation)).toEqual([undefined, undefined, {}])
  expect(await second.evaluate(() => window.posted)).toBeUndefined()
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
})

async function expectNoReplay(frame: Frame) {
  await frame.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
  await frame.evaluate(() => window.manager.resumePayment())
  if (await frame.evaluate(() => !!window.manager.form.payment)) {
    await submit(frame, 'duplicate@example.test')
    await frame.waitForFunction(() => window.request || !window.manager.state.isProcessing)
  }
  await expectNoPost(frame)
}

async function expectNoPost(frame: Frame) {
  expect(await frame.evaluate(() => ({
    posted: !!window.posted,
    submitted: window.manager.state.isSubmitted,
    confirmed: !!window.confirmation,
  }))).toEqual({ posted: false, submitted: false, confirmed: false })
}

for (const denial of ['missing', 'writer', 'reader', 'rejected reader', 'timeout']) {
  test(`classic embeds cannot replay a pending payment without Web Locks (${denial})`, async ({ page }) => {
    await page.addInitScript(denial => {
      if (denial === 'missing') Object.defineProperty(navigator, 'locks', { value: undefined })
      else if (denial === 'timeout' && window.name === 'second') {
        const controller = new AbortController()
        AbortSignal.timeout = () => controller.signal
        window.expireWait = () => controller.abort()
      } else if (window.name === (denial === 'writer' ? 'first' : 'second')) {
        // WebKit can recreate the native LockManager wrapper between setup and the POST.
        const request = () => {
          const error = new DOMException('Denied', 'SecurityError')
          if (denial === 'reader') throw error
          return Promise.reject(error)
        }
        Object.defineProperty(navigator, 'locks', { value: { request } })
      }
    }, denial)
    const first = await widget(page, 'first', false, true)
    await pay(first, 'pi_classic', 'first@example.test')
    const second = await widget(page, 'second', false, true)
    if (denial === 'timeout') {
      expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
      await second.evaluate(() => window.expireWait())
    }
    await expectNoReplay(second)
    expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
    expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
    // A denied observer cannot discard the owner's receipt on reset.
    expect(await second.evaluate(() => window.sdkForm.reset())).toBe(true)

    await finish(first, '422')
    await first.evaluate(() => window.manager.initialize())
    await first.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
    expect(await first.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await first.evaluate(() => window.manager.resumePayment())
    await submit(first, 'corrected@example.test')
    await expectPost(first, 'pi_classic', 'corrected@example.test')
    await finish(first, 'success')
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  })
}

test('classic embeds cannot replay a success when session reads fail during the wait', async ({ page }) => {
  const first = await widget(page, 'first', false, true)
  await pay(first, 'pi_classic', 'first@example.test')
  const second = await widget(page, 'second', false, true)
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
  await denySessionReads(second)
  await finish(first, 'success')
  await expectNoReplay(second)
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
})

for (const canWrite of [true, false]) {
  test(`classic embeds retire a successful receipt when the writer loses session reads (writes=${canWrite})`, async ({ page }) => {
    const first = await widget(page, 'first', false, true)
    await pay(first, 'pi_classic', 'first@example.test')
    const second = await widget(page, 'second', false, true)
    expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
    await denySessionReads(first)
    if (!canWrite) {
      await first.evaluate(() => {
        Storage.prototype.setItem = () => { throw new DOMException('Denied', 'SecurityError') }
      })
    }
    await finish(first, 'success')
    await second.waitForFunction(() => window.manager.state.paymentRecovery !== 'waiting')
    expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
    expect(await second.evaluate(() => window.manager.state.isSubmitted)).toBe(canWrite)
    await second.evaluate(() => window.manager.resumePayment())
    expect(await second.evaluate(() => window.manager.form.payment)).toBeFalsy()
    expect(await second.evaluate(() => window.posted)).toBeUndefined()
    await expect.poll(() => second.evaluate(() => sessionStorage.length)).toBe(0)
    const third = await widget(page, 'third', false, true)
    expect(await third.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  })
}

for (const lost of ['lock', 'session reads']) {
  test(`classic embeds recheck access after resume when losing ${lost}`, async ({ page }) => {
    const first = await widget(page, 'first', false, true)
    await pay(first, 'pi_classic', 'first@example.test')
    const second = await widget(page, 'second', false, true)
    await finish(first, '422')
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await second.evaluate(() => window.manager.resumePayment())
    expect(await second.evaluate(() => window.manager.form.payment)).toBe('pi_classic')
    await submit(first, 'corrected@example.test')
    await expectPost(first, 'pi_classic', 'corrected@example.test')
    if (lost === 'lock') {
      await second.evaluate(() => {
        const request = () => Promise.reject(new DOMException('Denied', 'SecurityError'))
        Object.defineProperty(navigator, 'locks', { value: { request } })
      })
    }
    await submit(second, 'duplicate@example.test')
    if (lost === 'session reads') {
      await first.waitForFunction(async () => (await navigator.locks.query()).pending.length === 1)
      await denySessionReads(second)
      await finish(first, 'success')
    }
    await second.waitForFunction(() => window.request || !window.manager.state.isProcessing)
    await expectNoPost(second)
    if (lost === 'lock') await finish(first, 'success')
    await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  })
}

test('a completed shared hash leaves the optional payment recoverable only in the paying tab', async ({ page, context }) => {
  const payer = await context.newPage()
  await payer.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
  async function load(tab: Page) {
    const url = 'https://forms.example.test/forms/first'
    if (tab.url() === url) await tab.reload()
    else await tab.goto(url)
    await tab.evaluate(() => {
      window.autosave = true
      window.partials = true
      window.saves = []
      window.savePartial = body => {
        window.saves.push(body)
        return Promise.resolve({ submission_hash: 'shared', already_completed: !!window.closedDraft })
      }
    })
    await tab.addScriptTag({ content: script })
    await tab.evaluate(() => window.ready)
  }
  await load(page)
  await page.evaluate(() => {
    window.manager.form.email = 'shared@example.test'
    window.manager.pendingSubmission.saveDraft()
    window.manager.partialSubmission.setSubmissionHash('shared')
  })
  await load(payer)
  await payer.evaluate(async () => {
    const { manager } = window
    manager.form.update({ payment: 'pi_tab', stripe_payment_intent_id: 'pi_tab', payment_status: 'succeeded' })
    manager.payment.setReceipt('pi_tab', { amount: 1000, currency: 'usd' })
    manager.pendingSubmission.saveDraft()
    await manager.partialSubmission.syncImmediately()
  })
  expect(await payer.evaluate(() => window.saves[0])).toMatchObject({ payment: 'pi_tab', submission_hash: 'shared' })
  await submit(page.mainFrame(), 'first@example.test')
  await page.waitForFunction(() => window.request)
  expect(await page.evaluate(() => window.posted.submission_hash)).toBe('shared')
  expect(await page.evaluate(() => window.posted.payment)).toBeFalsy()
  await finish(page.mainFrame(), 'success')

  await payer.evaluate(() => {
    window.closedDraft = true
    window.dispatchEvent(new Event('blur'))
  })
  await payer.waitForFunction(() => window.manager.partialSubmission.getSubmissionHash() === null, undefined, { timeout: 5000 })
  expect(await payer.evaluate(() => window.saves.at(-1))).toMatchObject({ payment: 'pi_tab', submission_hash: 'shared' })
  expect(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]))).not.toContain('pi_tab')
  for (const outcome of ['422', 'success']) {
    await load(payer)
    expect(await payer.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await payer.evaluate(() => window.manager.resumePayment())
    await submit(payer.mainFrame(), 'retry@example.test')
    await expectPost(payer.mainFrame(), 'pi_tab', 'retry@example.test')
    expect(await payer.evaluate(() => window.posted)).not.toHaveProperty('submission_hash')
    await finish(payer.mainFrame(), outcome)
    await payer.evaluate(() => window.dispatchEvent(new Event('beforeunload')))
    expect(await payer.evaluate(() => window.saves)).toEqual([])
    expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toContain('pi_tab')
  }
  expect(await payer.evaluate(() => sessionStorage.length)).toBe(0)
  await payer.close()
})

test('standalone success retires its own receipt when session reads are revoked', async ({ page }) => {
  await page.goto('https://forms.example.test/forms/first')
  await page.evaluate(() => {
    window.autosave = false
    window.partials = false
  })
  await page.addScriptTag({ content: script })
  const frame = page.mainFrame()
  await frame.evaluate(() => window.ready)
  await pay(frame, 'pi_standalone', 'first@example.test')
  await denySessionReads(frame)
  await finish(frame, 'success')
  await frame.evaluate(() => window.restoreStorage())
  await page.reload()
  expect(await page.evaluate(() => sessionStorage.length)).toBe(0)
  await page.addScriptTag({ content: script })
  await page.evaluate(() => window.ready)
  expect(await page.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
})

test('an embedded correction can outgrow the shared receipt without forking it', async ({ page }) => {
  const { first, second } = await startPayment(page)
  await finish(first, '422')
  await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
  await second.evaluate(() => {
    window.manager.resumePayment()
    const write = Storage.prototype.setItem
    Storage.prototype.setItem = function (key, value) {
      if (this === sessionStorage && value.includes('corrected')) throw new DOMException('Full', 'QuotaExceededError')
      return write.call(this, key, value)
    }
  })
  await submit(second, 'corrected@example.test')
  await expectPost(second, 'pi_test', 'corrected@example.test')
  expect(await second.evaluate(() => JSON.stringify(history.state))).not.toContain('pi_test')
  await finish(second, 'success')
  await expect.poll(() => first.evaluate(() => sessionStorage.length)).toBe(0)
  await second.evaluate(() => window.manager.initialize())
  expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  await submit(first, 'stale@example.test')
  await first.waitForFunction(() => window.request || !window.manager.state.isProcessing)
  expect(await first.evaluate(() => !!window.request)).toBe(false)
})

test('SDK reinitialization during lock acquisition retires the original paid draft', async ({ page }) => {
  const frame = await widget(page, 'first')
  await frame.evaluate(() => {
    const { manager } = window
    const lock = navigator.locks.request.bind(navigator.locks)
    const gate = Promise.withResolvers<void>()
    window.release = gate.resolve
    const request = (...args) => gate.promise.then(() => lock(...args))
    Object.defineProperty(navigator, 'locks', { value: { request } })
    manager.form.update({ payment: 'pi_gate', stripe_payment_intent_id: 'pi_gate', payment_status: 'succeeded' })
    manager.payment.setReceipt('pi_gate', { amount: 1000, currency: 'usd' })
    manager.pendingSubmission.saveDraft()
  })
  expect(await frame.evaluate(() => JSON.stringify(localStorage))).toContain('pi_gate')
  await submit(frame, 'first@example.test')
  await frame.evaluate(() => window.manager.initialize())
  expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
  await frame.evaluate(() => window.release())
  await frame.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
  expect(await frame.evaluate(() => !!window.request)).toBe(false)
  await frame.evaluate(() => window.manager.resumePayment())
  await submit(frame, 'updated@example.test')
  await expectPost(frame, 'pi_gate', 'updated@example.test')
  await finish(frame, 'success')
  await reloadWidget(page, frame)
  expect(await frame.evaluate(() => window.manager.form.payment)).toBeFalsy()
  expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
  expect(await frame.evaluate(() => JSON.stringify(localStorage))).not.toContain('pi_gate')
})

for (const reset of ['initialize', 'updateConfig']) {
  test(`SDK ${reset} drops a resumed payment consumed by a sibling`, async ({ page }) => {
    const { first, second } = await startPayment(page)
    await finish(first, '422')
    await second.waitForFunction(() => window.manager.state.paymentRecovery === 'available')
    await first.evaluate(() => window.manager.initialize())
    for (const frame of [first, second]) {
      await frame.evaluate(() => window.manager.resumePayment())
      expect(await frame.evaluate(() => window.manager.form.payment)).toBe('pi_test')
    }
    await submit(second, 'corrected@example.test')
    await expectPost(second, 'pi_test', 'corrected@example.test')
    await finish(second, 'success')
    for (const frame of [first, second]) {
      await frame.evaluate(reset => {
        const { manager } = window
        return reset === 'initialize' ? manager.initialize() : manager.updateConfig({ ...manager.config.value })
      }, reset)
      expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
      expect(await frame.evaluate(() => window.manager.form.stripe_payment_intent_id)).toBeFalsy()
      expect(await frame.evaluate(() => window.manager.form.payment)).toBeFalsy()
      expect(await frame.evaluate(() => window.manager.payment.receipt)).toBeFalsy()
    }
  })
}

// Real tabs share localStorage, but each retains its own session on reload.
for (const outcome of ['success', '422']) {
  test(`two tabs only recover a private payment backup after a rejected sibling POST (${outcome})`, async ({ page, context }) => {
    const start = async (tab: Page) => {
      await tab.evaluate(() => { window.autosave = true })
      await tab.addScriptTag({ content: script })
      await tab.evaluate(() => window.ready)
    }
    await start(page)
    await page.evaluate(() => {
      const { manager } = window
      manager.form.update({ payment: 'pi_shared', stripe_payment_intent_id: 'pi_shared', payment_status: 'succeeded' })
      manager.payment.setReceipt('pi_shared', { amount: 1000, currency: 'usd' })
      manager.pendingSubmission.saveDraft()
    })
    const sibling = await context.newPage()
    await sibling.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
    await sibling.goto(page.url())
    await start(sibling)
    for (const tab of [sibling, page]) {
      await tab.evaluate(email => {
        window.manager.form.email = email
        window.manager.pendingSubmission.saveDraft()
      }, tab === page ? 'private@example.test' : 'shared@example.test')
    }
    expect(await page.evaluate(() => JSON.stringify(sessionStorage))).toContain('draftOnly')
    await submit(sibling.mainFrame(), 'shared@example.test')
    await expectPost(sibling.mainFrame(), 'pi_shared', 'shared@example.test')
    await finish(sibling.mainFrame(), outcome)
    await page.reload()
    await start(page)
    expect(await page.evaluate(() => window.manager.state.paymentRecovery)).toBe(outcome === 'success' ? null : 'available')
    await page.evaluate(() => window.manager.resumePayment())
    if (outcome === 'success') {
      expect(await page.evaluate(() => window.manager.form.payment)).toBeFalsy()
      expect(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]))).not.toContain('pi_shared')
    } else {
      expect(await page.evaluate(() => window.manager.form.email)).toBe('private@example.test')
      expect(await page.evaluate(() => window.manager.form.payment)).toBe('pi_shared')
    }
  })
}

for (const embedded of [false, true]) {
  test(`new response abandons the paid local copy after quota fallback and reload (embedded=${embedded})`, async ({ page }) => {
    const frame = embedded ? await widget(page, 'quota', true) : page.mainFrame()
    if (!embedded) await reloadWidget(page, frame)
    await frame.evaluate(async partials => {
      const { manager } = window
      manager.form.update({
        payment: 'pi_old', stripe_payment_intent_id: 'pi_old', payment_status: 'succeeded', email: 'old@example.test',
      })
      manager.payment.setReceipt('pi_old', { amount: 1000, currency: 'usd' })
      manager.pendingSubmission.saveDraft()
      const pending = Promise.withResolvers()
      window.savePartial = () => pending.promise
      const sync = partials && manager.partialSubmission.syncImmediately()
      const limit = JSON.stringify(manager.pendingSubmission.get()).length + 100
      const setItem = Storage.prototype.setItem
      Storage.prototype.setItem = function (key, value) {
        if (this === localStorage && value.length > limit) throw new DOMException('Full', 'QuotaExceededError')
        return setItem.call(this, key, value)
      }
      manager.form.email = 'a'.repeat(200) + '@example.test'
      manager.pendingSubmission.saveDraft()
      pending.resolve({ submission_hash: 'small' })
      await sync
    }, embedded)
    if (embedded) expect(await frame.evaluate(() => window.manager.pendingSubmission.get().submission_hash)).toBe('small')
    expect(await frame.evaluate(() => window.manager.pendingSubmission.get().email)).toBe('old@example.test')
    await reloadWidget(page, frame)
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBe('available')
    await frame.evaluate(() => window.manager.restart())
    await reloadWidget(page, frame)
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
    expect(await frame.evaluate(() => window.manager.form.payment)).toBeFalsy()
    expect(await frame.evaluate(() => window.manager.form.email)).toBeFalsy()
    expect(await frame.evaluate(() => JSON.stringify([localStorage, sessionStorage, history.state]))).not.toContain('pi_old')
  })
}

for (const paymentId of ['_stripeReceipt', 'payment_status', 'stripe_payment_intent_id', 'payment']) {
  test(`an iframe can submit and recover a payment field named ${paymentId}`, async ({ page }) => {
    const frame = await widget(page, 'named')
    const answers = paymentId === 'payment'
      ? { stripe_payment_intent_id: 'text answer', payment_status: 'pending review' }
      : { stripe_payment_intent_id: 'pi_named', payment_status: 'succeeded' }
    const configure = () => frame.evaluate(async id => {
      const { manager } = window
      const config = manager.config.value
      const properties = config.properties.map(field => field.type === 'payment' ? { ...field, id } : field)
      if (id === 'payment') {
        properties.push({ type: 'text', id: 'stripe_payment_intent_id' }, { type: 'text', id: 'payment_status' })
      }
      await manager.updateConfig({ ...config, properties })
    }, paymentId)
    await configure()
    const paid = { ...answers, [paymentId]: 'pi_named' }
    await frame.evaluate(data => {
      window.manager.form.update(data)
      window.manager.payment.setReceipt('pi_named', { amount: 1000, currency: 'usd', status: 'succeeded' })
    }, paid)
    for (const outcome of ['422', 'success']) {
      await submit(frame, 'named@example.test')
      await frame.waitForFunction(() => window.request || !window.manager.state.isProcessing)
      expect(await frame.evaluate(() => window.request ? window.posted : window.finished))
        .toMatchObject({ ...paid, email: 'named@example.test' })
      await finish(frame, outcome)
      await reloadWidget(page, frame)
      await configure()
      if (outcome === '422') {
        await frame.waitForFunction(() => window.manager.state.paymentRecovery === 'available', undefined, { timeout: 5000 })
        await frame.evaluate(() => window.manager.resumePayment())
        expect(await frame.evaluate(() => window.manager.payment.receipt)).toEqual({ status: 'succeeded', id: 'pi_named', amount: 1000, currency: 'usd' })
      }
    }
    expect(await frame.evaluate(() => window.manager.state.paymentRecovery)).toBeNull()
    expect(await frame.evaluate(id => window.manager.form[id], paymentId)).toBeFalsy()
  })
}
