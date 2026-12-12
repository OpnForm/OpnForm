import cloneDeep from 'clone-deep'
import isEqual from 'lodash/isEqual'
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

    const tracking = toValue(attribution)
    return {
      slug: config.slug,
      body: cloneDeep({
        ...data,
        is_partial: true,
        ...(Object.keys(tracking || {}).length ? { tracking_parameters: tracking } : {}),
      }),
    }
  }

  // Detached final saves must never write to the current session's storage.
  const save = ({ slug, body }, hash) => {
    return formsApi.submissions.answer(slug, {
      ...body,
      submission_hash: hash,
    }, { timeout: 10000 }).then(response => response.submission_hash).catch(error => {
      console.error(error)
    })
  }

  const syncToServer = () => {
    if (!dataWatcher || inFlight) return inFlight?.promise

    const current = snapshot()
    if (!current) return

    const request = { snapshot: current, hash: getSubmissionHash() }
    request.promise = save(current, request.hash).then(hash => {
      if (hash && inFlight === request) setSubmissionHash(hash)
      return hash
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
    if (import.meta.server) return
    if (!dataWatcher) {
      memoryHash = null
      return
    }

    const pending = inFlight
    const hash = options.skipFinalSync ? null : getSubmissionHash()
    const latest = !options.skipFinalSync && (pending || hash) ? snapshot() : null

    // Invalidate before any continuation runs, even if a new watcher starts
    // immediately. The submitter can still await the hash without persisting it.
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
    if (!latest) return pending?.promise
    if (!pending) return save(latest, hash)
    if (isEqual(latest, pending.snapshot)) return pending.promise

    // Flush only the edits made during the request, using the old slug and
    // the newly issued hash (or the original hash if that request failed).
    return pending.promise.then(savedHash => save(latest, savedHash || pending.hash))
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
