import { parentSubmissionPayload } from '../embedSubmissionEvent'
import { reactive, computed, ref, toValue, onBeforeUnmount, shallowRef, watch } from 'vue'
import { useForm } from '~/composables/useForm.js' // Assuming useForm handles vForm setup
import { FormMode, createFormModeStrategy } from '../FormModeStrategy'
import { useFormStructure } from './useFormStructure'
import { useFocusedStructure } from './useFocusedStructure'
import { useFormInitialization } from './useFormInitialization'
import { useFormValidation } from './useFormValidation'
import { useFormSubmission } from './useFormSubmission'
import { useFormPayment } from './useFormPayment'
import { useFormTimer } from './useFormTimer'
import { usePendingSubmission } from '~/lib/forms/composables/usePendingSubmission.js'
import { usePartialSubmission } from '~/composables/forms/usePartialSubmission.js'
import { useIsIframe } from '~/composables/useIsIframe'
import { useAmplitude } from '~/composables/useAmplitude'
import { useConfetti } from '~/composables/useConfetti'
import { useFieldState } from './useFieldState'
import { useComputedVariables } from '~/composables/forms/useComputedVariables'
import { useSubmissionAttribution } from './useSubmissionAttribution'
import { setServerTime, refreshCurrentTime } from '~/lib/forms/current-time.js'

/**
 * @fileoverview Main orchestrator composable for form operations.
 * Initializes and coordinates various form composables (Structure, Init, Validation, etc.)
 * based on the provided form configuration and mode.
 */
