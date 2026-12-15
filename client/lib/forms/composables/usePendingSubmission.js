import { hash } from "~/lib/utils.js"
import { useStorage, watchThrottled } from "@vueuse/core"
import { computed, toValue } from 'vue'

const PENDING_SUBMISSION_METADATA_KEYS = ['submission_hash']
const PAYMENT_DRAFT_INTENT = '__opnform_payment_draft_intent'

function pickPendingSubmissionMetadata(value) {
  if (!value || typeof value !== 'object' || Array.isArray(value)) {
    return {}
  }

  return PENDING_SUBMISSION_METADATA_KEYS.reduce((metadata, key) => {
    if (Object.prototype.hasOwnProperty.call(value, key)) {
      metadata[key] = value[key]
    }

    return metadata
  }, {})
}

/**
 * Composable for managing pending form submission data and timer in localStorage.
 * Includes throttled auto-saving of form data.
 *
 * @param {import('vue').Ref<Object>} formConfig - Reactive reference to the form configuration object.
 * @param {import('vue').ComputedRef<Object>} formDataRef - Computed reference to the reactive form data object.
 */
export function usePendingSubmission(formConfig, formDataRef) {
  const config = computed(() => toValue(formConfig)) // Ensure reactivity to config changes

  const formPendingSubmissionKey = computed(() => {
    const currentConfig = config.value
    return currentConfig && typeof window !== 'undefined'
      ? currentConfig.form_pending_submission_key + "-" + hash(window.location.href)
      : ""
  })

  const formPendingSubmissionTimerKey = computed(() => {
    return formPendingSubmissionKey.value ? formPendingSubmissionKey.value + "-timer" : ""
  })

  const paymentRetryKey = computed(() => {
    return formPendingSubmissionKey.value ? formPendingSubmissionKey.value + '-payment-retry' : ''
  })

  // A read-only receipt stays discoverable after a new form version invalidates the draft.
  const paymentReceiptKey = computed(() => {
    if (import.meta.server || !config.value?.id || !config.value.form_pending_submission_key) return ''
    return 'opnform-payment-receipt-' + config.value.id + '-' + hash(window.location.href)
  })

  const getPaymentReceipt = () => {
    if (!paymentReceiptKey.value) return null
    try {
      return JSON.parse(window.sessionStorage.getItem(paymentReceiptKey.value) ?? 'null')
    } catch {
      return null
    }
  }

  const setPaymentReceipt = (checkout) => {
    if (!paymentReceiptKey.value) return
    try {
      if (checkout) {
        window.sessionStorage.setItem(paymentReceiptKey.value, JSON.stringify({
          intent: checkout.intent,
          token: checkout.token,
          version: formPendingSubmissionKey.value,
        }))
      } else {
        window.sessionStorage.removeItem(paymentReceiptKey.value)
      }
    } catch {
      // The version-scoped checkout may still be available.
    }
  }

  const hasPaymentBlock = computed(() => config.value?.properties?.some(field => field.type === 'payment') ?? false)

  const enabled = computed(() => {
    // Auto-save is enabled if the feature is turned on in the config
    return config.value?.auto_save ?? false
  })

  // Draft + submission_hash share the same storage key; allow reads/writes when either
  // auto-save or partial submissions need metadata (hash) persisted without full draft sync.
  const canUsePendingStorage = computed(() => {
    return enabled.value || (config.value?.enable_partial_submissions ?? false)
  })

  // These are one-off reads and writes. A queued watcher could otherwise write
  // an old value back after a different tab has replaced the draft.
  const storedData = key => useStorage(key, undefined, undefined, { flush: 'sync', listenToStorageChanges: false })

  const saveData = (value, key = formPendingSubmissionKey.value) => {
    if (import.meta.server || !canUsePendingStorage.value || !key) return
    try {
      const serialized = value === null ? null : JSON.stringify(value)
      storedData(key).value = serialized
      return serialized
    } catch (e) {
      console.error("Error saving pending submission to localStorage:", e)
    }
  }

  // Internal function to retrieve data from localStorage
  const retrieveData = (defaultValue = {}, key = formPendingSubmissionKey.value) => {
    if (import.meta.server || !canUsePendingStorage.value || !key) return defaultValue
    try {
      const storageValue = storedData(key).value
      return storageValue ? JSON.parse(storageValue) : defaultValue
    } catch (e) {
      console.error("Error reading pending submission from localStorage:", e)
      // Attempt to clear corrupted data
      saveData(null, key)
      return defaultValue
    }
  }

  const tabDraftKey = computed(() => {
    return formPendingSubmissionKey.value ? formPendingSubmissionKey.value + '-tab-draft' : ''
  })

  const saveTabDraft = (draft) => {
    const key = tabDraftKey.value
    if (import.meta.server || !key) return false

    try {
      if (draft) {
        window.sessionStorage.setItem(key, JSON.stringify(draft))
      } else {
        window.sessionStorage.removeItem(key)
      }
      return true
    } catch {
      return false
    }
  }

  const getTabDraft = () => {
    const key = tabDraftKey.value
    if (import.meta.server || !key) return null

    try {
      const draft = window.sessionStorage.getItem(key)
      return draft ? JSON.parse(draft) : null
    } catch {
      return null
    }
  }

  // The winning tab can clear the shared slot even after this tab gets its 409.
  // Keep the losing tab's answers and original hash together until retry or reset.
  let completedDraft = null
  const hasCompletedDraft = () => enabled.value && completedDraft?.key === tabDraftKey.value
  const ownsSharedDraft = (shared) => completedDraft.fallback
    ? JSON.stringify(shared) === completedDraft.fallback
    : completedDraft.hash && shared?.submission_hash === completedDraft.hash

  const saveCompletedDraft = (hash) => {
    const draft = { ...formDataRef.value, submission_hash: hash }
    if (saveTabDraft(draft)) return

    // If session storage is unavailable, never replace a different shared draft.
    const shared = retrieveData()
    const empty = !shared?.submission_hash && Object.keys(shared ?? {}).every(key => key === 'submission_hash')
    if (!empty && !ownsSharedDraft(shared)) return
    const snapshot = saveData(draft)
    if (snapshot && storedData(formPendingSubmissionKey.value).value === snapshot) {
      completedDraft.fallback = snapshot
      saveTabDraft(null)
    }
  }

  const preserveCompletedDraft = (hash) => {
    if (!enabled.value || hasPaymentBlock.value) return false
    completedDraft = { key: tabDraftKey.value, hash }
    rememberSubmissionHash(hash)
    saveCompletedDraft(hash)
    return true
  }

  const savePaymentDraft = (draft, checkout = null) => {
    const owner = retrieveData()?.[PAYMENT_DRAFT_INTENT]
    if (!checkout && enabled.value) saveTabDraft(draft)
    if (owner && owner !== checkout?.intent) return

    if (checkout) {
      saveData({ ...draft, [PAYMENT_DRAFT_INTENT]: checkout.intent })
      saveData(checkout, paymentRetryKey.value)
    } else {
      saveData(draft)
    }
  }

  const mergeStoredMetadata = (value = {}) => {
    const metadata = hasPaymentBlock.value
      ? { submission_hash: getKnownSubmissionHash() }
      : pickPendingSubmissionMetadata(retrieveData({}))
    return { ...value, ...metadata }
  }

  // Watch formDataRef with throttling
  let autosavePaused = false
  const autosave = watchThrottled(
    formDataRef,
    () => {
      // Only persist full draft when auto-save is on (not only partial-submission metadata)
      // A trailing throttle callback can still run after the watcher is paused.
      if (import.meta.client && enabled.value && !autosavePaused) {
        const session = getPaymentSession()
        if (session) {
          const draft = { ...formDataRef.value, submission_hash: session.submissionHash }
          savePaymentSession({ ...session, draft })
          savePaymentDraft(draft, session.checkout)
        } else if (hasPaymentBlock.value) {
          savePaymentDraft(mergeStoredMetadata(formDataRef.value))
        } else if (hasCompletedDraft()) {
          saveCompletedDraft(getKnownSubmissionHash())
        } else {
          saveData(mergeStoredMetadata(formDataRef.value))
        }
      }
    },
    { deep: true, throttle: 1000 } // Throttle saving to once per second
  )

  // --- Exposed Methods ---

  const pauseAutosave = () => {
    autosavePaused = true
    autosave.pause()
  }

  const resumeAutosave = () => {
    autosavePaused = false
    autosave.resume()
  }

  const remove = () => {
    const sharedDraft = retrieveData()
    const sharedIntent = sharedDraft?.[PAYMENT_DRAFT_INTENT]
    const session = getPaymentSession()

    if (sharedIntent && sharedIntent !== session?.checkout.intent) return
    if (hasCompletedDraft() && !ownsSharedDraft(sharedDraft)) return

    if (session && !sharedIntent) {
      const ownsPartialDraft = !enabled.value && session.submissionHash
        && sharedDraft?.submission_hash === session.submissionHash
      if (!ownsPartialDraft) return
    }

    saveData(null)
  }

  let activePaymentSession = null
  let knownSubmissionHash = null

  const submissionHashKey = computed(() => {
    return formPendingSubmissionKey.value ? formPendingSubmissionKey.value + '-submission-hash' : ''
  })

  const rememberSubmissionHash = (value) => {
    knownSubmissionHash = { key: formPendingSubmissionKey.value, value }
    const key = submissionHashKey.value
    if (import.meta.server || !hasPaymentBlock.value || !key) return

    try {
      if (value) {
        window.sessionStorage.setItem(key, value)
      } else {
        window.sessionStorage.removeItem(key)
      }
    } catch {
      // The current tab still has its in-memory hash.
    }
  }

  const getKnownSubmissionHash = () => {
    if (knownSubmissionHash?.key === formPendingSubmissionKey.value) return knownSubmissionHash.value
    const key = submissionHashKey.value
    if (import.meta.server || !hasPaymentBlock.value || !key) return null

    try {
      return window.sessionStorage.getItem(key)
    } catch {
      return null
    }
  }

  const getPaymentSession = () => {
    const key = paymentRetryKey.value
    if (import.meta.server || !key) return null
    if (activePaymentSession?.key === key) return activePaymentSession.value

    try {
      const session = window.sessionStorage.getItem(key)
      return session ? JSON.parse(session) : null
    } catch {
      return null
    }
  }

  const savePaymentSession = (value) => {
    const key = paymentRetryKey.value
    if (import.meta.server || !key) return

    activePaymentSession = { key, value }
    try {
      if (value) {
        window.sessionStorage.setItem(key, JSON.stringify(value))
      } else {
        window.sessionStorage.removeItem(key)
      }
    } catch {
      // Even if the answers exceed the quota, preserve the identity needed to recover an in-flight charge.
      if (value?.draft) {
        try {
          window.sessionStorage.setItem(key, JSON.stringify({
            checkout: value.checkout,
            submissionHash: value.submissionHash,
          }))
        } catch {
          // The current checkout can still be recovered from in-memory state.
        }
      }
    }
  }

  let sharedCheckoutDraft = null

  const get = (defaultValue = {}) => {
    sharedCheckoutDraft = null
    const session = getPaymentSession()
    if (session?.draft && enabled.value) return session.draft

    const tabDraft = !session && enabled.value ? getTabDraft() : null
    if (tabDraft) {
      if (!hasPaymentBlock.value) {
        completedDraft = { key: tabDraftKey.value, hash: tabDraft.submission_hash }
        rememberSubmissionHash(tabDraft.submission_hash)
      }
      return tabDraft
    }

    const draft = retrieveData(defaultValue)
    if (session && enabled.value && (
      draft?.[PAYMENT_DRAFT_INTENT] !== session.checkout.intent
      || (draft?.submission_hash ?? null) !== session.submissionHash
    )) {
      return defaultValue
    }
    if (!draft || !Object.hasOwn(draft, PAYMENT_DRAFT_INTENT)) return draft

    const answers = { ...draft }
    delete answers[PAYMENT_DRAFT_INTENT]
    sharedCheckoutDraft = { answers, intent: draft[PAYMENT_DRAFT_INTENT] }
    return answers
  }

  const setPaymentRetry = (checkout) => {
    const key = paymentRetryKey.value
    if (import.meta.server || !key) return

    const current = getPaymentSession()
    const submissionHash = current ? current.submissionHash : getKnownSubmissionHash()
    const draft = checkout && enabled.value ? { ...formDataRef.value, submission_hash: submissionHash } : null
    savePaymentSession(checkout ? { checkout, submissionHash, draft } : null)
    if (draft) savePaymentDraft(draft, checkout)

    if (!checkout && current && enabled.value) {
      if (current.draft) saveTabDraft(current.draft)
      const sharedDraft = retrieveData()
      if (sharedDraft?.[PAYMENT_DRAFT_INTENT] === current.checkout.intent) {
        delete sharedDraft[PAYMENT_DRAFT_INTENT]
        saveData(sharedDraft)
      }
      if (retrieveData(null, key)?.intent === current.checkout.intent) {
        saveData(null, key)
      }
    }
  }

  const getPaymentRetry = () => getPaymentSession()?.checkout ?? null

  const restorePaymentRetry = (draft) => {
    rememberSubmissionHash(draft.submission_hash ?? null)
    if (!enabled.value || getPaymentRetry()) return

    // A live tab must never adopt the checkout for another tab's answers.
    const checkout = retrieveData(null, paymentRetryKey.value)
    if (checkout && (draft[checkout.field] === checkout.intent
      || (sharedCheckoutDraft?.answers === draft && sharedCheckoutDraft.intent === checkout.intent))) {
      setPaymentRetry(checkout)
    }
  }

  const setSubmissionHash = (hash) => {
    if (!canUsePendingStorage.value) return
    rememberSubmissionHash(hash)
    const session = getPaymentSession()
    if (session) {
      const draft = session.draft ? { ...session.draft, submission_hash: hash } : null
      savePaymentSession({ ...session, submissionHash: hash, draft })
      if (draft && hash) savePaymentDraft(draft, session.checkout)
      return
    }

    if (hasPaymentBlock.value) {
      if (hash) {
        const draft = enabled.value ? formDataRef.value : {}
        savePaymentDraft({ ...draft, submission_hash: hash })
      }
      return
    }

    if (hasCompletedDraft()) {
      saveCompletedDraft(hash)
      return
    }
    saveData({ ...retrieveData(), submission_hash: hash })
  }

  const getSubmissionHash = () => {
    const session = getPaymentSession()
    if (session) return session.submissionHash
    return hasPaymentBlock.value || hasCompletedDraft() ? getKnownSubmissionHash() : (retrieveData()?.submission_hash ?? null)
  }

  const setTimer = (value) => {
    if (import.meta.server || !formPendingSubmissionTimerKey.value) return
    useStorage(formPendingSubmissionTimerKey.value).value = value
  }

  const removeTimer = () => {
    setTimer(null)
  }

  const getTimer = (defaultValue = null) => {
    if (import.meta.server || !formPendingSubmissionTimerKey.value) return defaultValue
    return useStorage(formPendingSubmissionTimerKey.value, defaultValue).value
  }

  const clear = () => {
    remove()
    removeTimer()
    setPaymentRetry(null)
    if (hasPaymentBlock.value || hasCompletedDraft()) saveTabDraft(null)
    completedDraft = null
    rememberSubmissionHash(null)
  }

  return {
    formPendingSubmissionKey, // Keep for potential external use (e.g., partial submission hash map key)
    enabled,
    pauseAutosave,
    resumeAutosave,
    preserveCompletedDraft,
    get,                  // Method to retrieve stored data
    remove,               // Method to clear stored data
    setSubmissionHash,    // Method to specifically set the submission hash
    getSubmissionHash,    // Method to specifically get the submission hash
    setPaymentRetry,
    getPaymentRetry,
    getPaymentReceipt,
    setPaymentReceipt,
    restorePaymentRetry,
    setTimer,             // Method to set the timer value
    removeTimer,          // Method to clear the timer value
    getTimer,             // Method to get the timer value
    clear,                // Method to clear both data and timer
  }
}
