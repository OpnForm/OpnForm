import cloneDeep from 'clone-deep'
import isEqual from 'lodash/isEqual'
import { paymentIntent } from '~/lib/forms/paymentDraft'
import { formsApi } from "~/api"
import { watch, onBeforeUnmount, toValue } from 'vue'

/**
 * Composable for handling partial form submissions (auto-syncing to server).
 *
 * @param {Object} formConfig - The form configuration object (not reactive needed here, just for slug).
 * @param {import('vue').ComputedRef<Object>} formDataRef - Computed reference to the reactive form data.
 * @param {Object} pendingSubmissionService - The instantiated service from usePendingSubmission.
 * @param {Object} [attribution] - Tracking parameters for the current form.
 * @param {Function} [preparePaymentRecovery] - Capture a paid draft before its form can change.
 */
export function usePartialSubmission(formConfig, formDataRef, pendingSubmissionService, attribution = null, preparePaymentRecovery) {

  let syncTimeout = null
  let dataWatcher = null
  let inFlight = null
  let session = { hash: null, syncedAnswers: null, completedAnswers: null, matchedAnswers: null }
  let disposed = false

  const hasCompletedAnswers = () => pendingSubmissionService.hasCompletedAnswers?.() ||
    (!!session.completedAnswers && isEqual(formDataRef.value, session.completedAnswers))
  // An echoed hash identifies a closed draft, not which tab's payment it consumed.
  const syncedIntent = answers => paymentIntent(toValue(formConfig), answers)
  const hasSyncedPayment = (answers = formDataRef.value) => {
    const intent = syncedIntent(answers)
    return !!intent && intent === syncedIntent(session.syncedAnswers)
  }
  // A match on a single value can prevent a partial write without saving the other fields.
  const skipPartialSave = () => hasCompletedAnswers() ||
    (!!session.matchedAnswers && isEqual(formDataRef.value, session.matchedAnswers))
  const getSubmissionHash = () => {
    if (session.hash) {
      // A paid submit in another tab can retire our hash without changing
      // our answers. Treat the next request as a first save, even on remount.
      pendingSubmissionService.reconcileRetiredDraft?.()
      if (session.hash === pendingSubmissionService.currentDraft?.retiredHash) session.hash = null
    }
    return session.hash || pendingSubmissionService.getSubmissionHash({ ownedOnly: true })
  }

  const setSubmissionHash = (hash, { persist = true } = {}) => {
    session.hash = hash
    if (persist) pendingSubmissionService.setSubmissionHash(hash)
  }

  const debouncedSync = () => {
    if (!dataWatcher) return
    if (syncTimeout) {
      clearTimeout(syncTimeout)
    }
    
    syncTimeout = setTimeout(() => {
      syncTimeout = null
      // If the previous save is slow, send the latest edits once it settles.
      if (inFlight) {
        const watcher = dataWatcher
        inFlight.promise.then(() => {
          if (dataWatcher === watcher && !syncTimeout) syncToServer()
        })
      } else {
        syncToServer()
      }
    }, 2000) // 2 second debounce
  }

  // Add a function to execute sync immediately without debouncing
  // This is used for critical moments like page unload
  const syncImmediately = () => {
    if (syncTimeout) {
      clearTimeout(syncTimeout)
      syncTimeout = null
    }
    return syncToServer()
  }

  // The form, nested answers and attribution may all change before a save settles.
  const snapshot = () => {
    const config = toValue(formConfig)
    const data = formDataRef.value
    if (!config?.enable_partial_submissions || !data || !Object.keys(data).length) return null

    // Blur, unload and queued saves must not recreate a completed answer.
    if (skipPartialSave()) return null

    const tracking = toValue(attribution)
    return {
      slug: config.slug,
      draft: pendingSubmissionService.currentDraft,
      answers: cloneDeep(data),
      tracking: Object.keys(tracking || {}).length ? cloneDeep(tracking) : null,
    }
  }

  const save = ({ slug, draft, answers, tracking }, hash) => {
    return formsApi.submissions.answer(slug, {
      ...answers,
      is_partial: true,
      ...(tracking ? { tracking_parameters: tracking } : {}),
      submission_hash: hash,
    }, { timeout: 10000 }).then(response => {
      if (response.already_completed && hash) {
        pendingSubmissionService.retireCompletedDraft(draft, hash, { keepAnswers: response.submission_hash !== hash })
      }
      return response
    }).catch(error => {
      console.error(error)
    })
  }

  const syncToServer = () => {
    if (!dataWatcher || inFlight) return inFlight?.promise

    const hash = getSubmissionHash()
    const current = snapshot()
    if (!current) return
    return trackSave(current, hash, save(current, hash))
  }

  const trackSave = (current, hash, promise) => {
    const request = { snapshot: current, hash, session }
    request.promise = promise.then(response => {
      if (response?.already_completed) {
        const active = inFlight === request && (!session.hash || session.hash === request.hash)
        // Only an echoed hash identifies a completed draft. Even then, edits
        // made since the last sync may not have been saved.
        if (request.hash && response.submission_hash === request.hash) {
          const preserve = active && hasSyncedPayment() && preparePaymentRecovery?.(formDataRef.value, false, session.syncedAnswers)
          if (preserve) {
            stopSync({ skipFinalSync: true })
            preserve()
            return response
          }
          if (!syncedIntent(request.session.syncedAnswers)) {
            request.session.completedAnswers = request.session.syncedAnswers
          }
        } else {
          request.session.matchedAnswers = current.answers
        }
        if (active) {
          session.hash = null
          if (!skipPartialSave()) {
            pendingSubmissionService.saveDraft()
            debouncedSync()
          }
        }
      } else if (inFlight === request && response?.submission_hash) {
        session.syncedAnswers = current.answers
        session.completedAnswers = null
        session.matchedAnswers = null
        setSubmissionHash(response.submission_hash)
      }
      return response
    }).finally(() => {
      if (inFlight === request) inFlight = null
    })
    inFlight = request
    return request.promise
  }

  // Add these handlers as named functions so we can remove them later
  const handleVisibilityChange = () => {
    if (document.visibilityState === 'hidden') {
      // When tab becomes hidden, sync immediately
      debouncedSync()
    }
  }

  const handleBlur = () => {
    // When window loses focus, sync immediately
    debouncedSync()
  }

  const handleBeforeUnload = () => {
    // Before page unloads, sync immediately
    syncImmediately()
  }

  const startSync = ({ newSession = false } = {}) => {
    if (disposed || dataWatcher || import.meta.server) { // Prevent starting multiple times or on server
      return
    }

    if (newSession || !session.syncedAnswers) {
      session = { hash: null, syncedAnswers: cloneDeep(formDataRef.value), completedAnswers: null, matchedAnswers: null }
    }
    // Without restored answers a stored hash is only a hint. Recheck it on
    // use until this tab has synced, since another tab may finish first.
    if (toValue(formConfig)?.auto_save) session.hash = getSubmissionHash()

    // Reuse the same in-flight path for debounced edits, another departure
    // and a final submit that must wait for the first hash.
    const draft = pendingSubmissionService.currentDraft
    if (draft?.pendingSave) {
      const { snapshot, promise } = draft.pendingSave
      delete draft.pendingSave
      trackSave({ ...snapshot, draft }, null, promise)
    }

    // Watch formDataRef using Vue's reactivity
    dataWatcher = watch(
      formDataRef,
      (_newValue) => {
        debouncedSync()
      },
      { deep: true }
    )

    debouncedSync()

    // Add event listeners for critical moments
    document.addEventListener('visibilitychange', handleVisibilityChange)
    window.addEventListener('blur', handleBlur)
    window.addEventListener('beforeunload', handleBeforeUnload)
  }

  /**
   * Stops the partial submission sync.
   * @param {Object} options - Options for stopping
   * @param {boolean} options.skipFinalSync - Skip the final sync when discarding a session.
   * @param {boolean} options.forSubmit - Wait for the current save without sending a trailing edit.
   */
  const stopSync = (options = {}) => {
    if (import.meta.server) return
    if (!dataWatcher) {
      session.hash = null
      return
    }

    const pending = inFlight
    const skipFinalSync = options.skipFinalSync || options.forSubmit
    const hash = skipFinalSync ? null : getSubmissionHash()
    const stoppedSession = session
    const previousMatch = session.completedAnswers || session.matchedAnswers
    const latest = !skipFinalSync && (pending || hash || previousMatch) ? snapshot() : null

    // Invalidate before any continuation runs, even if a new watcher starts
    // immediately. Only the draft owner may adopt the pending request.
    inFlight = null
    session.hash = null
    dataWatcher()
    dataWatcher = null

    if (syncTimeout) {
      clearTimeout(syncTimeout)
      syncTimeout = null
    }

    // Remove event listeners
    document.removeEventListener('visibilitychange', handleVisibilityChange)
    window.removeEventListener('blur', handleBlur)
    window.removeEventListener('beforeunload', handleBeforeUnload)
    // Until the final POST is dispatched, a remount can still own this draft.
    // Reuse the first request even if storage is unavailable or changed hands.
    if (options.forSubmit && pending && !pending.hash && toValue(formConfig).auto_save &&
      pending.snapshot.draft === pendingSubmissionService.currentDraft && !hasCompletedAnswers()) {
      return pendingSubmissionService.saveDetachedDraft(
        pending.snapshot, pendingSubmissionService.snapshotDraft(formDataRef.value), () => pending.promise
      ) ?? pending.promise
    }
    if (!latest) return pending?.promise

    const flush = () => {
      if (!pending) return save(latest, hash)
      if (isEqual(latest, pending.snapshot)) return pending.promise

      // Flush only edits made during the request, using the newly issued hash
      // (or the original hash if that request failed).
      return pending.promise.then(response => {
        if (response?.already_completed) return response
        // A rejected trailing edit (e.g. clearing the last field) does not
        // invalidate the hash already issued by the first save.
        return save(latest, response?.submission_hash || pending.hash).then(result => result ?? response)
      })
    }

    // On departure there is no watcher left to schedule the fresh draft.
    // Capture the receipt with the answers before the next form resets payment.
    const answers = toValue(formConfig).auto_save ? pendingSubmissionService.snapshotDraft(latest.answers) : null
    const saveFreshDraft = (send) => {
      if (session !== stoppedSession && latest.draft?.key === pendingSubmissionService.formPendingSubmissionKey.value) return
      return pendingSubmissionService.saveDetachedDraft(latest, answers, send)
    }
    if (!hash && (previousMatch || (pending && !pending.hash))) return saveFreshDraft(flush) ?? pending?.promise
    // A departing form can switch configuration and reset its Stripe state
    // before the response arrives. Capture its own receipt and scope now.
    const preserve = hash && hasSyncedPayment(latest.answers) && preparePaymentRecovery?.(latest.answers, true)
    const edited = !isEqual(latest.answers, stoppedSession.syncedAnswers)
    if (!hash || (!preserve && !edited)) return flush()
    return flush().then(response => {
      if (response?.already_completed) {
        if (preserve && response.submission_hash === hash) preserve()
        else if (edited) return saveFreshDraft(() => save(latest, null))
      }
      return response
    })
  }

  // Ensure cleanup when component is unmounted
  onBeforeUnmount(() => {
    disposed = true
    stopSync()
  })

  return {
    startSync,
    stopSync,
    syncToServer: debouncedSync, // Expose the debounced version externally
    syncImmediately, // Also expose the immediate sync for critical situations
    getSubmissionHash,
    hasCompletedAnswers,
    hasSyncedPayment,
    get syncedAnswers() { return session.syncedAnswers },
    setSubmissionHash
  }
}
