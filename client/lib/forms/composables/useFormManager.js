import { parentSubmissionPayload, postSubmissionMessage } from '../embedSubmissionEvent'
import { reactive, computed, ref, toValue, getCurrentScope, onScopeDispose, shallowRef, watch } from 'vue'
import cloneDeep from 'clone-deep'
import { useForm } from '~/composables/useForm.js' // Assuming useForm handles vForm setup
import { FormMode, createFormModeStrategy } from '../FormModeStrategy'
import { useFormStructure } from './useFormStructure'
import { useFocusedStructure } from './useFocusedStructure'
import { useFormInitialization } from './useFormInitialization'
import { useFormValidation } from './useFormValidation'
import { useFormSubmission } from './useFormSubmission'
import { paymentFields, paymentIntent } from '../paymentDraft'
import { useFormPayment } from './useFormPayment'
import { usePaymentRecovery, wasPaymentSubmitted } from './usePaymentRecovery'
import { useFormTimer } from './useFormTimer'
import { usePendingSubmission } from '~/lib/forms/composables/usePendingSubmission.js'
import { usePartialSubmission } from '~/composables/forms/usePartialSubmission.js'
import { useIsIframe } from '~/composables/useIsIframe'
import { useAmplitude } from '~/composables/useAmplitude'
import { useConfetti } from '~/composables/useConfetti'
import { useFieldState } from './useFieldState'
import { useComputedVariables } from '~/composables/forms/useComputedVariables'
import { useSubmissionAttribution } from './useSubmissionAttribution'

/**
 * @fileoverview Main orchestrator composable for form operations.
 * Initializes and coordinates various form composables (Structure, Init, Validation, etc.)
 * based on the provided form configuration and mode.
 */
