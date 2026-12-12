import { expect, test } from '@playwright/test'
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
    window.reactive = reactive
    createApp({
      setup() {
        window.manager = useFormManager({
          slug: 'first', form_pending_submission_key: 'first', auto_save: true,
          properties: [{ type: 'payment', id: 'payment', amount: 10, currency: 'USD' }, { type: 'nf-page-break', id: 'break' }, { type: 'email', id: 'email' }]
        }, undefined, { onRecoveredSubmission: (...args) => { window.confirmation = args } })
        window.ready = manager.initialize()
        return () => null
      }
    }).mount('#app')
  ` },
}).outputFiles[0].text

for (const outcome of ['422', 'success', 'removed', 'storage denied']) {
  test(`SDK payment across two documents during a pending POST (${outcome})`, async ({ page }) => {
    await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
    await page.goto('https://shop.example.test/')
    async function widget(token: string) {
      const loaded = page.waitForEvent('framenavigated', frame => frame.name() === token)
      await page.evaluate(token => {
        const iframe = document.createElement('iframe')
        iframe.name = token
        iframe.src = 'https://forms.example.test/forms/first?_sdkParentOrigin=https%3A%2F%2Fshop.example.test&_sdkToken=' + token
        document.body.append(iframe)
      }, token)
      const frame = await loaded
      await frame.addScriptTag({ content: script })
      await frame.evaluate(() => window.ready)
      return frame
    }

    const first = await widget('first')
    await first.evaluate(() => {
      const { manager } = window
      manager.state.currentPage = 1
      manager.form.update({
        email: 'paid@example.test', payment: 'pi_test', stripe_payment_intent_id: 'pi_test', payment_status: 'succeeded',
      })
      manager.payment.setReceipt('pi_test', { amount: 1000, currency: 'usd' })
      window.finished = manager.submit().catch(error => error.status)
    })
    expect(await first.evaluate(() => window.posted.payment)).toBe('pi_test')
    const second = await widget('second')
    expect(await second.evaluate(() => window.manager.state.paymentRecovery)).toBe('waiting')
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
      await first.evaluate(outcome => {
        if (outcome !== 'success') window.request.reject({ status: 422 })
        else window.request.resolve({ submission_id: 'private', pdf_download_url: '/signed' })
        return window.finished
      }, outcome)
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
        const result = window.manager.submit()
        window.request.resolve({ success: true })
        return result
      })
      expect(await second.evaluate(() => window.posted)).toMatchObject({ payment: 'pi_test', email: 'paid@example.test' })
    }
    expect(await second.evaluate(() => sessionStorage.length)).toBe(0)
    expect(await second.evaluate(() => JSON.stringify(localStorage))).not.toContain('pi_test')
  })
}
