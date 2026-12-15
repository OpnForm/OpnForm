import { paymentFields, paymentIntent } from '../paymentDraft'
import { toValue, ref, shallowRef } from 'vue'
import { createStripeElements } from '~/composables/components/stripe/useStripeElements'
import { formsApi } from '~/api'
import { matchesPaymentAmount, missingPaymentAmount } from '../paymentAmount'
// Assume Stripe is loaded globally or via another mechanism if needed client-side
// For server-side/Nuxt API routes, import Stripe library properly.

/**
 * @fileoverview Composable for handling payment processing, currently focused on Stripe.
 */
export function useFormPayment(formConfig, form, pendingSubmission = null) {
  const stripeElements = ref(null)
  const confirmation = shallowRef(null)
  // Keep the receipt across page unmounts, outside the answers sent to the API.
  const savedReceipt = shallowRef(null)
  let retryCheckout = null
  let retryConfig = null

  const setRetry = (checkout) => {
    retryCheckout = checkout
    retryConfig = toValue(formConfig)
    pendingSubmission?.setPaymentRetry(checkout)
  }

  const getRetry = () => (retryConfig === toValue(formConfig) ? retryCheckout : null) ?? pendingSubmission?.getPaymentRetry()

  const getRetryToken = () => {
    const checkout = getRetry()
    return checkout && form[checkout.field] === checkout.intent ? checkout.token : null
  }

  const hasCheckout = () => {
    const field = toValue(formConfig)?.properties?.find(property => property.type === 'payment')
    return Boolean(getRetry()) || (!form.submission_id && field && isPaymentIntentId(form[field.id]))
  }

  const clearRetry = () => {
    setRetry(null)
    stripeElements.value?.setIntentId(null)
  }

  const hasSignedCheckout = () => Boolean(getRetry()?.token)
  const getReceiptCheckout = (allowPreviousVersion) => {
    const checkout = getRetry()
    return checkout?.token || !allowPreviousVersion ? checkout : pendingSubmission?.getPaymentReceipt()
  }
  const hasSignedReceipt = () => Boolean(getReceiptCheckout(true)?.token)

  const rememberReceipt = () => {
    if (getRetryToken()) pendingSubmission?.setPaymentReceipt(getRetry())
  }

  const forgetReceipt = (completedToken) => {
    const savedReceipt = pendingSubmission?.getPaymentReceipt?.()
    if (savedReceipt && savedReceipt.token === completedToken) pendingSubmission.setPaymentReceipt(null)
  }

  const findReceipt = async (allowPreviousVersion = false) => {
    const checkout = getReceiptCheckout(allowPreviousVersion)
    const slug = toValue(formConfig)?.slug
    if (!import.meta.client || !checkout?.token || !slug) return null

    try {
      const response = await formsApi.stripe.createPaymentIntent(slug, {
        retry: { intent: checkout.intent, token: checkout.token, receipt: true },
      })
      if (toValue(formConfig)?.slug !== slug || getReceiptCheckout(allowPreviousVersion)?.token !== checkout.token
        || response?.receipt?.recovered !== true) return null

      return {
        result: response.receipt,
        clearVersionedDraft: !checkout.version || checkout.version === pendingSubmission.formPendingSubmissionKey.value,
        token: checkout.token,
      }
    } catch {
      return null
    }
  }

  const abandonCheckout = async () => {
    const checkout = getRetry()
    const slug = toValue(formConfig)?.slug
    if (!checkout?.token || !slug) return false

    const response = await formsApi.stripe.createPaymentIntent(slug, {
      retry: { intent: checkout.intent, token: checkout.token, abandon: true },
    })
    if (response?.checkout_released !== true || toValue(formConfig)?.slug !== slug
      || getRetry()?.intent !== checkout.intent) return false

    if (form[checkout.field] === checkout.intent) {
      savedReceipt.value = null
      form.update(paymentFields(toValue(formConfig), checkout.field, null, null))
    }
    forgetReceipt(checkout.token)
    clearRetry()
    return true
  }

  function setReceipt(id, intent) {
    const field = toValue(formConfig)?.properties?.find(block => block?.type === 'payment')?.id
    if (intent?.retryToken && field && getRetry()?.intent !== id) {
      setRetry({ field, intent: id, token: intent.retryToken, resume: true })
    }
    savedReceipt.value = { id, amount: intent?.amount, currency: intent?.currency, status: intent?.status }
    const checkout = getRetry()
    if (checkout?.intent === id) savedReceipt.value.retryToken = checkout.token
  }

  function paymentAmountError(block, isLaterField) {
    const receipt = savedReceipt.value
    if (!receipt) return
    if (receipt.id === paymentIntent(toValue(formConfig), form, block.id) &&
      matchesPaymentAmount(block, form.data(), receipt, isLaterField)) return
    const error = missingPaymentAmount(block, receipt)
      ? 'We could not verify the payment amount. Do not pay again. Contact the form owner.'
      : 'The amount does not match your payment. Check your answers before submitting again.'
    form.errors.set(block.id, error)
    return error
  }

  /**
   * Gets payment-related data for a specific payment block
   * @param {Object} paymentBlock - The payment field configuration
   * @returns {Object|null} Payment data including stripeElements or null if not applicable
   */
  const getPaymentData = (paymentBlock) => {
    if (!import.meta.client || !paymentBlock || paymentBlock.type !== 'payment') return null

    // Create Stripe elements if needed and this is a Stripe payment
    if (paymentBlock.provider === 'stripe' || !paymentBlock.provider) {
      // Ensure account ID is a string (Stripe.js requires a string)
      const accountId = paymentBlock.stripe_account_id ? String(paymentBlock.stripe_account_id) : null

      if (!stripeElements.value) {
        // Create the Stripe elements with the account ID
        stripeElements.value = createStripeElements(accountId)
      } else if (stripeElements.value) {
        // Update the account ID if the instance already exists
        // Use the proper setter method to avoid readonly errors
        if (typeof stripeElements.value.setAccountId === 'function') {
          const changed = stripeElements.value.setAccountId(accountId)
          if (changed) clearRetry()
          if (changed && paymentBlock.id && isPaymentIntentId(form[paymentBlock.id])) {
            savedReceipt.value = null
            form.update(paymentFields(toValue(formConfig), paymentBlock.id, null, null))
          }
        }
      }

      return {
        stripeElements: stripeElements.value,
        unverifiedAmount: missingPaymentAmount(paymentBlock, savedReceipt.value),
        oauthProviderId: accountId
      }
    }
    return null
  }

  const capturePaymentContext = (paymentBlockId) => {
    const config = toValue(formConfig)
    const block = config?.properties?.find(field => field?.type === 'payment' && field.id === paymentBlockId)
    return {
      stripe: stripeElements.value?.state?.stripe,
      card: stripeElements.value?.state?.card,
      accountId: stripeElements.value?.state?.stripeAccountId,
      slug: config?.slug,
      formId: config?.id,
      draftKey: config?.form_pending_submission_key,
      blockId: block?.id,
      provider: block?.provider || 'stripe',
      providerId: block?.stripe_account_id ? String(block.stripe_account_id) : null,
    }
  }

  const isPaymentContextCurrent = (context) => {
    const current = capturePaymentContext(context.blockId)
    return Object.keys(context).every(key => context[key] === current[key])
  }

  // Only a successful confirmation can outlive its requesting session. The
  // original submit/navigation and any errors still belong to that session.
  function retainConfirmation(isActive) {
    const pending = confirmation.value
    if (!pending) return
    if (!isActive || !isPaymentContextCurrent(pending.context)) {
      confirmation.value = null
      return
    }
    pending.isOwner = isActive
  }

  const changedPaymentResult = (paymentBlockId) => {
    const error = 'Payment configuration changed. Please reload the form before paying again.'
    if (paymentBlockId) form.errors.set(paymentBlockId, error)
    return { success: false, error }
  }

  /**
   * Creates a payment intent with the Stripe API using a POST request.
   * @param {String} paymentBlockId - The form's payment field.
   * @returns {Promise<Object>} The result of creating the payment intent.
   */
  const _createPaymentIntent = async (paymentBlockId) => {
    if (!import.meta.client) {
      return { success: false, error: 'Client-side only operation' }
    }

    try {

      // Get form slug from config
      const config = toValue(formConfig)
      const formSlug = config.slug

      if (!formSlug) {
        console.error('Missing form slug in config')
        return { success: false, error: 'Invalid form configuration' }
      }

      const checkout = getRetry()
      const payload = { submission_data: form.data() ?? [], checkout_token_supported: true }
      if (checkout?.resume && checkout.field === paymentBlockId) {
        payload.retry = { intent: checkout.intent, token: checkout.token }
      }

      const response = await formsApi.stripe.createPaymentIntent(formSlug, payload)
      if (response?.type === 'success' && response.intent?.id) {
        return {
          success: true,
          client_secret: response.intent.secret,
          intentId: response.intent.id,
          retryToken: response.intent.retry_token,
          amount: response.intent.amount,
          currency: response.intent.currency,
          status: response.intent.status,
        }
      }

      // Handle error response
      return {
        success: false,
        error: response?.message || 'Could not create payment: Invalid response from server'
      }
    } catch (error) {
      return {
        success: false,
        error: error.data?.errors?.retry?.[0] || error.message || 'Failed to create payment'
      }
    }
  }

  const recordPayment = (field, intent, token) => {
    if (token) setRetry({ field, intent: intent.id, token, resume: true })
    setReceipt(intent.id, intent)
    form.update(paymentFields(toValue(formConfig), field, intent.id, intent.status))
    stripeElements.value?.setIntentId?.(intent.id)
  }

  /**
   * Confirms the Stripe payment on the client-side using Stripe.js.
   * @param {String} clientSecret - The Stripe client secret.
   * @param {String} paymentBlockId - The ID of the payment block for setting errors.
   * @param {Function} isActive - Whether the requesting form session is still current.
   * @returns {Promise<Object>} The result of the payment confirmation.
   */
  const _confirmStripePayment = async (clientSecret, paymentBlockId, isActive = () => true, retryToken = null, resumeAuthentication = false) => {
    if (!import.meta.client) {
      return { success: false, error: 'Client-side only operation' }
    }

    if (!stripeElements.value || !stripeElements.value.state) {
      return { success: false, error: 'Stripe elements not initialized' }
    }

    const state = stripeElements.value.state
    const { stripe, card } = state
    const context = capturePaymentContext(paymentBlockId)

    if (!stripe || (!resumeAuthentication && !card)) {
      const error = 'Stripe or card element not available'
      if (paymentBlockId) form.errors.set(paymentBlockId, error)
      return { success: false, error }
    }

    const pending = { context }
    confirmation.value = pending
    try {
      const paymentDetails = resumeAuthentication ? undefined : {
        payment_method: {
          card: card,
          billing_details: {
            name: state.cardHolderName || '',
            email: state.cardHolderEmail || ''
          }
        },
        receipt_email: state.cardHolderEmail
      }
      const result = await stripe.confirmCardPayment(clientSecret, paymentDetails)
      const confirmed = !result.error && ['succeeded', 'processing'].includes(result.paymentIntent?.status)
      const active = isActive()
      const retained = confirmed && pending.isOwner?.()
      if (confirmation.value !== pending || (!active && !retained)) {
        return { success: false, stale: true }
      }
      if (!isPaymentContextCurrent(context)) {
        return active ? changedPaymentResult(paymentBlockId) : { success: false, stale: true }
      }

      // Check for errors
      if (result.error) {
        console.error('Payment confirmation error:', result.error)
        const errorMessage = result.error.message || 'Payment failed. Please try again.'

        if (paymentBlockId) {
          form.errors.set(paymentBlockId, errorMessage)
        }

        return {
          success: false,
          error: errorMessage,
          code: result.error.code,
          type: result.error.type
        }
      }

      // Handle payment intent status
      if (result.paymentIntent) {
        const status = result.paymentIntent.status
        const intentId = result.paymentIntent.id

        // Store successful payment intent ID
        if (confirmed) {
          recordPayment(paymentBlockId, result.paymentIntent, retryToken)

          return {
            success: true,
            paymentIntent: result.paymentIntent,
            status: status,
            intentId: intentId
          }
        } else {
          // Payment intent exists but status is not successful
          const failMessage = `Payment failed with status: ${status}`
          console.error(failMessage)

          if (paymentBlockId) {
            form.errors.set(paymentBlockId, failMessage)
          }

          return { success: false, error: failMessage }
        }
      }

      // If we get here, something unexpected happened
      const unexpectedError = 'Payment failed with an unexpected error'
      if (paymentBlockId) {
        form.errors.set(paymentBlockId, unexpectedError)
      }

      return { success: false, error: unexpectedError }

    } catch (error) {
      if (!isActive()) return { success: false, stale: true }
      console.error('Payment confirmation error:', error)

      const errorMessage = error.message || 'Payment confirmation failed'

      if (paymentBlockId) {
        form.errors.set(paymentBlockId, errorMessage)
      }

      return {
        success: false,
        error: errorMessage,
        code: error.code,
        type: error.type
      }
    } finally {
      if (confirmation.value === pending) confirmation.value = null
    }
  }

  const validateCard = (required) => {
    const state = stripeElements.value?.state
    if (!state) return 'Payment system not ready'
    if (!state.stripe) return 'Stripe.js not initialized'
    if (!state.card || state.card._empty) {
      return required ? 'Please enter your card details' : false
    }
    if (!state.cardHolderName) return 'Please enter the name on your card'
    if (!state.cardHolderEmail) return 'Please enter your billing email'
    return null
  }

  /**
   * Process a payment for the form
   * @param {Object} paymentBlock - The payment block from the form config
   * @param {Boolean} isRequired - Whether payment is required
   * @param {Function} isActive - Whether the requesting form session is still current.
   * @param {Function} [isLaterField] - Only during navigation, identifies answers on later pages.
   * @returns {Promise<Object>} The result of the payment processing
   */
  const processPayment = async (paymentBlock, isRequired = true, isActive = () => true, isLaterField) => {
    if (!isActive()) return { success: false, stale: true }
    // Only process payments on the client side
    if (!import.meta.client) {
      console.warn('Payment processing attempted on server')
      return { success: false, error: 'Payment can only be processed in the browser' }
    }

    // Validate the payment block
    if (!paymentBlock || paymentBlock.type !== 'payment') {
      console.error('Invalid payment block provided:', paymentBlock)
      return { success: false, error: 'Invalid payment block' }
    }

    const paymentBlockId = paymentBlock.id

    // First check for existing payment in form data
    const error = paymentAmountError(paymentBlock, isLaterField)
    if (error) return { success: false, error }
    const existingPaymentId = form[paymentBlockId]
    if (existingPaymentId && isPaymentIntentId(existingPaymentId)) {
      return { success: true, intentId: existingPaymentId }
    }

    const checkout = getRetry()
    const resuming = checkout?.resume && checkout.field === paymentBlockId
    if (!resuming) {
      const error = validateCard(isRequired)
      if (error === false) return { success: true, skipped: true }
      if (error) {
        form.errors.set(paymentBlockId, error)
        return { success: false, error }
      }
    }

    try {
      // Step 1: Create payment intent
      const config = toValue(formConfig)
      const formSlug = config.slug

      if (!formSlug) {
        const error = 'Missing form slug'
        if (paymentBlockId) form.errors.set(paymentBlockId, error)
        return { success: false, error }
      }

      // Create payment intent
      const context = capturePaymentContext(paymentBlockId)
      const intentResult = await _createPaymentIntent(paymentBlockId)
      if (!isActive()) return { success: false, stale: true }
      if (!isPaymentContextCurrent(context)) return changedPaymentResult(paymentBlockId)

      if (intentResult.status === 'succeeded' || intentResult.status === 'processing') {
        recordPayment(paymentBlockId, {
          id: intentResult.intentId,
          status: intentResult.status,
          amount: intentResult.amount,
          currency: intentResult.currency,
        }, intentResult.retryToken)
        return intentResult
      }

      if (intentResult.status === 'canceled') {
        clearRetry()
        const error = 'This payment attempt was canceled. You can try paying again.'
        form.errors.set(paymentBlockId, error)
        return { success: false, error }
      }

      if (!intentResult.success || !intentResult.client_secret) {
        const error = intentResult.error || 'Failed to create payment intent'
        console.error('Payment intent creation failed:', error)
        if (paymentBlockId) form.errors.set(paymentBlockId, error)
        return { success: false, error }
      }

      const resumeAuthentication = intentResult.status === 'requires_action'
      if (resuming && !resumeAuthentication) {
        const error = validateCard(isRequired)
        if (error === false) return { success: true, skipped: true }
        if (error) {
          form.errors.set(paymentBlockId, error)
          return { success: false, error }
        }
      }

      // A lost confirmation response must not start another payment on the next click.
      if (intentResult.retryToken) {
        setRetry({ field: paymentBlockId, intent: intentResult.intentId, token: intentResult.retryToken, resume: true })
      }

      return await _confirmStripePayment(
        intentResult.client_secret, paymentBlockId, isActive, intentResult.retryToken, resumeAuthentication
      )
    } catch (error) {
      if (!isActive()) return { success: false, stale: true }
      console.error('Payment processing error:', error)
      const errorMessage = error.message || 'Payment processing failed'
      if (paymentBlockId) form.errors.set(paymentBlockId, errorMessage)
      return { success: false, error: errorMessage }
    }
  }

  /**
   * Confirms a Stripe payment with given client secret.
   * This method is available for direct usage if needed.
   * @param {String} clientSecret - The client secret from a payment intent
   * @param {String} [paymentBlockId] - Optional ID of payment block for error display
   * @returns {Promise<Object>} The result of payment confirmation
   */
  const confirmStripePayment = async (clientSecret, paymentBlockId) => {
    if (!clientSecret) {
      console.error('Missing client secret for payment confirmation')
      return { success: false, error: 'Invalid payment data' }
    }

    return await _confirmStripePayment(clientSecret, paymentBlockId)
  }

  // Helper function to check if a value looks like a Stripe payment intent ID
  const isPaymentIntentId = (value) => {
    return typeof value === 'string' && value.startsWith('pi_')
  }

  const resetFailedPayment = (retry) => {
    const { field, intent, resume } = retry ?? {}
    if (!field || !isPaymentIntentId(intent) || form[field] !== intent) return

    const checkout = getRetry()
    if (resume && (checkout?.field !== field || checkout.intent !== intent || !checkout.token)) return
    if (checkout?.intent === intent) forgetReceipt(checkout.token)
    savedReceipt.value = null
    form.update(paymentFields(toValue(formConfig), field, null, null))
    // Persist the retry with the cleared field, never the declined intent as a payment.
    setRetry(resume ? { ...checkout, resume: true } : null)
    if (stripeElements.value?.state?.intentId === intent) {
      stripeElements.value.setIntentId(null)
    }
    return true
  }

  // Expose the main payment processing function
  return {
    bindPendingSubmission(service) { pendingSubmission = service },
    processPayment,
    resetFailedPayment,
    getRetryToken,
    hasCheckout,
    hasSignedCheckout,
    hasSignedReceipt,
    rememberReceipt,
    forgetReceipt,
    abandonCheckout,
    findReceipt,
    clearRetry,
    retainConfirmation,
    retireIntent(id, intent) {
      if (paymentIntent(toValue(formConfig), form, id) !== intent) return false
      if (getRetry()?.intent === intent) clearRetry()
      if (savedReceipt.value?.id === intent) savedReceipt.value = null
      if (stripeElements.value?.state.intentId === intent) stripeElements.value.resetStripeState()
      form.update(paymentFields(toValue(formConfig), id, null, null))
      return true
    },
    get isConfirming() { return !!confirmation.value },
    get receipt() { return savedReceipt.value },
    setReceipt,
    paymentAmountError,
    resetPayment: ({ detach = false } = {}) => {
      confirmation.value = null
      savedReceipt.value = null
      if (detach || stripeElements.value?.state.intentId) stripeElements.value?.resetStripeState()
      if (detach) stripeElements.value = null
    },
    getPaymentData,
    createPaymentIntent: _createPaymentIntent,
    confirmStripePayment
  }
}