export function useFormManager(initialFormConfig, initialMode = FormMode.LIVE, options = {}) {
  // --- Reactive State ---
  const scope = getCurrentScope()
  const { onRestart, onRecoveredSubmission } = options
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

  const payment = useFormPayment(config, form)
  const processing = ref(false)
  const state = reactive({
    sessionId: 0,
    editLoadFailed: false,
    paymentRecovery: null,
    currentPage: 0,
    isSubmitted: false,
    isProcessing: computed({
      get: () => processing.value || payment.isConfirming,
      set: value => { processing.value = value },
    }),
  })
  // The SDK can restart without changing the form config or the vForm instance.
  function invalidateSession() {
    stopWaitingForPayment()
    state.sessionId++
    form.busy = false
  }
  if (scope) onScopeDispose(invalidateSession)

  function currentSession() {
    const sessionId = state.sessionId
    const formConfig = config.value
    return () => state.sessionId === sessionId && config.value === formConfig && scope?.active !== false
  }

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

  const pendingSubmissionService = usePendingSubmission(config, formDataRef, payment, (answers, receipt, fingerprint) => {
    if (mode.value === FormMode.LIVE) return recovery.backupDraft(answers, receipt, fingerprint)
  })

  payment.bindPendingSubmission?.(pendingSubmissionService)

  // Instantiate partial submission service (handles server auto-sync)
  const partialSubmissionService = usePartialSubmission(
    config,
    formDataRef,
    pendingSubmissionService,
    submissionAttribution.attribution,
    preparePaymentRecovery,
  )

  // --- Instantiate Other Composables (Services) ---
  const recovery = usePaymentRecovery(config, pendingSubmissionService.formPendingSubmissionKey)
  // The recovery prompt closes on resume, but the original POST is still unresolved.
  let unresolvedIntent = null
  const timer = useFormTimer(pendingSubmissionService)
  const initialization = useFormInitialization(config, form, pendingSubmissionService, payment)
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

  // A sibling's final POST may resolve after our partial response. Wait
  // for evidence that it used this payment before releasing the recovery.
  let closedPayment
  function stopWaitingForPayment() {
    if (!closedPayment) return
    closedPayment.stop()
    window.removeEventListener('storage', reconcileClosedPayment)
    closedPayment = null
  }

  function reconcileClosedPayment() {
    if (!closedPayment || !unresolvedIntent || state.isProcessing || state.isSubmitted) return false
    const { intent, syncedAnswers } = closedPayment
    return releaseConsumedPayment(intent, syncedAnswers)
  }

  function releaseConsumedPayment(intent, syncedAnswers, draftHash) {
    if (!recovery.completedInSibling(intent) && !wasPaymentSubmitted(config.value.form_pending_submission_key, intent)) return false
    const block = config.value.properties.find(field => field.type === 'payment')
    // A detached partial may already have cleared this exact intent.
    if (!block || (form[block.id] && !payment.retireIntent(block.id, intent))) return false
    stopWaitingForPayment()
    recovery.read() // Drop this tab's consumed receipt.
    const draft = pendingSubmissionService.currentDraft
    if (draft && syncedAnswers) draft.completedAnswers = { ...syncedAnswers, ...paymentFields(config.value, block.id, null, null) }
    releaseRecovery()
    // A first save can return a draft independent of the sibling's completed
    // one. Keep it for edits without resending unchanged data.
    if (draftHash && !wasPaymentSubmitted(config.value.form_pending_submission_key, intent, draftHash)) {
      partialSubmissionService.setSubmissionHash(draftHash)
    }
    timer.start()
    pendingSubmissionService.saveDraft()
    return true
  }

  function preparePaymentRecovery(answers, detached = false, syncedAnswers) {
    if (mode.value !== FormMode.LIVE) return
    const preserve = recovery.prepareClosedDraft(answers, payment.receipt, detached)
    if (preserve && !detached) {
      unresolvedIntent = payment.receipt.id
      stopWaitingForPayment()
      const stop = watch(formDataRef, reconcileClosedPayment, { deep: true })
      closedPayment = { intent: payment.receipt.id, syncedAnswers, stop }
      window.addEventListener('storage', reconcileClosedPayment)
      pendingSubmissionService.pauseAutosave()
    }
    return preserve
  }

  function restorePendingSubmission() {
    if (state.isSubmitted || unresolvedIntent || !initialization.restorePendingSubmission()) return false
    replaceStructure()
    return true
  }

  function releaseRecovery() {
    recovery.beginSession(false)
    unresolvedIntent = null
    state.paymentRecovery = null
    startBackgroundSync()
  }

  function resumePayment() {
    if (state.paymentRecovery !== 'available') return
    const record = recovery.read({ allowSnapshot: true })
    if (!record) return releaseRecovery()
    if (record.pending) return
    // Keep an uncertain submission out of autosave and partial sync. Only a
    // deliberate retry may send it, and never with the retired draft hash.
    // A receipt alone must not replace initialized defaults such as a hidden total.
    initialization.resetAndFill(record.receiptOnly ? { ...form.data(), ...record.data } : record.data)
    payment.setReceipt(record.intent, record.receipt)
    replaceStructure()
    state.paymentRecovery = null
  }

  function partialSyncEnabled() {
    return import.meta.client && config.value?.enable_partial_submissions && strategy.value.submission.enablePartialSubmissions
  }

  function startBackgroundSync() {
    if (!config.value || state.editLoadFailed || unresolvedIntent || state.isSubmitted || scope?.active === false) return
    pendingSubmissionService.resumeAutosave()
    if (partialSyncEnabled()) {
      partialSubmissionService.startSync({ newSession: true })
    }
  }

  const validation = useFormValidation(config, form, state)
  const submission = useFormSubmission(config, form, submissionAttribution.attribution)

  /**
   * Updates the form configuration when the entire form reference changes.
   * @param {Object} newConfig - The new form configuration
   * @param {Object} options - Optional initialization options
   * @returns {Promise<void>}
   */
  const updateConfig = async (newConfig, options = {}) => {
    if (!newConfig) return

    const changedForm = config.value?.id !== newConfig.id || config.value?.slug !== newConfig.slug
    if (changedForm || !newConfig.enable_partial_submissions || options.deferBackgroundSync) {
      // Flush against the old slug and draft key before replacing either.
      partialSubmissionService.stopSync({ skipFinalSync: !changedForm })
    }
    if (changedForm) {
      pendingSubmissionService.flushAutosave()
      payment.resetPayment({ detach: true })
      form.resetAndFill({})
    }

    // Update the config reference
    config.value = newConfig

    // Reinitialize with new config
    return initialize(options)
  }

  /**
   * Initializes the form: loads data, resets state, starts timer.
   * @param {Object} options - Initialization options (passed to useFormInitialization).
   */
  const initialize = async (options = {}) => {
    const formConfig = config.value
    if (!formConfig || scope?.active === false) return
    // A resumed intent also lives in the form's reset data. Only a current
    // recovery record can restore it after another frame may have submitted.
    if ((state.isSubmitted || unresolvedIntent) && paymentIntent(formConfig, form)) {
      payment.resetPayment()
      form.resetAndFill({})
    }
    invalidateSession()
    const isActive = currentSession()
    state.isProcessing = true
    state.isSubmitted = false

    try {
      if (toValue(options.submissionId)) {
        partialSubmissionService.stopSync({ skipFinalSync: true })
        pendingSubmissionService.pauseAutosave()
      }
      const fresh = options.skipPendingSubmission && !options.deferBackgroundSync
      const record = recovery.beginSession(mode.value === FormMode.LIVE && !toValue(options.submissionId) && !fresh)
      unresolvedIntent = record?.intent ?? null
      // A page payment can still be waiting for the trailing autosave.
      if (payment.receipt && !record && !options.skipPendingSubmission) pendingSubmissionService.flushAutosave()
      const previousDraft = pendingSubmissionService.currentDraft
      // A paid retry must not adopt a newer draft or hash written by another tab.
      pendingSubmissionService.beginSession(!!record || fresh, record)
      // With both storage features off, the live form is the only draft.
      const sameDraft = previousDraft === pendingSubmissionService.currentDraft &&
        !record && !options.skipPendingSubmission && !toValue(options.submissionId)
      payment.retainConfirmation(sameDraft ? isActive : null)
      // Moving away would unmount the card while Stripe is confirming it.
      if (!payment.isConfirming) state.currentPage = 0
      let paidDraft
      if (previousDraft && previousDraft !== pendingSubmissionService.currentDraft) {
        // Invalidate the old request before initialization can yield to its response.
        partialSubmissionService.stopSync({ skipFinalSync: true })
      } else if (sameDraft && (payment.isConfirming || (payment.receipt && payment.receipt.id === paymentIntent(formConfig, form)))) {
        // Preserve the answers used to charge the card, including edits that
        // have not reached storage or only exist in memory.
        paidDraft = pendingSubmissionService.snapshotDraft(form.data())
      }
      state.paymentRecovery = null
      if (record) {
        partialSubmissionService.stopSync({ skipFinalSync: true })
        pendingSubmissionService.pauseAutosave()
        form.resetAndFill({})
        state.paymentRecovery = record.pending ? 'waiting' : 'available'
        record.pending?.then(({ saved, submissionId, pdfDownloadUrl, unavailable, answers }) => {
          if (!isActive()) return
          if (unavailable || (!saved && !recovery.read({ allowSnapshot: true }))) return releaseRecovery()
          unresolvedIntent = saved ? null : record.intent
          state.paymentRecovery = saved ? null : 'available'
          state.isSubmitted = saved
          // Only restore the confirmation UI. The original submit owns notifications.
          // An empty object resolves mention fallbacks without exposing another widget's answers.
          if (saved) onRecoveredSubmission?.(submissionId, pdfDownloadUrl, formConfig.auto_save && answers ? answers : {})
        })
        options = { ...options, skipPendingSubmission: true }
      }
      submissionAttribution.captureIframeAttribution(options.urlParams)
      const initializationPromise = initialization.initialize({ ...options }, isActive, paidDraft)

      if (options.eagerStructure) {
        replaceStructure()
        timer.reset()
        timer.start()
      }

      const initialized = await initializationPromise
      if (!isActive()) return
      state.editLoadFailed = initialized === false
      if (state.editLoadFailed) return
      if (!options.eagerStructure) {
        timer.reset()
        timer.start()
      }
      replaceStructure()

      // Resume draft saving and partial sync only once the answers are ready.
      if (!options.deferBackgroundSync) startBackgroundSync()
    } catch (error) {
      if (isActive() && toValue(options.submissionId)) state.editLoadFailed = true
      throw error
    } finally {
      if (isActive()) state.isProcessing = false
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
    if (state.editLoadFailed || state.paymentRecovery || state.isProcessing || hasPendingFileUploads.value) {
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

    const isActive = currentSession()
    state.isProcessing = true

    try {
      // 1. Validate current page if needed
      if (needsValidation) {
        await validation.validateCurrentPage(currentPageFields, strategy.value, isActive)
        if (!isActive()) return false
      }

      // 2. Process payment (Create Payment Intent if applicable)
      if (paymentBlock) {
        // In editor/test mode (not LIVE), skip payment validation
        const isPaymentRequired = mode.value === FormMode.LIVE ? !!paymentBlock.required : false

        // A confirmed amount may depend on an answer the respondent can only fix later.
        const isLaterField = id => structure.value.fieldGroups.value
          .some((group, index) => index > state.currentPage && group.some(field => field.id === id))
        const paymentResult = await payment.processPayment(paymentBlock, isPaymentRequired, isActive, isLaterField)
        if (!isActive()) return false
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
      if (!isActive()) return false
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

  const recoverRecordedSubmission = async (allowPreviousVersion = false) => {
    const isActive = currentSession()
    const recorded = await payment.findReceipt(allowPreviousVersion)
    if (!recorded || !isActive() || state.isSubmitted) return null
    partialSubmissionService.stopSync({ skipFinalSync: true })
    pendingSubmissionService.pauseAutosave()
    payment.forgetReceipt(recorded.token)
    if (recorded.clearVersionedDraft) {
      recovery.discardSession()
      pendingSubmissionService.clear()
      payment.clearRetry()
    }
    return finishSubmission(
      { type: 'success', ...recorded.result }, {}, recorded.result.completion_time, config.value
    )
  }

  const recoverPendingSubmission = async () => {
    if (state.isProcessing || state.isSubmitted || !payment.hasSignedReceipt()) return null

    const isActive = currentSession()
    state.isProcessing = true
    try {
      return await recoverRecordedSubmission(true)
    } finally {
      if (isActive()) state.isProcessing = false
    }
  }

  /**
   * Attempts the final form submission.
   * Handles timer stop, final validation, captcha, and submission call.
   * @param {Object} submitOptions - Optional extra data for submission.
   * @returns {Promise<Object>} Result from submission composable.
   */
  const submit = async (submitOptions = {}) => {
    if (state.editLoadFailed || state.paymentRecovery || state.isProcessing || hasPendingFileUploads.value) {
      return Promise.reject('Processing')
    }
    const paidEditId = pendingSubmissionService.paidEditId
    if (paidEditId) {
      // The SDK may submit without passing the edit link again.
      if (submitOptions.submissionId && submitOptions.submissionId !== paidEditId) throw new Error('Payment already submitted')
      submitOptions = { ...submitOptions, submissionId: paidEditId }
    }
    const initialIntent = paymentIntent(config.value, form)
    if ((state.isSubmitted && initialIntent) || reconcileClosedPayment()) {
      throw new Error('Payment already submitted')
    }
    if (pendingSubmissionService.reconcileRetiredDraft() || recovery.completedInSibling(initialIntent)) {
      // A sibling may have resumed our rejected POST without our draft hash.
      // Release only that payment and keep an independent partial editable.
      if (unresolvedIntent === initialIntent) {
        releaseConsumedPayment(initialIntent, null, partialSubmissionService.getSubmissionHash())
      }
      throw new Error('Payment already submitted')
    }
    const formConfig = config.value
    if (!formConfig) throw new Error('Form is unavailable')
    const isActive = currentSession()
    if (!isActive()) throw new Error('Form is no longer active')
    state.isProcessing = true
    let submissionHash = null
    let submissionResult
    let eventSubmissionData
    let paymentAttempt
    let pendingPaymentAnswers
    let posted = false
    let saved = false
    let finishDraft
    let rejectedAnswers
    let completionTime

    try {
      // Capture the memory-only hash before stopping. A first partial save may
      // still be creating the record we need to complete.
      let pendingSave
      if (partialSyncEnabled()) {
        submissionHash = partialSubmissionService.getSubmissionHash()
        pendingSave = partialSubmissionService.stopSync({ forSubmit: true })
      }

      // 1. Stop Timer & Get Time
      timer.stop()
      completionTime = timer.getCompletionTime()

      const canRecover = mode.value === FormMode.LIVE && !submitOptions.submissionId
      // A previous page may already have charged the card. Even an autosaved
      // draft is tied to a widget token that can rotate during this wait.
      // The form can disappear before this partial save tells us if another
      // tab completed the paid draft. Keep retries private during that wait.
      if (pendingSave && partialSubmissionService.hasSyncedPayment()) {
        pendingPaymentAnswers = partialSubmissionService.syncedAnswers
      }
      const checkingPaidDraft = submissionHash && pendingPaymentAnswers
      if (canRecover && (pendingSave || !formConfig.auto_save) && initialIntent) {
        paymentAttempt = recovery.remember(form.data(), payment.receipt, unresolvedIntent === initialIntent, {
          closedDraft: !!checkingPaidDraft,
        })
        if (paymentAttempt) {
          unresolvedIntent = initialIntent
          // A paid attempt now belongs to this tab. Retire only our own local
          // copy before a remount can adopt the same payment as a new draft.
          pendingSubmissionService.pauseAutosave()
          pendingSubmissionService.clear({ keepCheckout: true })
        }
      }

      if (pendingSave) {
        const response = await pendingSave
        if (checkingPaidDraft && paymentAttempt) {
          paymentAttempt.closedDraft = !!response?.already_completed && response.submission_hash === submissionHash
        }
        submissionHash = response?.already_completed ? null : response?.submission_hash || submissionHash
        if (!isActive()) throw new Error('Form is no longer active')
      }

      if (paymentAttempt && (recovery.completedInSibling(initialIntent) || wasPaymentSubmitted(formConfig.form_pending_submission_key, initialIntent))) {
        throw new Error('Payment already submitted')
      }

      // 2. Process payment if applicable
      const paymentBlock = structure.value.currentPagePaymentBlock.value
      if (paymentBlock) {

        // In editor/test mode (not LIVE), skip payment validation
        const isPaymentRequired = mode.value === FormMode.LIVE ? !!paymentBlock.required : false

        const paymentResult = await payment.processPayment(paymentBlock, isPaymentRequired, isActive)

        if (!isActive()) throw new Error('Form is no longer active')
        if (!paymentResult.success) {
          // If payment was skipped because it's not required, we continue
          if (!paymentResult.skipped) {
            // Payment error - don't proceed with submission
            state.isProcessing = false
            throw new Error(paymentResult.error || 'Payment failed')
          }
        }
      } else if (payment.receipt) {
        // A later answer can change an earlier page's total. Only verify it here.
        const earlierBlock = formConfig.properties?.find(field => field?.type === 'payment')
        const error = earlierBlock && payment.paymentAmountError(earlierBlock)
        if (error) throw new Error(error)
      }

      // Retire both answers and hash before dispatch. A remount can happen
      // before the server replies, even when partial submissions are disabled.
      pendingSubmissionService.pauseAutosave()
      const alreadyCompleted = partialSyncEnabled() && partialSubmissionService.hasCompletedAnswers()
      let answers = form.data()
      if (canRecover) {
        const intent = paymentIntent(formConfig, answers)
        paymentAttempt ??= recovery.remember(answers, payment.receipt, unresolvedIntent === intent)
        if (paymentAttempt) unresolvedIntent = intent
        if (paymentAttempt?.ready) {
          // A remount while queuing for a lock will adopt the receipt alone.
          // Retire this session's paid draft before it loses ownership.
          pendingSubmissionService.clear({ keepCheckout: true })
          await paymentAttempt.ready
          if (!isActive()) throw new Error('Form is no longer active')
          // The SDK may have edited the answers while another document held the lock.
          const block = formConfig.properties.find(field => field?.type === 'payment')
          const error = block && payment.paymentAmountError(block)
          if (error) throw new Error(error)
          answers = form.data()
        }
      }
      eventSubmissionData = cloneDeep(answers)
      // Recheck ownership under the lock before updating the snapshot or posting.
      paymentAttempt?.refresh(answers)
      finishDraft = pendingSubmissionService.clearForSubmit(submissionHash, alreadyCompleted)

      // 3. Perform Submission (using submission composable)
      const paymentRetryToken = payment.getRetryToken()
      if (paymentRetryToken && canRecover) payment.rememberReceipt()
      posted = true
      submissionResult = await submission.submit({
        formModeStrategy: strategy.value,
        completionTime,
        submissionHash,
        ...submitOptions,
        paymentRetryToken,
        isActive
      })
      saved = true
      if (paymentRetryToken && canRecover && isActive()) {
        payment.forgetReceipt(paymentRetryToken)
        payment.clearRetry()
      }
    } catch (error) {
      if (posted && !submitOptions.submissionId && isActive() && payment.hasSignedCheckout()) {
        const recovered = await recoverRecordedSubmission()
        if (recovered) {
          saved = true
          submissionResult = recovered
          return recovered
        }
      }
      const declined = isActive() && error?.data?.payment_retry && payment.resetFailedPayment(error.data.payment_retry)
      if (declined) {
        unresolvedIntent = null
        if (paymentAttempt) paymentAttempt.declined = true
      }

      // A validation rejection is definitive. A network failure could still
      // have reached the server, so don't resurrect a detached or paid draft.
      const status = error?.response?.status ?? error?.statusCode ?? error?.status
      // An iframe can be replaced during the request. Keep the receipt
      // scoped to this tab instead of restoring it under the old token.
      if (!declined && status === 422 && !paymentAttempt?.embedded && !paymentAttempt?.closedDraft) {
        rejectedAnswers = eventSubmissionData
      }
      if (paymentAttempt && rejectedAnswers) paymentAttempt.rejected = true
      if (!isActive()) throw error

      // The paying tab can finish while this one waits for a partial save
      // or a lock. Its receipt is resolved even if our own POST never ran.
      if (!posted && paymentAttempt && releaseConsumedPayment(unresolvedIntent, pendingPaymentAnswers, submissionHash)) {
        state.isProcessing = false
        throw error
      }
      if (rejectedAnswers || !unresolvedIntent) {
        unresolvedIntent = null
        pendingSubmissionService.resumeAutosave()
        if (!partialSubmissionService.hasCompletedAnswers()) pendingSubmissionService.saveDraft()
        if (partialSyncEnabled()) {
          if (submissionHash) partialSubmissionService.setSubmissionHash(submissionHash)
          partialSubmissionService.startSync()
        }
      } else if (submissionHash && (!eventSubmissionData || (paymentAttempt?.embedded && status === 422))) {
        // Local validation and a definitive rejection in an iframe leave this partial open.
        // Keep its hash only for a correction in the same active session.
        partialSubmissionService.setSubmissionHash(submissionHash, { persist: false })
      }

      // Handle validation or submission errors using validation composable's handler
      validation.onValidationFailure({
        fieldGroups: structure.value.fieldGroups.value,
        setPageIndexCallback: (index) => { state.currentPage = index },
        timerService: timer
      })
      state.isProcessing = false
      throw error
    } finally {
      finishDraft?.(rejectedAnswers)
      paymentAttempt?.finish(saved, submissionResult, submissionHash, eventSubmissionData)
    }

    // Once the request succeeds, notification errors must never resume partial saves.
    if (!isActive()) return submissionResult
    return finishSubmission(submissionResult, eventSubmissionData, completionTime, formConfig)
  }

  function finishSubmission(submissionResult, eventSubmissionData, completionTime, formConfig) {
    state.paymentRecovery = null
    stopWaitingForPayment()
    unresolvedIntent = null
    state.isSubmitted = true
    state.isProcessing = false
    if (!import.meta.client) return submissionResult

    if (formConfig.confetti_on_submission) useConfetti().play()

    if (strategy.value?.validation?.performActualSubmission !== false) {
      useAmplitude().logEvent('form_submission', {
        workspace_id: formConfig.workspace_id,
        form_id: formConfig.id
      })
    }

    const redirectUrl = submissionResult?.redirect
      && typeof submissionResult.redirect_url === 'string'
      && /^https?:\/\//i.test(submissionResult.redirect_url)
      ? submissionResult.redirect_url
      : null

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

    if (useIsIframe()) {
      postSubmissionMessage(window.parent, parentSubmissionPayload(
        payload, formConfig.share_submission_data_with_parent, submissionResult?.redirect_url_is_static
      ), '*')
    }
    // srcdoc and opaque WebView documents can expose "null", which is not a valid target origin.
    postSubmissionMessage(window, payload, window.location.origin === 'null' ? '/' : window.location.origin)

    if (redirectUrl) window.location.href = redirectUrl
    return submissionResult
  }

  const canReset = () => !state.isProcessing && !hasPendingFileUploads.value
    && (state.isSubmitted || !payment.hasCheckout())

  const resetWhenSafe = (reset) => {
    if (canReset()) {
      pendingSubmissionService.setPaymentReceipt(null)
      return reset()
    }
    if (state.isProcessing || hasPendingFileUploads.value || !payment.hasSignedCheckout()) return false

    const isActive = currentSession()
    state.isProcessing = true
    return payment.abandonCheckout().then(async (released) => {
      if (!isActive()) return false
      state.isProcessing = false
      if (!released) return false
      await reset()
      return true
    }, (error) => {
      if (!isActive()) return false
      state.isProcessing = false
      throw error
    })
  }

  const clearAll = () => resetWhenSafe(() => {
    form.reset()
    return true
  })

  /** Resets the form to its initial state for refilling with optional URL parameters. */
  const restart = (options = {}) => {
    if (payment.hasSignedCheckout() && state.paymentRecovery !== 'waiting') {
      return resetWhenSafe(() => restartForm(options))
    }
    if (state.isProcessing && !state.sessionId) return false
    return restartForm(options)
  }

  const restartForm = async (options) => {
    if (scope?.active === false) return
    onRestart?.(options.submissionId)
    // A waiting frame only observes another session's POST. Reset detaches
    // this observer, leaving the payer's receipt available if the POST fails.
    const discard = mode.value === FormMode.LIVE && state.paymentRecovery !== 'waiting' && recovery.discardSession()
    payment.resetPayment({ detach: true })
    partialSubmissionService.stopSync({ skipFinalSync: true })
    state.isSubmitted = false
    state.currentPage = 0
    state.isProcessing = false
    timer.reset() // Reset timer via composable
    timer.start() // Restart timer

    // Use resetAndFill with empty object to properly clear originalData and all fields
    form.resetAndFill({})
    pendingSubmissionService?.clear()

    // Reinitialize the form to reapply URL parameters and default values
    await initialize({
      urlParams: options.urlParams,
      submissionId: options.submissionId, // Explicitly pass submissionId (usually null)
      skipPendingSubmission: true, // Don't reload from localStorage on restart
      skipUrlParams: options.skipUrlParams // Pass through the skipUrlParams option
    })
    if (discard) await discard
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
    resumePayment,
    startBackgroundSync,
    updateConfig,   // New method to update form config
    nextPage,
    previousPage,
    submit,
    canReset,
    clearAll,
    recoverPendingSubmission,
    restart,

    // Convenience Computed Getters for vForm state
    data: computed(() => form.data()),
    errors: computed(() => form.errors),
    isDirty: computed(() => form.isDirty),
    busy: computed(() => form.busy), // Or potentially combine with state.isProcessing
  }
}
