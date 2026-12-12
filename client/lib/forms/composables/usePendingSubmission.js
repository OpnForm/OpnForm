import { hash } from "~/lib/utils.js"
import { useStorage } from "@vueuse/core"
import { computed, onScopeDispose, toValue, watch } from 'vue'

// Each operation reads a fresh snapshot. A queued write can undo a subsequent
// clear, and these short-lived refs must not subscribe to future storage events.
function storageSnapshot(key, defaultValue = null) {
  return useStorage(key, defaultValue, undefined, { flush: 'sync', listenToStorageChanges: false })
}

const PENDING_SUBMISSION_METADATA_KEYS = ['submission_hash']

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

  const enabled = computed(() => {
    // Auto-save is enabled if the feature is turned on in the config
    return config.value?.auto_save ?? false
  })

  // Draft + submission_hash share the same storage key; allow reads/writes when either
  // auto-save or partial submissions need metadata (hash) persisted without full draft sync.
  const canUsePendingStorage = computed(() => {
    return enabled.value || (config.value?.enable_partial_submissions ?? false)
  })

  // Another tab can replace this URL's draft while this session is saving.
  // Only modify the snapshot we loaded or last wrote, including after removal.
  let sessionDraft
  const beginSession = (fresh = false) => {
    const key = formPendingSubmissionKey.value
    sessionDraft = null
    if (import.meta.server || !canUsePendingStorage.value || !key) return
    sessionDraft = { key, value: fresh ? null : storageSnapshot(key).value }
  }

  const ownsDraft = (key, value, draft = sessionDraft) => !draft ||
    (draft.key === key && draft.value === value)

  const writeDraft = (key, value, expected) => {
    try {
      const storage = storageSnapshot(key)
      if (!ownsDraft(key, storage.value, expected)) return
      storage.value = value === null ? null : JSON.stringify(value)
      return { key, value: storage.value }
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
  }

  // A departing form can still receive a replacement hash after navigation.
  // Reserve only its own slot and recheck it before attaching that hash.
  const saveDetachedDraft = (draft, answers) => {
    if (!draft || import.meta.server) return
    const { key } = draft
    const saved = writeDraft(key, answers, draft)
    if (!saved) return
    return hash => writeDraft(key, { ...answers, submission_hash: hash }, saved)
  }

  // Internal function to retrieve data from localStorage
  const retrieveData = (defaultValue = {}, ownedOnly = false) => {
    if (import.meta.server || !canUsePendingStorage.value || !formPendingSubmissionKey.value) return defaultValue
    try {
      const key = formPendingSubmissionKey.value
      const storageValue = storageSnapshot(key).value
      const data = storageValue ? JSON.parse(storageValue) : defaultValue
      if (ownedOnly && !ownsDraft(key, storageValue)) {
        // A previous mount may have attached its first hash after we restored
        // these answers. Accept only that addition, never edits or a new hash.
        if (sessionDraft.key !== key || !storageValue) return defaultValue
        const { submission_hash, ...answers } = data ?? {}
        if (!submission_hash || JSON.stringify(answers) !== sessionDraft.value) return defaultValue
        sessionDraft.value = storageValue
      }
      return data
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
      ...pickPendingSubmissionMetadata(retrieveData({}, true))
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
  const saveDraft = () => {
    cancelSave()
    if (paused || !enabled.value) return
    lastSavedAt = Date.now()
    saveData(mergeStoredMetadata(formDataRef.value))
  }
  const flushAutosave = () => {
    if (saveTimeout) saveDraft()
  }
  onScopeDispose(flushAutosave)

  const autosave = watch(formDataRef, () => {
    cancelSave()
    if (paused || !import.meta.client || !enabled.value) return
    const delay = 1000 - (Date.now() - lastSavedAt)
    if (delay <= 0) {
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

  const get = (defaultValue = {}) => {
    // Retrieve the currently stored data
    return retrieveData(defaultValue)
  }

  const setSubmissionHash = (hash) => {
    if (!canUsePendingStorage.value) return
    const currentData = retrieveData()
    saveData({
      ...currentData,
      submission_hash: hash
    })
  }

  const getSubmissionHash = ({ ownedOnly = false } = {}) => {
    return retrieveData({}, ownedOnly)?.submission_hash ?? null
  }

  // A detached request may settle after the manager switched to another URL.
  const retireCompletedDraft = (draft, hash) => {
    if (!draft || !hash || import.meta.server) return
    const { key } = draft
    const storage = storageSnapshot(key)
    try {
      // A sibling tab may already have removed the same hash. In that case
      // the empty slot is available for this tab's next edit.
      if (storage.value !== null) {
        if (JSON.parse(storage.value)?.submission_hash !== hash) return
        // Another tab may have edited the same restored draft in the meantime.
        if (!ownsDraft(key, storage.value, draft)) return
      }
      if (JSON.parse(draft.value)?.submission_hash === hash) {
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

  const clear = () => {
    remove()
    removeTimer()
  }

  const clearForSubmit = (hash, alreadyCompleted) => {
    clear()
    if (!enabled.value || alreadyCompleted) return

    // beginSession replaces the snapshot on an explicit reset. saveData also
    // verifies that another tab hasn't filled the slot since dispatch.
    const cleared = sessionDraft
    return (answers) => {
      if (cleared?.value === null && sessionDraft === cleared) {
        saveData(hash ? { ...answers, submission_hash: hash } : answers)
      }
    }
  }

  return {
    get currentDraft() { return sessionDraft },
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
    get,                  // Method to retrieve stored data
    remove,               // Method to clear stored data
    setSubmissionHash,    // Method to specifically set the submission hash
    getSubmissionHash,    // Method to specifically get the submission hash
    setTimer,             // Method to set the timer value
    removeTimer,          // Method to clear the timer value
    getTimer,             // Method to get the timer value
    clear,                // Method to clear both data and timer
  }
}
