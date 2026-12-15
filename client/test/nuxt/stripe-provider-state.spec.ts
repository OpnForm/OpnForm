import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useFormPayment } from '~/lib/forms/composables/useFormPayment'
import { formsApi } from '~/api'
import { computed, defineComponent, h, nextTick } from 'vue'
import { mount } from '@vue/test-utils'
import { useFormManager } from '~/lib/forms/composables/useFormManager'
import { OpnFormLocalSDK } from '~/lib/sdk/useSdkBridge'
import { usePendingSubmission } from '~/lib/forms/composables/usePendingSubmission'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('~/api', () => ({ formsApi: { stripe: { getAccount: vi.fn(), createPaymentIntent: vi.fn() } } }))

describe('Stripe provider selection', () => {
  beforeEach(() => vi.clearAllMocks())

  function payment() {
    const block = { type: 'payment', provider: 'stripe', stripe_account_id: '123' }
    const handler = useFormPayment({ slug: 'test-form' }, {})
    return { block, handler, elements: handler.getPaymentData(block).stripeElements }
  }

  it('preserves the connected account and entered card when the same block renders again', async () => {
    vi.mocked(formsApi.stripe.getAccount).mockResolvedValue({ type: 'success', stripeAccount: 'acct_connected' })
    const { block, handler, elements } = payment()
    await elements.prepareStripeState('test-form', '123')
    elements.setStripeInstance({ confirmCardPayment: vi.fn(), createToken: vi.fn() })
    elements.setCardElement({ _empty: false })
    elements.setIntentId('pi_current')
    const card = elements.state.card

    handler.getPaymentData(block)

    expect(elements.state.stripeAccountId).toBe('acct_connected')
    expect(elements.state.card).toBe(card)
    expect(elements.state.intentId).toBe('pi_current')
    expect(elements.isReadyForPayment).toBeTruthy()
  })

  it('protects answers from SDK resets until the checkout can be safely released', async () => {
    let manager: ReturnType<typeof useFormManager>
    const wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager({ id: 93, slug: 'test-form', properties: [], form_pending_submission_key: 'sdk-reset' })
        return () => h('div')
      },
    }))
    try {
      const sdk = new OpnFormLocalSDK()._registerForm('test-form', { formManager: manager! })
      manager!.form.update({ answer: 'Current answer' })
      manager!.state.isProcessing = true

      expect(sdk.reset()).toBe(false)
      expect(sdk.clearAll()).toBe(false)
      expect(manager!.state.isProcessing).toBe(true)

      manager!.state.isProcessing = false
      const checkout = { field: 'payment', intent: 'pi_current', token: 'retry-token' }
      manager!.pendingSubmission.setPaymentRetry(checkout)
      manager!.pendingSubmission.setPaymentReceipt(checkout)
      vi.mocked(formsApi.stripe.createPaymentIntent).mockResolvedValue({ checkout_released: false })
      expect(await sdk.reset()).toBe(false)
      expect(await sdk.clearAll()).toBe(false)
      expect(manager!.form.data()).toEqual({ answer: 'Current answer' })
      expect(manager!.pendingSubmission.getPaymentReceipt()?.token).toBe('retry-token')

      vi.mocked(formsApi.stripe.createPaymentIntent).mockResolvedValueOnce({ checkout_released: true })
      expect(await sdk.clearAll()).toBe(true)
      expect(formsApi.stripe.createPaymentIntent).toHaveBeenLastCalledWith('test-form', {
        retry: { intent: 'pi_current', token: 'retry-token', abandon: true },
      })
      expect(manager!.pendingSubmission.getPaymentRetry()).toBeNull()
      expect(manager!.pendingSubmission.getPaymentReceipt()).toBeNull()

      manager!.pendingSubmission.setPaymentReceipt(checkout)
      await manager!.updateConfig({ ...manager!.config.value, form_pending_submission_key: 'sdk-reset-new-version' })
      expect(sdk.clearAll()).toBe(true)
      expect(manager!.pendingSubmission.getPaymentReceipt()).toBeNull()
    } finally {
      manager!.pendingSubmission.setPaymentReceipt(null)
      manager!.pendingSubmission.clear()
      wrapper.unmount()
    }
  })

  it('recovers the signed checkout without reporting the current draft as submitted', async () => {
    let manager: ReturnType<typeof useFormManager>
    const wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager({ slug: 'test-form', properties: [] })
        return () => h('div')
      },
    }))
    const postMessage = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    try {
      manager!.form.update({ answer: 'Unsaved answer' })
      manager!.pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
      vi.mocked(formsApi.stripe.createPaymentIntent).mockResolvedValueOnce({
        receipt: { recovered: true, redirect: false, completion_time: 42 },
      })

      expect(await manager!.recoverPendingSubmission()).toMatchObject({ recovered: true, completion_time: 42 })
      expect(formsApi.stripe.createPaymentIntent).toHaveBeenLastCalledWith('test-form', {
        retry: { intent: 'pi_current', token: 'retry-token', receipt: true },
      })
      expect(postMessage).toHaveBeenCalledWith(
        expect.objectContaining({ type: 'form-submitted', submission_data: {}, completion_time: 42 }),
        window.location.origin,
      )
      expect(manager!.state.isSubmitted).toBe(true)
      expect(manager!.pendingSubmission.getPaymentRetry()).toBeNull()
    } finally {
      postMessage.mockRestore()
      manager!.pendingSubmission.clear()
      wrapper.unmount()
    }
  })

  it('ignores a receipt that arrives after the form unmounts', async () => {
    let manager: ReturnType<typeof useFormManager>
    const wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager({ slug: 'test-form', properties: [] })
        return () => h('div')
      },
    }))
    let completeRequest: (response: object) => void = () => {}
    vi.mocked(formsApi.stripe.createPaymentIntent).mockReturnValueOnce(new Promise((resolve) => {
      completeRequest = resolve
    }))
    const postMessage = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    try {
      const checkout = { field: 'payment', intent: 'pi_current', token: 'retry-token' }
      manager!.pendingSubmission.setPaymentRetry(checkout)
      const recovery = manager!.recoverPendingSubmission()
      expect(manager!.state.isProcessing).toBe(true)
      await expect(manager!.submit()).rejects.toBe('Processing')
      wrapper.unmount()
      completeRequest({ receipt: { recovered: true, redirect: false } })

      expect(await recovery).toBeNull()
      expect(manager!.pendingSubmission.getPaymentRetry()).toMatchObject(checkout)
      expect(postMessage).not.toHaveBeenCalled()
    } finally {
      postMessage.mockRestore()
      manager!.pendingSubmission.clear()
    }
  })

  it('finds the original receipt after a form change without clearing the new draft', async () => {
    let manager: ReturnType<typeof useFormManager>
    const config = { id: 92, slug: 'test-form', auto_save: true, properties: [], form_pending_submission_key: 'version-one' }
    const wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager(config)
        return () => h('div')
      },
    }))
    const clearDraft = vi.spyOn(manager!.pendingSubmission, 'clear')
    try {
      const checkout = { field: 'payment', intent: 'pi_current', token: 'retry-token' }
      manager!.pendingSubmission.setPaymentRetry(checkout)
      manager!.pendingSubmission.setPaymentReceipt(checkout)
      await manager!.updateConfig({ ...config, form_pending_submission_key: 'version-two' })
      expect(manager!.pendingSubmission.getPaymentRetry()).toBeNull()
      vi.mocked(formsApi.stripe.createPaymentIntent).mockResolvedValueOnce({
        receipt: { recovered: true, redirect: false, completion_time: 42 },
      })

      expect(await manager!.recoverPendingSubmission()).toMatchObject({ recovered: true })
      expect(formsApi.stripe.createPaymentIntent).toHaveBeenLastCalledWith('test-form', {
        retry: { intent: 'pi_current', token: 'retry-token', receipt: true },
      })
      expect(clearDraft).not.toHaveBeenCalled()
      expect(manager!.pendingSubmission.getPaymentReceipt()).toBeNull()
      expect(manager!.state.isProcessing).toBe(false)
    } finally {
      clearDraft.mockRestore()
      manager!.pendingSubmission.setPaymentReceipt(null)
      await manager!.updateConfig(config)
      manager!.pendingSubmission.clear()
      wrapper.unmount()
    }
  })

  it('does not request a receipt when the pending final submit fails after unmount', async () => {
    let manager: ReturnType<typeof useFormManager>
    const wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager({ slug: 'test-form', properties: [] })
        return () => h('div')
      },
    }))
    let rejectSubmit: (reason: Error) => void = () => {}
    const post = vi.spyOn(manager!.form, 'post').mockImplementation(() => new Promise((resolve, reject) => {
      rejectSubmit = reject
    }))
    try {
      await manager!.initialize()
      manager!.pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
      const submission = manager!.submit().catch(error => error)
      await vi.waitFor(() => expect(post).toHaveBeenCalledOnce())
      wrapper.unmount()
      rejectSubmit(new Error('Connection lost'))

      expect(await submission).toEqual(new Error('Connection lost'))
      expect(formsApi.stripe.createPaymentIntent).not.toHaveBeenCalled()
    } finally {
      post.mockRestore()
      manager!.pendingSubmission.clear()
      wrapper.unmount()
    }
  })

  it('only clears the payment attempt identified by a server retry response', () => {
    const form = {
      payment: 'pi_current',
      stripe_payment_intent_id: 'pi_current',
      payment_status: 'processing',
      update: vi.fn(),
    }
    const handler = useFormPayment({ slug: 'test-form' }, form)
    const { stripeElements } = handler.getPaymentData({ type: 'payment', stripe_account_id: '123' })
    stripeElements.setIntentId('pi_current')

    handler.resetFailedPayment({ field: 'payment', intent: 'pi_previous' })
    expect(form.update).not.toHaveBeenCalled()
    expect(stripeElements.state.intentId).toBe('pi_current')

    handler.resetFailedPayment({ field: 'payment', intent: 'pi_current' })
    expect(form.update).toHaveBeenCalledExactlyOnceWith({
      payment: null, stripe_payment_intent_id: null, payment_status: null,
    })
    expect(stripeElements.state.intentId).toBeNull()
  })

  it.each([
    ['requires_payment_method', true], ['requires_payment_method', false],
    ['requires_action', false], ['succeeded', false], ['canceled', false],
  ])('checks the same intent when retry ends in %s with card details: %s', async (status, cardEntered) => {
    const form = {
      payment: 'pi_current',
      update: vi.fn((data: object) => Object.assign(form, data)),
      errors: { set: vi.fn() },
      data: () => ({ payment: form.payment }),
    }
    const pending = {
      getPaymentRetry: () => ({ field: 'payment', intent: 'pi_current', token: 'retry-token' }),
      setPaymentRetry: vi.fn(),
    }
    const handler = useFormPayment({ slug: 'test-form' }, form, pending)
    const block = { id: 'payment', type: 'payment', stripe_account_id: '123' }
    vi.mocked(formsApi.stripe.getAccount).mockResolvedValue({ type: 'success', stripeAccount: 'acct_connected' })
    const { stripeElements } = handler.getPaymentData(block)
    await stripeElements.prepareStripeState('test-form', '123')
    const confirmCardPayment = vi.fn().mockResolvedValue({ paymentIntent: { id: 'pi_current', status: 'succeeded' } })
    stripeElements.setStripeInstance({ confirmCardPayment, createToken: vi.fn() })
    if (cardEntered) {
      stripeElements.setCardElement({ _empty: false })
      stripeElements.setBillingDetails({ name: 'Test User', email: 'person@example.test' })
    }
    handler.resetFailedPayment({ field: 'payment', intent: 'pi_current', resume: true })

    vi.mocked(formsApi.stripe.createPaymentIntent).mockResolvedValue({
      type: 'success',
      intent: {
        id: 'pi_current', status, retry_token: 'retry-token',
        secret: ['requires_payment_method', 'requires_action'].includes(status) ? 'test-secret' : null,
      },
    })
    const result = await handler.processPayment(block, false)

    expect(formsApi.stripe.createPaymentIntent).toHaveBeenCalledExactlyOnceWith('test-form', {
      submission_data: { payment: null },
      checkout_token_supported: true,
      retry: { intent: 'pi_current', token: 'retry-token' },
    })
    expect(confirmCardPayment).toHaveBeenCalledTimes(cardEntered || status === 'requires_action' ? 1 : 0)
    if (status === 'requires_action') {
      expect(confirmCardPayment).toHaveBeenCalledWith('test-secret', undefined)
    }
    expect(result.success).toBe(status !== 'canceled')
    const skipped = !cardEntered && status === 'requires_payment_method'
    expect(result.skipped === true).toBe(skipped)
    expect(form.payment).toBe(status === 'canceled' || skipped ? null : 'pi_current')
  })

  it.each(['interrupted', 'succeeded'])('reopens the first checkout after a reload when confirmation was %s', async (outcome) => {
    const config = {
      slug: 'test-form',
      auto_save: false,
      form_pending_submission_key: `stripe-confirmation-${outcome}`,
    }
    const block = { id: 'payment', type: 'payment', stripe_account_id: '123' }
    vi.mocked(formsApi.stripe.getAccount).mockResolvedValue({ type: 'success', stripeAccount: 'acct_connected' })
    const confirmCardPayment = vi.fn()
    if (outcome === 'interrupted') {
      confirmCardPayment.mockRejectedValueOnce(new Error('Connection interrupted'))
    } else {
      confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: 'pi_current', status: 'succeeded' } })
    }

    async function mountCheckout() {
      const form = {
        update: vi.fn(),
        errors: { set: vi.fn() },
        data: () => ({}),
      }
      const pending = usePendingSubmission(config, computed(() => ({})))
      const handler = useFormPayment(config, form, pending)
      const { stripeElements } = handler.getPaymentData(block)
      await stripeElements.prepareStripeState('test-form', '123')
      stripeElements.setStripeInstance({ confirmCardPayment, createToken: vi.fn() })
      stripeElements.setCardElement({ _empty: false })
      stripeElements.setBillingDetails({ name: 'Test User', email: 'person@example.test' })
      return { form, pending, handler }
    }

    vi.mocked(formsApi.stripe.createPaymentIntent)
      .mockResolvedValueOnce({ type: 'success', intent: { id: 'pi_current', secret: 'test-secret', retry_token: 'retry-token' } })
      .mockResolvedValueOnce({ type: 'success', intent: { id: 'pi_current', status: 'succeeded', retry_token: 'retry-token' } })

    const first = await mountCheckout()
    try {
      expect((await first.handler.processPayment(block)).success).toBe(outcome === 'succeeded')
      const reopened = await mountCheckout()
      expect((await reopened.handler.processPayment(block)).success).toBe(true)

      expect(formsApi.stripe.createPaymentIntent).toHaveBeenNthCalledWith(2, 'test-form', {
        submission_data: {},
        checkout_token_supported: true,
        retry: { intent: 'pi_current', token: 'retry-token' },
      })
      expect(confirmCardPayment).toHaveBeenCalledTimes(1)
      expect(reopened.form.update).toHaveBeenCalledWith({
        payment: 'pi_current', stripe_payment_intent_id: 'pi_current', payment_status: 'succeeded',
      })
    } finally {
      first.pending.clear()
    }
  })

  it.each([true, false])('restores a retry credential apart from draft answers with autosave %s', async (autoSave) => {
    const config = { slug: 'test-form', auto_save: autoSave, form_pending_submission_key: 'stripe-retry-test' }
    const form = { payment: 'pi_current' }
    const pending = usePendingSubmission(config, computed(() => form))
    const handler = useFormPayment(config, form, pending)

    try {
      pending.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
      await nextTick()
      expect(handler.getRetryToken()).toBe('retry-token')
      expect(pending.get()).toEqual(autoSave ? { payment: 'pi_current', submission_hash: null } : {})
      expect(form).toEqual({ payment: 'pi_current' })
    } finally {
      pending.clear()
    }
  })

  it('only imports a different tab’s checkout while restoring answers for that exact payment', async () => {
    const config = { slug: 'test-form', auto_save: true, form_pending_submission_key: 'stripe-draft-ownership' }
    const original = usePendingSubmission(config, computed(() => ({})))
    try {
      original.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token', resume: true })
      await nextTick()
      window.sessionStorage.removeItem(`${original.formPendingSubmissionKey.value}-payment-retry`)

      const reopened = usePendingSubmission(config, computed(() => ({})))
      expect(reopened.getPaymentRetry()).toBeNull()
      reopened.restorePaymentRetry({ payment: 'pi_different' })
      expect(reopened.getPaymentRetry()).toBeNull()
      reopened.setPaymentRetry(null)
      reopened.restorePaymentRetry({ payment: 'pi_current' })
      expect(reopened.getPaymentRetry()?.token).toBe('retry-token')
    } finally {
      original.clear()
    }
  })

  it.each(['456', null])('clears payment state when the selected provider changes to %s', async providerId => {
    vi.mocked(formsApi.stripe.getAccount).mockResolvedValue({ type: 'success', stripeAccount: 'acct_connected' })
    const { block, handler, elements } = payment()
    await elements.prepareStripeState('test-form', '123')
    elements.setCardElement({ _empty: false })
    elements.setIntentId('pi_current')

    handler.getPaymentData({ ...block, stripe_account_id: providerId })

    expect(elements.state.stripeAccountId).toBeNull()
    expect(elements.state.card).toBeNull()
    expect(elements.state.intentId).toBeNull()
  })

  it.each(['success', 'error'])('ignores an old account request completing with %s after a provider change', async outcome => {
    let finish: (value: unknown) => void = () => {}
    let fail: (reason: unknown) => void = () => {}
    vi.mocked(formsApi.stripe.getAccount).mockReturnValueOnce(new Promise((resolve, reject) => { finish = resolve; fail = reject }))
    const { block, handler, elements } = payment()
    const pending = elements.prepareStripeState('test-form', '123')
    handler.getPaymentData({ ...block, stripe_account_id: '456' })
    vi.mocked(formsApi.stripe.getAccount).mockResolvedValueOnce({ type: 'success', stripeAccount: 'acct_new' })
    await elements.prepareStripeState('test-form', '456')

    if (outcome === 'success') finish({ type: 'success', stripeAccount: 'acct_old' })
    else fail(new Error('Old request failed'))
    await pending

    expect(elements.state.stripeAccountId).toBe('acct_new')
    expect(elements.state.hasAccountLoadingError).toBe(false)
    expect(elements.state.isLoadingAccount).toBe(false)
  })
})