export function useFormManager(initialFormConfig, initialMode = FormMode.LIVE, options = {}) {
  // --- Reactive State ---
  const config = ref(initialFormConfig) // Use ref for potentially replaceable config
  const form = useForm() // Core vForm instance
  
  // Make mode reactive - accept either a ref or a static value
  const mode = options.mode && typeof options.mode === 'object' && 'value' in options.mode 
    ? options.mode 
    : ref(initialMode)
  
  const strategy = computed(() => createFormModeStrategy(mode.value)) // Strategy based on reactive mode
  
  // Use the passed darkMode ref if it's a ref, otherwise create a new ref
  const darkMode = options.darkMode && typeof options.darkMode === 'object' && 'value' in options.darkMode 
    ? options.darkMode 
    : ref(options.darkMode || false)

  const state = reactive({
    currentPage: 0,
    isSubmitted: false,
    isProcessing: false, // Unified flag for async ops
  })
  const pendingFileUploads = ref(0)
  const hasPendingFileUploads = computed(() => pendingFileUploads.value > 0)
  const beginFileUpload = () => {
    pendingFileUploads.value++
    return () => { pendingFileUploads.value-- }
  }

  // --- Initialize services that depend on config and form data ---
  // Create a reactive reference to the form data for dependent composables to watch
  const formDataRef = computed(() => form.data())
  const computedVariables = useComputedVariables(computed(() => config.value), formDataRef)
  const submissionAttribution = useSubmissionAttribution()

  // Centralized field state (single instance per manager)
  const fieldState = useFieldState(
    formDataRef,
    computed(() => config.value),
    computed(() => strategy.value),
    computed(() => computedVariables.values.value)
  )

  // Instantiate pending submission service (handles localStorage saving)
  const pendingSubmissionService = usePendingSubmission(config, formDataRef)
  
  // Instantiate partial submission service (handles server auto-sync)
  const partialSubmissionService = usePartialSubmission(
    config,
    formDataRef,
    pendingSubmissionService,
    submissionAttribution.attribution,
  )

  // --- Instantiate Other Composables (Services) ---
  const timer = useFormTimer(pendingSubmissionService)
  const initialization = useFormInitialization(config, form, pendingSubmissionService)
  // Structure adapter (hot-swappable)
  const structure = shallowRef(null)

  function buildStructureAdapter() {
    const forceClassic = !!strategy.value?.display?.forceClassicPresentation
    const style = forceClassic ? 'classic' : ((toValue(config)?.presentation_style) || 'classic')
    return style === 'focused'
      ? useFocusedStructure(config, state, form, fieldState)
      : useFormStructure(config, state, form, fieldState)
  }

  function replaceStructure() {
    structure.value = buildStructureAdapter()
    // Clamp current page to valid range for the new structure
    try {
      const totalPages = structure.value?.pageCount?.value ?? 1
      if (typeof totalPages === 'number' && totalPages >= 1) {
        if (state.currentPage >= totalPages) {
          state.currentPage = Math.max(0, totalPages - 1)
        } else if (state.currentPage < 0) {
          state.currentPage = 0
        }
      }
    } catch { /* no-op */ }
  }

  function restorePendingSubmission() {
    if (!initialization.restorePendingSubmission()) return false
    replaceStructure()
    return true
  }

  function startBackgroundSync() {
    pendingSubmissionService.resumeAutosave()
    if (import.meta.client && config.value.enable_partial_submissions && strategy.value.submission.enablePartialSubmissions) {
      partialSubmissionService.startSync()
    }
  }

  const validation = useFormValidation(config, form, state)
  const payment = useFormPayment(config, form, pendingSubmissionService)
  const submission = useFormSubmission(config, form, submissionAttribution.attribution)
  let formGeneration = 0
  let completedDraftHash = null

  const clearDraft = () => {
    formGeneration++
    pendingSubmissionService.pauseAutosave()
    pendingSubmissionService.clear()
    // The pending service already cleared our draft, which may be private to this tab.
    partialSubmissionService.clearSubmissionHash({ memoryOnly: true })
    payment.clearRetry()
  }

  /**
   * Updates the form configuration when the entire form reference changes.
   * @param {Object} newConfig - The new form configuration
   * @param {Object} options - Optional initialization options
   * @returns {Promise<void>}
   */
  const updateConfig = async (newConfig, options = {}) => {
    if (!newConfig) return

    // Update the config reference
    config.value = newConfig
    
    // Reset form state
    state.isSubmitted = false
    state.currentPage = 0
    
    // Reinitialize with new config
    return initialize(options)
  }

  /**
   * Initializes the form: loads data, resets state, starts timer.
   * @param {Object} options - Initialization options (passed to useFormInitialization).
   */
  const initialize = async (options = {}) => {
    formGeneration++
    completedDraftHash = null
    state.isProcessing = true
    state.isSubmitted = false
    state.currentPage = 0

    try {
      submissionAttribution.captureIframeAttribution(options.urlParams)
      const initializationPromise = initialization.initialize({ ...options })

      if (options.eagerStructure) {
        replaceStructure()
        timer.reset()
        timer.start()
      }

      await initializationPromise
      if (!options.eagerStructure) {
        timer.reset()
        timer.start()
      }
      replaceStructure()

      // Resume draft saving and partial sync only once the answers are ready.
      if (!options.deferBackgroundSync) startBackgroundSync()
    } finally {
      state.isProcessing = false
    }
  }

  // React to presentation_style changes
  watch(() => toValue(config)?.presentation_style, () => {
    replaceStructure()
  })

  /**
   * Navigates to the next page, handling validation and payment intent creation.
   */
  const nextPage = async () => {
    if (state.isProcessing || hasPendingFileUploads.value) {
      return false
    }

    // Check if we're already on the last page - if so, don't do anything (no validation, no advance)
    const isCurrentlyLastPage = structure.value.isLastPage.value
    if (isCurrentlyLastPage) {
      return false
    }

    // Derive fields and conditions up-front so we can decide if we need a loading state
    const currentPageFields = structure.value.getPageFields(state.currentPage)
    const paymentBlock = structure.value.currentPagePaymentBlock.value

    // Determine if this step requires validation via validation helper filtering
    const validatableFields = validation.filterValidatableFields(currentPageFields)
    const needsValidation = !!(strategy.value?.validation?.validateOnNextPage) && validatableFields.length > 0

    // If no validation and no payment work is needed, skip loading and just advance
    if (!needsValidation && !paymentBlock) {
      if (!isCurrentlyLastPage) {
        state.currentPage++
      }
      return true
    }

    state.isProcessing = true

    try {
      // 1. Validate current page if needed
      if (needsValidation) {
        await validation.validateCurrentPage(currentPageFields, strategy.value)
      }

      // 2. Process payment (Create Payment Intent if applicable)
      if (paymentBlock) {
        // In editor/test mode (not LIVE), skip payment validation
        const isPaymentRequired = mode.value === FormMode.LIVE ? !!paymentBlock.required : false
        
        // Pass required refs if Stripe needs them now (unlikely for just intent creation)
        const paymentResult = await payment.processPayment(paymentBlock, isPaymentRequired)
        if (!paymentResult.success) {
          throw paymentResult.error || new Error('Payment intent creation failed')
        }
      }

      // 3. Move to the next page if not the last
      if (!isCurrentlyLastPage) {
        state.currentPage++
      }
      state.isProcessing = false
      return true

    } catch (error) {
      console.error('[useFormManager] nextPage: Error occurred', error)
      // Use validation composable's failure handler
      validation.onValidationFailure({
        fieldGroups: structure.value.fieldGroups.value, // Pass reactive groups
        setPageIndexCallback: (index) => { state.currentPage = index },
        timerService: timer // Pass the timer composable instance
      })
      state.isProcessing = false
      return false
    }
  }

  /** Navigates to the previous page */
  const previousPage = () => {
    if (state.currentPage > 0 && !state.isProcessing && !hasPendingFileUploads.value) {
      state.currentPage--
    }
  }

  const finishSubmission = (submissionResult, eventSubmissionData, completionTime, cloneDeep, clearVersionedDraft = true) => {
    state.isSubmitted = true
    state.isProcessing = false

    if (import.meta.client && toValue(config).confetti_on_submission) {
      useConfetti().play()
    }

    if (clearVersionedDraft) clearDraft()
    else pendingSubmissionService.pauseAutosave()

    if (import.meta.client && strategy.value?.validation?.performActualSubmission !== false) {
      const amplitude = useAmplitude()
      amplitude.logEvent('form_submission', {
        workspace_id: toValue(config).workspace_id,
        form_id: toValue(config).id
      })
    }

    const redirectUrl = submissionResult?.redirect
      && typeof submissionResult.redirect_url === 'string'
      && /^https?:\/\//i.test(submissionResult.redirect_url)
      ? submissionResult.redirect_url
      : null

    if (import.meta.client) {
      const isIframe = useIsIframe()
      const formConfig = toValue(config)
      const payload = cloneDeep({
        type: 'form-submitted',
        form: {
          slug: formConfig.slug,
          id: formConfig.id,
          redirect_target_url: redirectUrl
        },
        submission_data: eventSubmissionData,
        completion_time: completionTime,
        ...(Object.keys(submissionAttribution.attribution.value).length > 0
          ? { meta: { attribution: submissionAttribution.attribution.value } }
          : {}),
      })

      // Send message to parent if in iframe
      if (isIframe) {
        window.parent.postMessage(parentSubmissionPayload(payload, formConfig.share_submission_data_with_parent), '*')
      }
      // Also send to current window for potential internal listeners
      window.postMessage(payload, window.location.origin)
    }

    if (import.meta.client && redirectUrl) {
      window.location.href = redirectUrl
    }

    return submissionResult
  }

  const recoverRecordedSubmission = async (allowPreviousVersion = false) => {
    const generation = formGeneration
    const recorded = await payment.findReceipt(allowPreviousVersion)
    if (!recorded || state.isSubmitted) return null

    const { default: cloneDeep } = await import('clone-deep')
    if (generation !== formGeneration || state.isSubmitted) return null
    partialSubmissionService.stopSync({ skipFinalSync: true })
    payment.forgetReceipt(recorded.token)
    return finishSubmission(
      { type: 'success', ...recorded.result }, {}, recorded.result.completion_time, cloneDeep, recorded.clearVersionedDraft
    )
  }

  const recoverPendingSubmission = async () => {
    if (state.isProcessing || state.isSubmitted || !payment.hasSignedReceipt()) return null

    const generation = formGeneration
    state.isProcessing = true
    try {
      return await recoverRecordedSubmission(true)
    } finally {
      if (generation === formGeneration) state.isProcessing = false
    }
  }

  /**
   * Attempts the final form submission.
   * Handles timer stop, final validation, captcha, and submission call.
   * @param {Object} submitOptions - Optional extra data for submission.
   * @returns {Promise<Object>} Result from submission composable.
   */
  const submit = async (submitOptions = {}) => {
    if (state.isProcessing || hasPendingFileUploads.value) {
        return Promise.reject('Processing')
    }
    state.isProcessing = true
    const generation = formGeneration
    let submissionHash = null
    let submissionAttempted = false

    try {
      // Capture submission hash BEFORE stopSync: stopSync clears the in-memory hash map.
      // When auto_save is off, the hash is only in memory (not localStorage), so reading
      // after stopSync would lose it and the server would create a new completed row
      // instead of upgrading the partial submission.
      if (!import.meta.server && toValue(config).enable_partial_submissions && strategy.value.submission.enablePartialSubmissions) {
        submissionHash = partialSubmissionService.getSubmissionHash()
        // Only a second submit in this session may detach the completed draft.
        if (completedDraftHash && completedDraftHash === (submissionHash || form.submission_hash)
          && !submitOptions.submissionId && !payment.hasCheckout()) {
          partialSubmissionService.clearSubmissionHash()
          if (form.submission_hash) form.update({ submission_hash: null })
          submissionHash = null
          completedDraftHash = null
        }
      }

      // Stop partial submission sync during submission if enabled
      // Use skipFinalSync: true to prevent a race condition where the partial submission
      // (with is_partial: true) arrives at the server after the final submission,
      // overwriting the 'completed' status back to 'partial'
      if (!import.meta.server && toValue(config).enable_partial_submissions && strategy.value.submission.enablePartialSubmissions) {
        partialSubmissionService.stopSync({ skipFinalSync: true })
      }
      
      // 1. Stop Timer & Get Time
      timer.stop()
      const completionTime = timer.getCompletionTime()

      // 2. Process payment if applicable
      const paymentBlock = structure.value.currentPagePaymentBlock.value
      if (paymentBlock) {
        
        // In editor/test mode (not LIVE), skip payment validation
        const isPaymentRequired = mode.value === FormMode.LIVE ? !!paymentBlock.required : false
        
        const paymentResult = await payment.processPayment(paymentBlock, isPaymentRequired)
        
        if (!paymentResult.success) {
          // If payment was skipped because it's not required, we continue
          if (!paymentResult.skipped) {
            // Payment error - don't proceed with submission
            state.isProcessing = false
            throw new Error(paymentResult.error || 'Payment failed')
          }
        }
      }

      const { default: cloneDeep } = await import('clone-deep')
      if (generation !== formGeneration) return null
      const eventSubmissionData = cloneDeep(form.data())

      // 3. Perform Submission (using submission composable)
      submissionAttempted = strategy.value.validation.performActualSubmission !== false
      const paymentRetryToken = payment.getRetryToken()
      if (submissionAttempted && !submitOptions.submissionId) payment.rememberReceipt()
      const submissionResult = await submission.submit({
        formModeStrategy: strategy.value,
        completionTime: completionTime,
        submissionHash: submissionHash,
        ...submitOptions,
        paymentRetryToken
      })

      if (paymentRetryToken && submissionAttempted && !submitOptions.submissionId && generation === formGeneration) {
        payment.forgetReceipt(paymentRetryToken)
      }
      return generation === formGeneration
        ? finishSubmission(submissionResult, eventSubmissionData, completionTime, cloneDeep)
        : submissionResult

    } catch (error) {
      if (generation !== formGeneration) throw error
      if (submissionAttempted && !submitOptions.submissionId) {
        const recovered = await recoverRecordedSubmission()
        if (recovered) return recovered
        if (generation !== formGeneration) throw error
      }

      payment.resetFailedPayment(error?.data?.payment_retry)

      if (!import.meta.server && toValue(config).enable_partial_submissions && strategy.value.submission.enablePartialSubmissions) {
        const draftCompleted = error?.status === 409 && error.data?.code === 'draft_completed'
        const draftHash = submissionHash || form.submission_hash
        const currentHash = partialSubmissionService.getSubmissionHash()
        const canRetry = draftCompleted && draftHash && !submitOptions.submissionId && !payment.hasCheckout()
        const preserved = canRetry && pendingSubmissionService.preserveCompletedDraft(draftHash)
        if (canRetry && (preserved || !currentHash || currentHash === draftHash)) {
          // Keep the hash across reloads so auto-submit cannot duplicate the response.
          completedDraftHash = draftHash
          if (!preserved && !currentHash) partialSubmissionService.setSubmissionHash(draftHash)
          error.message = 'This draft was already submitted. Your changes are still here. Submit again to send your changes.'
        } else {
          if (submissionHash && !currentHash) partialSubmissionService.setSubmissionHash(submissionHash)
          partialSubmissionService.startSync()
        }
      }

      // Handle validation or submission errors using validation composable's handler
      validation.onValidationFailure({
        fieldGroups: structure.value.fieldGroups.value,
        setPageIndexCallback: (index) => { state.currentPage = index },
        timerService: timer
      })
      state.isProcessing = false 
      throw error
    }
  }
  
  const canReset = () => !state.isProcessing && !hasPendingFileUploads.value
    && (state.isSubmitted || !payment.hasCheckout())

  const resetWhenSafe = (reset) => {
    if (canReset()) {
      pendingSubmissionService.setPaymentReceipt(null)
      return reset()
    }
    if (state.isProcessing || hasPendingFileUploads.value || !payment.hasSignedCheckout()) return false

    state.isProcessing = true
    return payment.abandonCheckout().then(async (released) => {
      state.isProcessing = false
      if (!released) return false
      await reset()
      return true
    }, (error) => {
      state.isProcessing = false
      throw error
    })
  }

  const clearAll = () => resetWhenSafe(() => {
    form.reset()
    return true
  })

  /** Resets the form to its initial state for refilling with optional URL parameters. */
  const restart = (options = {}) => resetWhenSafe(() => {
    state.isSubmitted = false
    state.currentPage = 0
    timer.reset() // Reset timer via composable
    timer.start() // Restart timer

    partialSubmissionService.stopSync({ skipFinalSync: true })
    clearDraft()

    // Use resetAndFill with empty object to properly clear originalData and all fields
    form.resetAndFill({})
    
    // Reinitialize the form to reapply URL parameters and default values
    return initialize({
      urlParams: options.urlParams,
      submissionId: options.submissionId, // Explicitly pass submissionId (usually null)
      skipPendingSubmission: true, // Don't reload from localStorage on restart
      skipUrlParams: options.skipUrlParams // Pass through the skipUrlParams option
    })
  })
  
  if (import.meta.client) {
    // Logic can depend on the current time: decide it again every 30 seconds, by the server's clock
    if (toValue(config)?.server_time) setServerTime(toValue(config).server_time)
    const currentTimeRefresh = setInterval(refreshCurrentTime, 30000)

    // Clean up when component using the manager is unmounted
    onBeforeUnmount(() => {
      clearInterval(currentTimeRefresh)
      formGeneration++
      if (toValue(config).enable_partial_submissions && strategy.value.submission.enablePartialSubmissions) {
        partialSubmissionService.stopSync()
      }
    })
  }

  // --- Exposed API --- 
  return {
    // Reactive State & Config
    state,          // Core state (currentPage, isProcessing, isSubmitted)
    hasPendingFileUploads,
    beginFileUpload,
    config,         // Form configuration (ref)
    form,           // The vForm instance (from useForm)
    strategy,       // Current mode strategy (computed)
    pendingSubmission: pendingSubmissionService, // Expose pendingSubmission service
    partialSubmission: partialSubmissionService, // Expose partialSubmission service with debounced sync
    attribution: submissionAttribution.attribution,
    mergeParentAttribution: submissionAttribution.mergeParentAttribution,

    // UI-related properties
    darkMode,       // Dark mode setting
    setDarkMode: (isDark) => { darkMode.value = isDark }, // Method to update dark mode
    mode,           // Form mode setting (ref)
    setMode: (newMode) => { mode.value = newMode }, // Method to update form mode

    // Composables (Expose if direct access needed, often not necessary)
    structure,
    fieldState,     // Expose centralized field state service
    computedValues: computed(() => computedVariables.values.value),
    payment,        // Expose payment service

    // Core Methods
    initialize,
    restorePendingSubmission,
    startBackgroundSync,
    updateConfig,   // New method to update form config
    nextPage,
    previousPage,
    submit,
    recoverPendingSubmission,
    canReset,
    clearAll,
    restart,

    // Convenience Computed Getters for vForm state
    data: computed(() => form.data()),
    errors: computed(() => form.errors),
    isDirty: computed(() => form.isDirty),
    busy: computed(() => form.busy), // Or potentially combine with state.isProcessing
  }
} 
