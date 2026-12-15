import { draftReceipt, parseDraft, paymentFields, paymentIntent, serializeDraft } from '../paymentDraft'
import { retireDraftFields, wasPaymentSubmitted } from './usePaymentRecovery'
import { hash } from "~/lib/utils.js"
import isEqual from 'lodash/isEqual'
import { useStorage } from "@vueuse/core"
import { computed, onScopeDispose, toValue, watch } from 'vue'

// Each operation reads a fresh snapshot. A queued write can undo a subsequent
// clear, and these short-lived refs must not subscribe to future storage events.
function storageSnapshot(key, defaultValue = null) {
  return useStorage(key, defaultValue, undefined, { flush: 'sync', listenToStorageChanges: false })
}

const PAYMENT_DRAFT_INTENT = '__opnform_payment_draft_intent'
const PENDING_SUBMISSION_METADATA_KEYS = ['submission_hash']
// Track ownership only while a detached partial save or a final POST is
// outstanding. Other tabs still have to pass the storage snapshot check.
const pendingDrafts = new Map()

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
 * @param {Object} [payment] - Holds the confirmed receipt outside the submitted answers.
 * @param {Function} [backupPayment] - Keep a tab-local fallback when a paid autosave fails.
 */
export function usePendingSubmission(formConfig, formDataRef, payment, backupPayment) {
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

  // The API can return an already paid response for editing. A draft or
  // a prefilled submission_id alone must never exempt a payment from retirement.
  let editedPayment
  const bindEditedPayment = (submissionId, answers) => {
    const intent = paymentIntent(config.value, answers)
    if (intent) editedPayment = { submissionId, intent }
  }
  const editingPayment = () => editedPayment &&
    formDataRef.value.submission_id === editedPayment.submissionId &&
    paymentIntent(config.value, formDataRef.value) === editedPayment.intent

  // Another tab can replace this URL's draft while this session is saving.
  // Only modify the snapshot we loaded or last wrote, including after removal.
  let sessionDraft
  const beginSession = (fresh = false, recovery) => {
    editedPayment = null
    const key = formPendingSubmissionKey.value
    if (import.meta.server || !canUsePendingStorage.value || !key) {
      sessionDraft = null
      return
    }
    const value = fresh ? null : storageSnapshot(key).value
    // A new session supersedes any cleared POST on this key. Only an exact
    // match with a saved draft can inherit the outstanding partial request.
    const pending = pendingDrafts.get(key)
    // Keep the live owner (and its first request) across a same-draft reload.
    if (!fresh && !pending && sessionDraft?.key === key && sessionDraft.value === value) return
    pendingDrafts.delete(key)
    const matchingDraft = enabled.value
      ? value && pending?.value === value
      : value === null && pending?.pendingSave?.metadataOnly
    if (!fresh && matchingDraft) {
      sessionDraft = pending
    } else {
      if (pending) delete pending.pendingSave
      sessionDraft = { key, value }
      if (recovery?.receipt?.localDraft != null) {
        sessionDraft.backup = { fingerprint: recovery.receipt.localDraft, intent: recovery.intent }
      }
    }
  }

  const ownsDraft = (key, value, draft = sessionDraft) => !draft ||
    (draft.key === key && draft.value === value)

  const writeDraft = (key, value, expected) => {
    try {
      const storage = storageSnapshot(key)
      if (!ownsDraft(key, storage.value, expected)) return
      if (wasPaymentSubmitted(config.value?.form_pending_submission_key, paymentIntent(config.value, value))) return
      const serialized = value === null ? null : serializeDraft(value)
      // Reordering receipt and hash keys during restoration is not an edit.
      // Keep the original bytes so a sibling can still clear this draft.
      if (value?.[draftReceipt] && storage.value && serialized !== storage.value &&
        isEqual(parseDraft(storage.value), parseDraft(serialized))) return { key, value: storage.value }
      storage.value = serialized
      // VueUse updates the ref even if the browser rejects a quota-limited write.
      if (window.localStorage.getItem(key) !== serialized) return
      return { key, value: serialized }
    } catch (e) {
      console.error("Error saving pending submission to localStorage:", e)
    }
  }

  const saveData = (value) => {
    const key = formPendingSubmissionKey.value
    if (import.meta.server || !canUsePendingStorage.value || !key) return
    // Keep the same owner across autosaves until beginSession switches forms.
    const saved = writeDraft(key, value, sessionDraft)
    if (!saved) return
    if (sessionDraft) sessionDraft.value = saved.value
    else sessionDraft = saved
    return true
  }

  function withReceipt(answers, receipt, form = config.value) {
    if (!receipt || paymentIntent(form, answers) !== receipt.id) return answers
    return { ...answers, [draftReceipt]: receipt }
  }

  const sharedRetry = () => {
    if (!enabled.value || !paymentRetryKey.value) return null
    try {
      return JSON.parse(storageSnapshot(paymentRetryKey.value).value ?? 'null')
    } catch {
      return null
    }
  }

  const tabDraftKey = computed(() => {
    return formPendingSubmissionKey.value ? formPendingSubmissionKey.value + '-tab-draft' : ''
  })

  const saveTabDraft = (draft) => {
    const key = tabDraftKey.value
    if (import.meta.server || !key) return

    try {
      if (draft) {
        window.sessionStorage.setItem(key, JSON.stringify(draft))
      } else {
        window.sessionStorage.removeItem(key)
      }
    } catch {
      // Shared autosave is still available when there is no other payment owner.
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

  let activePaymentSession = null
  let knownSubmissionHash = null

  const rememberSubmissionHash = (value) => {
    knownSubmissionHash = { key: formPendingSubmissionKey.value, value }
  }

  const getKnownSubmissionHash = () => knownSubmissionHash?.key === formPendingSubmissionKey.value
    ? knownSubmissionHash.value
    : null

  const getPaymentSession = () => {
    const key = paymentRetryKey.value
    if (import.meta.server || !key) return null
    if (activePaymentSession?.key === key) return activePaymentSession.value

    try {
      const session = window.sessionStorage.getItem(key)
      const parsed = session && JSON.parse(session)
      if (!parsed?.checkout || wasPaymentSubmitted(config.value?.form_pending_submission_key, parsed.checkout.intent)) return null
      if (parsed.receipt && parsed.draft) parsed.draft[draftReceipt] = parsed.receipt
      return parsed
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
        window.sessionStorage.setItem(key, JSON.stringify({ ...value, receipt: value.draft?.[draftReceipt] }))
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

  const getPaymentRetry = () => getPaymentSession()?.checkout ?? null

  // Keep the signed checkout private to this tab until an exact, owned draft
  // has been saved. A second tab may only adopt it with the matching answers.
  const saveCheckoutDraft = (checkout, draft) => {
    const owner = retrieveData()?.[PAYMENT_DRAFT_INTENT]
    if (owner && owner !== checkout.intent) return false
    const saved = saveData({ ...draft, [PAYMENT_DRAFT_INTENT]: checkout.intent })
    if (saved) storageSnapshot(paymentRetryKey.value).value = JSON.stringify(checkout)
    return saved
  }

  const setPaymentRetry = (checkout) => {
    const current = getPaymentSession()
    const submissionHash = current ? current.submissionHash : getSubmissionHash({ ownedOnly: true })
    const draft = checkout && enabled.value
      ? snapshotDraft({ ...formDataRef.value, submission_hash: submissionHash })
      : null
    savePaymentSession(checkout ? { checkout, submissionHash, draft } : null)
    if (draft) saveCheckoutDraft(checkout, draft)
    if (!checkout && current && enabled.value) {
      const shared = retrieveData()
      if (shared?.[PAYMENT_DRAFT_INTENT] === current.checkout.intent) {
        delete shared[PAYMENT_DRAFT_INTENT]
        saveData(shared)
      }
      if (sharedRetry()?.intent === current.checkout.intent) storageSnapshot(paymentRetryKey.value).value = null
    }
  }

  const restorePaymentRetry = draft => {
    rememberSubmissionHash(draft.submission_hash ?? null)
    if (!enabled.value || getPaymentRetry()) return
    const checkout = sharedRetry()
    if (checkout && (draft[checkout.field] === checkout.intent ||
      (sharedCheckoutDraft?.answers === draft && sharedCheckoutDraft.intent === checkout.intent))) {
      setPaymentRetry(checkout)
    }
  }

  const get = (defaultValue = {}, options) => {
    sharedCheckoutDraft = null
    const session = getPaymentSession()
    if (session?.draft && enabled.value) return session.draft
    const tabDraft = !session && enabled.value && hasPaymentBlock.value ? getTabDraft() : null
    if (tabDraft) return tabDraft
    const draft = retrieveData(defaultValue, options)
    if (session && enabled.value && (draft?.[PAYMENT_DRAFT_INTENT] !== session.checkout.intent ||
      (draft?.submission_hash ?? null) !== session.submissionHash)) return defaultValue
    if (!draft || !Object.hasOwn(draft, PAYMENT_DRAFT_INTENT)) return draft
    const answers = { ...draft }
    delete answers[PAYMENT_DRAFT_INTENT]
    sharedCheckoutDraft = { answers, intent: draft[PAYMENT_DRAFT_INTENT] }
    return answers
  }

  const snapshotDraft = answers => withReceipt(answers, payment?.receipt)

  // A departing form can still receive a replacement hash after navigation.
  // Reserve only its own slot and recheck it before attaching that hash.
  const saveDetachedDraft = (snapshot, answers, send) => {
    const { draft } = snapshot
    if (!draft || import.meta.server) return
    const { key } = draft
    // With autosave off, reserve an empty slot in memory only. Never clear
    // an existing draft to make room for a late hash.
    const metadataOnly = answers === null
    if (metadataOnly && (draft.value !== null || storageSnapshot(key).value !== null)) return
    const saved = metadataOnly ? { key, value: null } : writeDraft(key, answers, draft)
    if (!saved) return
    if (!metadataOnly) draft.discardBackup?.(answers)
    // A submit awaiting its first hash still needs to clear this exact snapshot
    // before dispatch, including any edits autosaved while it was waiting.
    if (!metadataOnly && sessionDraft === draft) sessionDraft = saved
    const promise = send().then(response => {
      // Once claimed by startSync, the live watcher owns the response.
      if (saved.pendingSave && (metadataOnly || saved.value) && response?.submission_hash && !response.already_completed) {
        const data = metadataOnly ? {} : parseDraft(saved.value)
        const updated = writeDraft(key, { ...data, submission_hash: response.submission_hash }, saved)
        if (updated) saved.value = updated.value
      }
      return response
    }).finally(() => {
      delete saved.pendingSave
      if (pendingDrafts.get(key) === saved) pendingDrafts.delete(key)
    })
    saved.pendingSave = { snapshot, promise, metadataOnly }
    pendingDrafts.set(key, saved)
    return promise
  }

  // Internal function to retrieve data from localStorage
  const retrieveData = (defaultValue = {}, { ownedOnly = false, restore = false } = {}) => {
    if (import.meta.server || !canUsePendingStorage.value || !formPendingSubmissionKey.value) return defaultValue
    try {
      const key = formPendingSubmissionKey.value
      // Hydration may finish after another tab saved its first hash. Restore
      // answers from the same snapshot that owns the hash and future writes.
      if (restore) beginSession()
      const storageValue = restore ? sessionDraft.value : storageSnapshot(key).value
      // With no autosaved answers, dropping a removed hash also releases its
      // snapshot. A fresh sync can claim the slot only if it stays empty.
      if (ownedOnly && !enabled.value && storageValue === null && sessionDraft?.key === key) {
        sessionDraft.value = null
      }
      if (ownedOnly && !ownsDraft(key, storageValue)) return defaultValue
      if (!storageValue) return defaultValue
      const answers = parseDraft(storageValue)
      const intent = paymentIntent(config.value, answers)
      if (wasPaymentSubmitted(config.value?.form_pending_submission_key, intent)) {
        const block = config.value?.properties?.find(field => field.type === 'payment')
        if (block) retireDraftFields(answers, config.value, block.id, intent)
      }
      return answers
    } catch (e) {
      console.error("Error reading pending submission from localStorage:", e)
      // Attempt to clear corrupted data
      remove()
      return defaultValue
    }
  }

  const mergeStoredMetadata = (value = {}) => {
    return {
      ...value,
      ...pickPendingSubmissionMetadata(retrieveData({}, { ownedOnly: true }))
    }
  }

  // Keep the leading write and at most one trailing write per second. Vue
  // stops the watcher on unmount, but a throttle timer needs explicit cleanup.
  let lastSavedAt = -Infinity
  let paused = false
  let saveTimeout
  const cancelSave = () => {
    clearTimeout(saveTimeout)
    saveTimeout = null
  }
  // Adopt only the exact snapshot left by a sibling's paid submit.
  // Never claim an unrelated edit or restore the consumed payment on a save.
  const reconcileSnapshot = () => {
    if (!sessionDraft?.value || sessionDraft.key !== formPendingSubmissionKey.value) return
    try {
      const current = window.localStorage.getItem(sessionDraft.key)
      if (!current || current === sessionDraft.value) return
      const previous = parseDraft(sessionDraft.value)
      const remaining = parseDraft(current)
      const hash = !remaining?.submission_hash && previous?.submission_hash
      const intent = !paymentIntent(config.value, remaining) && paymentIntent(config.value, previous)
      const block = intent && config.value?.properties?.find(field => field.type === 'payment' && previous[field.id] === intent)
      if (!retireDraftFields(previous, config.value, block?.id, block && intent, hash) || serializeDraft(previous) !== current) return
      sessionDraft.value = current
      if (hash) sessionDraft.retiredHash = hash
      if (block) return payment?.retireIntent(block.id, intent)
    } catch {
      // Keep the ownership check unchanged when storage cannot be read.
    }
  }
  const reconcileRetiredDraft = () => {
    if (editingPayment()) return false
    const retired = reconcileSnapshot()
    const intent = paymentIntent(config.value, formDataRef.value)
    const formKey = config.value?.form_pending_submission_key
    if (!wasPaymentSubmitted(formKey, intent)) return retired

    const block = config.value?.properties?.find(field => field.type === 'payment')
    // A sibling can consume the whole draft before we make our first edit.
    // Release only its exact hash. A different draft still needs a server check.
    if (sessionDraft?.value && sessionDraft.key === formPendingSubmissionKey.value) {
      try {
        const stored = parseDraft(sessionDraft.value)
        const draftHash = stored?.submission_hash
        if (draftHash && wasPaymentSubmitted(formKey, intent, draftHash) && window.localStorage.getItem(sessionDraft.key) === null) {
          // A blur may be the first event after the other tab's success.
          // Clearing the payment alone must not count as a new answer.
          if (block && paymentIntent(config.value, stored) === intent) {
            retireDraftFields(stored, config.value, block.id, intent, draftHash)
            sessionDraft.completedAnswers = { ...stored, ...paymentFields(config.value, block.id, null, null) }
          }
          sessionDraft.retiredHash = draftHash
          sessionDraft.value = null
        }
      } catch {
        // Keep ownership unchanged if the local draft cannot be checked.
      }
    }
    return (block && payment?.retireIntent(block.id, intent)) || retired
  }
  const hasCompletedAnswers = () => !!sessionDraft?.completedAnswers && isEqual(formDataRef.value, sessionDraft.completedAnswers)
  // Bind a private quota fallback to the last snapshot we actually owned.
  // Never fingerprint a newer draft read from a sibling tab.
  function paidDraftFingerprint(key, value, intent) {
    if (!value || !intent) return
    try {
      const draft = parseDraft(value)
      if (paymentIntent(config.value, draft) === intent) return hash(key + '\n' + value)
    } catch {
      // Unrecognized local data must not be claimed by the recovery.
    }
  }

  const backupPaidDraft = () => {
    const fingerprint = paidDraftFingerprint(sessionDraft.key, sessionDraft.value, payment.receipt.id)
    sessionDraft.discardBackup = backupPayment?.(formDataRef.value, payment.receipt, fingerprint)
  }

  const saveDraft = () => {
    cancelSave()
    if (paused || !enabled.value) return
    lastSavedAt = Date.now()
    reconcileRetiredDraft()
    if (hasCompletedAnswers()) return
    if (sessionDraft) delete sessionDraft.completedAnswers
    const answers = formDataRef.value
    const checkout = getPaymentSession()
    const draft = snapshotDraft(mergeStoredMetadata(answers))
    if (checkout) {
      draft.submission_hash = checkout.submissionHash
      savePaymentSession({ ...checkout, draft })
    } else if (hasPaymentBlock.value && retrieveData()?.[PAYMENT_DRAFT_INTENT]) {
      saveTabDraft({ ...draft, submission_hash: getKnownSubmissionHash() })
      return
    }
    const saved = checkout ? saveCheckoutDraft(checkout.checkout, draft) : saveData(draft)
    if (!payment?.receipt || !sessionDraft) return
    if (saved) {
      sessionDraft.discardBackup?.(answers)
      delete sessionDraft.discardBackup
    } else {
      backupPaidDraft()
    }
  }
  const flushAutosave = () => {
    if (saveTimeout) saveDraft()
  }
  onScopeDispose(flushAutosave)

  const autosave = watch(formDataRef, (answers, previous) => {
    cancelSave()
    if (paused || !import.meta.client || !enabled.value) return
    // Only a new edit can reclaim an empty slot. Drafts that have already
    // synced must first check the server's status for their existing hash.
    if (sessionDraft?.value != null && sessionDraft.key === formPendingSubmissionKey.value &&
      storageSnapshot(sessionDraft.key).value === null) {
      try {
        if (!config.value?.enable_partial_submissions || !parseDraft(sessionDraft.value)?.submission_hash) sessionDraft.value = null
      } catch {
        // Leave an unrecognized snapshot alone.
      }
    }
    const delay = 1000 - (Date.now() - lastSavedAt)
    // A reload can follow confirmation before the trailing timer fires.
    const confirmed = payment?.receipt && payment.receipt.id === paymentIntent(config.value, answers) &&
      payment.receipt.id !== paymentIntent(config.value, previous)
    if (delay <= 0 || confirmed) {
      saveDraft()
    } else {
      saveTimeout = setTimeout(saveDraft, delay)
    }
  }, { deep: true })

  const pauseAutosave = () => {
    // Vue can already have queued the watcher before pause() was called.
    paused = true
    autosave.pause()
    cancelSave()
  }

  const resumeAutosave = () => {
    paused = false
    autosave.resume()
  }

  const remove = () => {
    // Clear the data from storage
    saveData(null)
  }

  const setSubmissionHash = (hash) => {
    if (!canUsePendingStorage.value) return
    rememberSubmissionHash(hash)
    const checkout = getPaymentSession()
    if (checkout) {
      const draft = checkout.draft ? { ...checkout.draft, submission_hash: hash } : null
      savePaymentSession({ ...checkout, draft, submissionHash: hash })
      if (draft) {
        saveCheckoutDraft(checkout.checkout, draft)
        return
      }
    }
    const currentData = retrieveData()
    if (!hash && hasPaymentBlock.value) return
    if (!checkout && currentData?.[PAYMENT_DRAFT_INTENT]) {
      if (enabled.value) saveTabDraft({ ...formDataRef.value, submission_hash: hash })
      return
    }
    if (currentData?.submission_hash === hash) return
    const saved = saveData({
      ...currentData,
      submission_hash: hash
    })
    // A small metadata update may fit even when the edited answers do not.
    // Only advance the private snapshot after a verified, owned write.
    if (saved && sessionDraft?.discardBackup && payment?.receipt) backupPaidDraft()
  }

  const getSubmissionHash = ({ ownedOnly = false } = {}) => {
    const checkout = getPaymentSession()
    if (checkout) return checkout.submissionHash
    if (hasPaymentBlock.value && !sessionDraft) return getKnownSubmissionHash()
    return retrieveData({}, { ownedOnly })?.submission_hash ?? null
  }

  // A detached request may settle after the manager switched to another URL.
  const retireCompletedDraft = (draft, hash, { keepAnswers = false } = {}) => {
    if (!draft || !hash || import.meta.server) return
    // A sibling can finish while this save is in flight. Reconcile before
    // discarding the snapshot that identifies its payment and answers.
    if (draft === sessionDraft) reconcileRetiredDraft()
    const { key } = draft
    const storage = storageSnapshot(key)
    try {
      // A sibling tab may already have removed the same hash. In that case
      // the empty slot is available for this tab's next edit.
      if (storage.value !== null) {
        const answers = parseDraft(storage.value)
        if (answers?.submission_hash !== hash) return
        // Another tab may have edited the same restored draft in the meantime.
        if (!ownsDraft(key, storage.value, draft)) return
        if (keepAnswers) {
          delete answers.submission_hash
          const saved = writeDraft(key, Object.keys(answers).length ? answers : null, draft)
          if (saved) draft.value = saved.value
          return
        }
      }
      if (parseDraft(draft.value)?.submission_hash === hash) {
        if (sessionDraft === draft) cancelSave()
        draft.value = null
      }
    } catch {
      return
    }
    storage.value = null
  }

  const setTimer = (value) => {
    if (import.meta.server || !formPendingSubmissionTimerKey.value) return
    const key = formPendingSubmissionKey.value
    if (sessionDraft && !ownsDraft(key, storageSnapshot(key).value)) return
    storageSnapshot(formPendingSubmissionTimerKey.value).value = value
  }

  const removeTimer = () => {
    setTimer(null)
  }

  const getTimer = (defaultValue = null) => {
    if (import.meta.server || !formPendingSubmissionTimerKey.value) return defaultValue
    return storageSnapshot(formPendingSubmissionTimerKey.value, defaultValue).value
  }

  const clear = ({ keepCheckout = false } = {}) => {
    // A recovery starts without a shared draft. Claim the matching local
    // copy only for removal, never for restoring its answers or hash.
    if (sessionDraft?.backup && sessionDraft.key === formPendingSubmissionKey.value) {
      const { key, backup } = sessionDraft
      const current = storageSnapshot(key).value
      if (paidDraftFingerprint(key, current, backup.intent) === backup.fingerprint) sessionDraft.value = current
      delete sessionDraft.backup
    }
    reconcileRetiredDraft()
    const session = getPaymentSession()
    const owner = retrieveData()?.[PAYMENT_DRAFT_INTENT]
    const ownsHash = !enabled.value && session?.submissionHash && retrieveData()?.submission_hash === session.submissionHash
    if (session ? owner === session.checkout.intent || ownsHash : !owner) remove()
    removeTimer()
    if (session && keepCheckout) {
      savePaymentSession({ checkout: session.checkout, submissionHash: null, draft: null })
    } else if (session) {
      setPaymentRetry(null)
    }
    saveTabDraft(null)
    rememberSubmissionHash(null)
  }

  const clearForSubmit = (hash, alreadyCompleted) => {
    clear({ keepCheckout: true })
    if (!enabled.value || alreadyCompleted || sessionDraft?.value !== null) return

    // A different form may be active when validation fails. Only restore the
    // original empty slot if no newer session has claimed it since dispatch.
    const cleared = sessionDraft
    const receipt = payment?.receipt
    const originalForm = config.value
    const { key } = cleared
    pendingDrafts.set(key, cleared)
    return (answers) => {
      if (pendingDrafts.get(key) !== cleared) return
      pendingDrafts.delete(key)
      if (answers && cleared.value === null) {
        const draft = withReceipt(answers, receipt, originalForm)
        writeDraft(key, hash ? { ...draft, submission_hash: hash } : draft, cleared)
      }
    }
  }

  return {
    get currentDraft() { return sessionDraft },
    bindEditedPayment,
    get paidEditId() { return editingPayment() ? editedPayment.submissionId : null },
    reconcileRetiredDraft,
    hasCompletedAnswers,
    snapshotDraft,
    saveDetachedDraft,
    clearForSubmit,
    formPendingSubmissionKey, // Keep for potential external use (e.g., partial submission hash map key)
    enabled,
    beginSession,
    retireCompletedDraft,
    saveDraft,
    flushAutosave,
    pauseAutosave,
    resumeAutosave,
    get,
    getPaymentRetry,
    setPaymentRetry,
    setPaymentReceipt,
    getPaymentReceipt,
    restorePaymentRetry,
    remove,               // Method to clear stored data
    setSubmissionHash,    // Method to specifically set the submission hash
    getSubmissionHash,    // Method to specifically get the submission hash
    setTimer,             // Method to set the timer value
    removeTimer,          // Method to clear the timer value
    getTimer,             // Method to get the timer value
    clear,                // Method to clear both data and timer
  }
}
