import { toValue, ref } from 'vue'
import { createStripeElements } from '~/composables/components/stripe/useStripeElements'
import { formsApi } from '~/api'
// Assume Stripe is loaded globally or via another mechanism if needed client-side
// For server-side/Nuxt API routes, import Stripe library properly.

/**
 * @fileoverview Composable for handling payment processing, currently focused on Stripe.
 */
export function useFormPayment(formConfig, form, pendingSubmission = null) {
  const stripeElements = ref(null)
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
    const savedReceipt = pendingSubmission?.getPaymentReceipt()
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
      form.update({ [checkout.field]: null, stripe_payment_intent_id: null, payment_status: null })
    }
    forgetReceipt(checkout.token)
    clearRetry()
    return true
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
          if (changed) {
            if (paymentBlock.id && isPaymentIntentId(form[paymentBlock.id])) {
              form.update({ [paymentBlock.id]: null, stripe_payment_intent_id: null, payment_status: null })
            }
            clearRetry()
          }
        }
      }
      
      return {
        stripeElements: stripeElements.value,
        oauthProviderId: accountId
      }
    }
    return null
  }

  const capturePaymentContext = () => ({
    stripe: stripeElements.value?.state?.stripe,
    card: stripeElements.value?.state?.card,
    accountId: stripeElements.value?.state?.stripeAccountId,
    slug: toValue(formConfig)?.slug,
  })

  const isPaymentContextCurrent = (context) => {
    const current = capturePaymentContext()
    return Object.keys(context).every(key => context[key] === current[key])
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

  const recordPayment = (field, intent, status, token) => {
    setRetry(token ? { field, intent, token, resume: true } : null)
    form.update({
      ...(field ? { [field]: intent } : {}),
      stripe_payment_intent_id: intent,
      payment_status: status,
    })
    stripeElements.value?.setIntentId(intent)
  }

  /**
   * Confirms the Stripe payment on the client-side using Stripe.js.
   * @param {String} clientSecret - The Stripe client secret.
   * @param {String} paymentBlockId - The ID of the payment block for setting errors.
   * @returns {Promise<Object>} The result of the payment confirmation.
   */
  const _confirmStripePayment = async (clientSecret, paymentBlockId, retryToken = null, resumeAuthentication = false) => {
    if (!import.meta.client) {
      return { success: false, error: 'Client-side only operation' }
    }
    
    if (!stripeElements.value || !stripeElements.value.state) {
      return { success: false, error: 'Stripe elements not initialized' }
    }
    
    const state = stripeElements.value.state
    const { stripe, card } = state
    const context = capturePaymentContext()
    
    if (!stripe || (!resumeAuthentication && !card)) {
      const error = 'Stripe or card element not available'
      if (paymentBlockId) form.errors.set(paymentBlockId, error)
      return { success: false, error }
    }
    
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
      if (!isPaymentContextCurrent(context)) return changedPaymentResult(paymentBlockId)
      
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
        if (status === 'succeeded' || status === 'processing') {
          recordPayment(paymentBlockId, intentId, status, retryToken)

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
   * @returns {Promise<Object>} The result of the payment processing
   */
  const processPayment = async (paymentBlock, isRequired = true) => {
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
      const context = capturePaymentContext()
      const intentResult = await _createPaymentIntent(paymentBlockId)
      if (!isPaymentContextCurrent(context)) return changedPaymentResult(paymentBlockId)

      if (intentResult.status === 'succeeded' || intentResult.status === 'processing') {
        recordPayment(paymentBlockId, intentResult.intentId, intentResult.status, intentResult.retryToken)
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

      // Step 2: Confirm payment with Stripe
      const confirmResult = await _confirmStripePayment(intentResult.client_secret, paymentBlockId, intentResult.retryToken, resumeAuthentication)
      
      // Return the result from confirmation
      return confirmResult
      
    } catch (error) {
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
    setRetry(resume ? { ...checkout, resume: true } : null)
    form.update({ [field]: null, stripe_payment_intent_id: null, payment_status: null })
    if (stripeElements.value?.state?.intentId === intent) {
      stripeElements.value.setIntentId(null)
    }
  }

  // Expose the main payment processing function
  return {
    processPayment,
    getPaymentData,
    createPaymentIntent: _createPaymentIntent,
    confirmStripePayment,
    resetFailedPayment,
    getRetryToken,
    hasCheckout,
    hasSignedCheckout,
    hasSignedReceipt,
    rememberReceipt,
    forgetReceipt,
    abandonCheckout,
    findReceipt,
    clearRetry
  }
}
