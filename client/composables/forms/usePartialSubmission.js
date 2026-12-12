import { formsApi } from "~/api"
import { watch, onBeforeUnmount, toValue } from 'vue'

/**
 * Composable for handling partial form submissions (auto-syncing to server).
 *
 * @param {Object} formConfig - The form configuration object (not reactive needed here, just for slug).
 * @param {import('vue').ComputedRef<Object>} formDataRef - Computed reference to the reactive form data.
 * @param {Object} pendingSubmissionService - The instantiated service from usePendingSubmission.
 */
export function usePartialSubmission(formConfig, formDataRef, pendingSubmissionService, attribution = null) {

  let syncTimeout = null
  let dataWatcher = null
  let inFlight = null
  let memoryHash = null
  let disposed = false

  const getSubmissionHash = () => pendingSubmissionService.getSubmissionHash() || memoryHash

  const setSubmissionHash = (hash) => {
    memoryHash = hash
    pendingSubmissionService.setSubmissionHash(hash)
  }

  const clearSubmissionHash = () => setSubmissionHash(null)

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
        inFlight.then(() => {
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

  const syncToServer = () => {
    if (!dataWatcher || inFlight) return inFlight

    const config = toValue(formConfig) // Ensure we have the latest config value
    // Check if partial submissions are enabled and if we have data
    if (!config?.enable_partial_submissions) {
      return
    }
    
    // Get current form data from the reactive ref
    const currentData = formDataRef.value // Directly use .value from computed ref
      
    // Skip if no data or empty data
    if (!currentData || Object.keys(currentData).length === 0) {
      return
    }

    // Bound the wait for a draft hash during final submission.
    // A stopped session may finish after another form has already started syncing.
    const request = formsApi.submissions.answer(config.slug, {
      ...currentData,
      is_partial: true,
      submission_hash: getSubmissionHash(),
      ...(Object.keys(toValue(attribution) || {}).length > 0
        ? { tracking_parameters: toValue(attribution) }
        : {}),
    }, { timeout: 10000 }).then(response => {
      const hash = response.submission_hash
      if (hash && inFlight === request) setSubmissionHash(hash)
      return hash
    }).catch(error => {
      console.error(error)
    }).finally(() => {
      if (inFlight === request) inFlight = null
    })
    inFlight = request
    return request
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

  const startSync = () => {
    if (disposed || dataWatcher || import.meta.server) { // Prevent starting multiple times or on server
      return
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
   * @param {boolean} options.skipFinalSync - If true, skip the final sync (use when about to do a complete submission)
   */
  const stopSync = (options = {}) => {
    if (import.meta.server || !dataWatcher) return
    
    const { skipFinalSync = false } = options
    
    // Only sync before stopping if we have a hash AND we're not skipping
    // Skip when doing a final submission to avoid race conditions where
    // the partial submission (is_partial: true) arrives after the final submission
    if (!skipFinalSync && getSubmissionHash()) {
      syncImmediately()
    }
    
    const pending = inFlight
    inFlight = null
    memoryHash = null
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
    return pending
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
    setSubmissionHash,
    clearSubmissionHash
  }
}
