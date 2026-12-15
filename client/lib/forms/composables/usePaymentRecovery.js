import { draftReceipt, parseDraft, paymentFields, paymentIntent, serializeDraft } from '../paymentDraft'
import { getCurrentScope, onScopeDispose } from 'vue'
import { hash } from '~/lib/utils.js'

// Use the same projection when the payer retires a draft and when an
// open sibling checks whether it still owns the remaining answers.
export function retireDraftFields(draft, form, id, intent, submittedHash) {
  const sameHash = submittedHash && draft?.submission_hash === submittedHash
  const samePayment = intent && paymentIntent(form, draft) === intent
  if (sameHash) delete draft.submission_hash
  if (samePayment) {
    for (const field of Object.keys(paymentFields(form, id, null, null))) delete draft[field]
    delete draft[draftReceipt]
  }
  return sameHash || samePayment
}

// A private backup in another tab cannot be removed through sessionStorage.
// Keep a bounded list of fingerprints only, with no answers or payment IDs.
function submissionLog(formKey) {
  const key = 'opnform-submitted:' + hash(formKey)
  const entries = JSON.parse(window.localStorage.getItem(key) || '[]')
  return { key, entries }
}

function recordSubmittedPayment(formKey, intent, submittedHash) {
  if (!formKey) return
  try {
    const { key, entries } = submissionLog(formKey)
    const entry = { payment: hash(intent), draft: submittedHash ? hash(submittedHash) : null }
    window.localStorage.setItem(key, JSON.stringify([...entries.slice(-63), entry]))
  } catch {
    // Cross-tab cleanup is best effort when local storage is unavailable.
  }
}

export function wasPaymentSubmitted(formKey, intent, draftHash) {
  if (!formKey || !intent) return false
  try {
    const { entries } = submissionLog(formKey)
    const fingerprint = hash(intent)
    return entries.some(entry => entry.payment === fingerprint && (!draftHash || entry.draft === hash(draftHash)))
  } catch {
    return false
  }
}

// A full reload loses the original POST's outcome. Keep its payment separate
// from shared drafts so neither another tab nor a fresh answer inherits it.
const posting = new Map()
const memoryOnly = new Map()
// A late success cannot replace an inactive history entry. Keep only the
// intent ID for this document so Back can retire that entry when it returns.
const completedHistoryKeys = new Set()

// Separate embedded documents share sessionStorage but not the posting Map. Queue
// behind the original POST without passing its result between documents.
// The browser releases the lock even if the posting iframe is removed.
function withPaymentLock(key, intent, callback, { ifAvailable = false } = {}) {
  try {
    // Bound the queue wait only. A granted lock must cover the entire POST.
    const options = ifAvailable ? { ifAvailable: true } : { signal: AbortSignal.timeout(30000) }
    return window.navigator.locks?.request('opnform-payment-' + hash(key + intent), options, callback)
      .catch(() => ({ saved: false, unavailable: true }))
  } catch {
    // Embedded contexts can deny access to the lock manager.
  }
}

function completionMarker(intent) {
  return JSON.stringify({ completed: intent })
}

// A full sessionStorage must not turn a charged response back into a shared,
// editable draft. The current history entry survives reload in this tab only.
function writeHistoryRecord(key, value) {
  const state = { ...window.history.state }
  if (value == null) delete state[key]
  else state[key] = value
  window.history.replaceState(state, '')
}

function store(key, value, { publish = false, historyOnly = false } = {}) {
  if (!historyOnly) {
    try {
      // Some embeds can write but cannot read. Keep these receipts private too.
      if (publish && window.sessionStorage.getItem(key) !== null) return null
      window.sessionStorage.setItem(key, value)
      return value
    } catch {
      // Fall through to the current history entry.
    }
  }
  try {
    writeHistoryRecord(key, value)
    return value
  } catch {
    // History may also be unavailable.
  }
}

function storeWithFallback(key, value, payment, options) {
  const stored = value && store(key, value, options)
  // null means another document already owns the key. Never replace it.
  if (stored !== undefined) return stored
  const receipt = serializeDraft(payment)
  if (receipt !== value) return store(key, receipt, options)
}

function readHistoryRecord(key) {
  try {
    const value = window.history.state?.[key]
    if (!value || !completedHistoryKeys.has(key)) return value
    writeHistoryRecord(key, null)
  } catch {
    // History access can be blocked. Never return a completed receipt.
  }
}

// A new iframe may need to recover a payment from a previous document.
// Each intent has its own entry so concurrent writers never replace a sibling.
// History belongs to this frame, even when sessionStorage belongs to the tab.
// Only remember a fingerprint, never another copy of a shared payment.
function frameReceipt(scope, key) {
  const marker = 'opnform-payment-owner:' + hash(scope)
  try {
    if (!key) return window.history.state?.[marker]
    writeHistoryRecord(marker, hash(key))
  } catch {
    // When history is denied only an unambiguous receipt can be offered.
  }
}

function receiptKeys(scope, previousKey) {
  // When the same manager reinitializes, prefer its own unresolved payment.
  const keys = new Set([previousKey, ...memoryOnly.keys()])
  try {
    for (const key of Object.keys(window.history.state ?? {})) keys.add(key)
  } catch {
    // History and session storage can be denied independently.
  }
  try {
    const storage = window.sessionStorage
    for (let i = 0; i < storage.length; i++) keys.add(storage.key(i))
  } catch {
    // Same-document receipts are still available.
  }
  return [...keys].filter(key => key?.startsWith(scope + ':pi_'))
}

export function usePaymentRecovery(config, draftKey) {
  function recoveryScope() {
    // create() rotates the bridge token. Keep the parent origin, prefills and
    // fragment in the receipt scope without changing the URL or shared drafts.
    const url = new URL(window.location.href)
    const parent = url.searchParams.get('_sdkParentOrigin')
    if (!url.searchParams.get('_sdkToken') || !parent || parent === 'null') return draftKey.value
    url.searchParams.delete('_sdkToken')
    return [config.value.form_pending_submission_key, hash(url.href)]
  }

  function context() {
    if (import.meta.server) return
    const block = config.value?.properties?.find(field => field?.type === 'payment')
    if (!block) return
    const scope = recoveryScope()
    const key = JSON.stringify(['opnform-payment', scope, config.value.slug, block.id,
      block.stripe_account_id, block.amount, block.currency])
    // Classic embeds receive their SDK token by message, outside the URL.
    return {
      key, id: block.id, form: config.value, embedded: window.self !== window.top || Array.isArray(scope),
      autoSave: config.value.auto_save, localKey: draftKey.value, formKey: config.value.form_pending_submission_key,
    }
  }

  // A snapshot can repopulate the form during a temporary outage. It is never
  // proof of completion or permission to post a shared receipt.
  let observed
  function readSession(key, allowSnapshot = false) {
    try {
      const value = window.sessionStorage.getItem(key)
      if (observed?.key === key) observed = value ? { key, value } : null
      return value
    } catch {
      if (allowSnapshot && observed?.key === key) return observed.value
    }
  }

  // A reset or resume must never discover a payment made after initialization.
  const owner = Symbol('payment owner')
  let sessionKey
  // A sibling publishes a completion marker under the lock, then removes
  // it. Remember only the observed outcome of our own receipt in this frame.
  // This also works without storing a payment log when autosave is off.
  let completedKey
  if (import.meta.client && getCurrentScope()) {
    const observeCompletion = event => {
      if (!sessionKey || event.key !== sessionKey || !event.newValue) return
      const intent = sessionKey.slice(sessionKey.lastIndexOf(':') + 1)
      if (event.newValue === completionMarker(intent)) completedKey = sessionKey
    }
    window.addEventListener('storage', observeCompletion)
    onScopeDispose(() => window.removeEventListener('storage', observeCompletion))
  }

  function completedInSibling(intent) {
    return !!intent && !!sessionKey && completedKey === sessionKey && sessionKey.endsWith(':' + intent)
  }

  function beginSession(canRecover) {
    const previousKey = sessionKey
    observed = null
    sessionKey = null
    if (!canRecover) return
    const current = context()
    if (!current) return
    const keys = receiptKeys(current.key, previousKey)
    const owner = current.embedded ? frameReceipt(current.key) : null
    let selected
    for (const key of keys) {
      if (owner != null && hash(key) !== owner) continue
      const candidate = readRecord(current, key)
      if (!candidate) continue
      if (key === previousKey || candidate.local || !current.embedded) {
        selected = key
        break
      }
      // A replacement frame without its own history may take over one
      // interrupted payment, but must never choose between siblings.
      if (selected) return
      selected = key
    }
    if (!selected) return
    const record = readRecord(current, selected, { waitForPost: true })
    if (!record) return
    sessionKey = selected
    if (current.embedded) frameReceipt(current.key, selected)
    return record
  }

  function read(options) {
    if (!sessionKey) return
    const current = context()
    if (current) return readRecord(current, sessionKey, options)
  }

  function receiptKey(current, intent) {
    return current.key + ':' + intent
  }

  function readRecord(current, key, { waitForPost, allowSnapshot } = {}) {
    try {
      const { id } = current
      const local = memoryOnly.get(key) ?? readHistoryRecord(key)
      const value = local ?? readSession(key, allowSnapshot)
      if (!value) return
      const { [draftReceipt]: receipt, ...data } = parseDraft(value)
      const intent = paymentIntent(current.form, data)
      if (!intent) return
      if (key !== receiptKey(current, intent)) return
      if (wasPaymentSubmitted(current.formKey, intent)) {
        discard({ key, value })
        return
      }
      const request = posting.get(key)
      let pending = request?.value === value ? request.pending : null
      // A replacement SDK instance may wait for the outcome, but private links
      // belong only to the original instance.
      if (pending && request.localKey !== draftKey.value) {
        pending = pending.then(({ saved }) => ({ saved }))
      }
      if (!pending && waitForPost && current.embedded && !local) {
        pending = withPaymentLock(key, intent, () => ({ saved: readSession(key) === completionMarker(intent) }))
        if (!pending) return
        observed = { key, value }
      }
      // Autosave may have been turned off since the interrupted submission.
      const payment = paymentFields(current.form, id, intent, receipt?.status ?? data.payment_status)
      const answers = config.value.auto_save ? data : payment
      const receiptOnly = Object.keys(answers).every(field => Object.hasOwn(payment, field))
      return { key, value, intent, data: answers, receipt, receiptOnly, pending, local: !!local }
    } catch {
      // Storage may be disabled in an embedded form.
    }
  }

  function discardSession() {
    const record = read()
    if (!record) return
    const { key, intent } = record
    if (record.local || !context()?.embedded || posting.get(key)?.lockOwner === owner) {
      return discard(record)
    }
    // A sibling may have started retrying since we offered this receipt.
    // Never queue a reset behind its POST: a rejection still needs the receipt.
    return withPaymentLock(key, intent, lock => {
      if (lock) discard(record)
    }, { ifAvailable: true })
  }

  function discard(record, completedIntent, locked = false) {
    if (!record) return
    const { key, value } = record
    if (observed?.key === key && observed.value === value) observed = null
    if (memoryOnly.get(key) === value) memoryOnly.delete(key)
    try {
      if (window.history.state?.[key] === value) writeHistoryRecord(key, null)
    } catch {
      // The history entry may no longer be active.
    }
    try {
      if (window.sessionStorage.getItem(key) !== value) return
    } catch {
      // Only a successful writer may retire its own intent-specific
      // key unconditionally. Writes or removal can still work without reads.
      if (!completedIntent) return
    }
    try {
      if (completedIntent && locked) {
        // Only queued documents need the outcome. Replace the receipt while
        // holding the lock, then queue cleanup behind them. A reset just removes it.
        const marker = completionMarker(completedIntent)
        try {
          window.sessionStorage.setItem(key, marker)
          if (withPaymentLock(key, completedIntent, () => window.sessionStorage.removeItem(key))) return
        } catch {
          // A full store can still allow removal.
        }
      }
      window.sessionStorage.removeItem(key)
    } catch {
      // Storage access can change during the request.
    }
  }

  function hasSavedPayment(key, form, intent) {
    try {
      return paymentIntent(form, parseDraft(window.localStorage.getItem(key))) === intent
    } catch {
      return false
    }
  }

  // The owner check can leave a sibling's edits in local storage. Once the
  // server accepts the payment, keep those edits without offering it again.
  function retirePaidSubmission(key, form, id, intent, submittedHash) {
    try {
      const storage = window.localStorage
      const value = storage.getItem(key)
      const draft = parseDraft(value)
      // A sibling may have edited the shared draft before we paid. Its hash
      // is consumed even if the sibling has no payment or paid separately.
      if (!retireDraftFields(draft, form, id, intent, submittedHash)) return
      if (storage.getItem(key) !== value) return
      if (Object.keys(draft).length) storage.setItem(key, serializeDraft(draft))
      else storage.removeItem(key)
    } catch {
      // Storage can be unavailable or malformed after the POST succeeds.
    }
  }

  function storeSnapshot(key, answers, payment, previous, { embedded, autoSave }) {
    let value
    if (autoSave) {
      try {
        value = serializeDraft({ ...answers, submission_hash: undefined, ...payment })
      } catch {
        // A non-serializable answer can still fall back to the receipt alone.
      }
    }
    if (embedded && !payment[draftReceipt]?.draftOnly) {
      value ??= serializeDraft(payment)
      if (previous && !previous.local) {
        // Never fork a shared receipt into a private, independently retryable
        // copy if updating the answers exceeds the storage quota.
        if (previous.value !== value) {
          try {
            window.sessionStorage.setItem(key, value)
          } catch (error) {
            // Posting the corrected answers is safe while the same shared
            // receipt is still present under our lock. Keep it for cleanup.
            if (readSession(key) !== previous.value) throw error
            return previous.value
          }
        }
      } else if (previous && readHistoryRecord(key) === previous.value) {
        // Keep a private history receipt reloadable until this POST succeeds.
        if (previous.value !== value) {
          try {
            writeHistoryRecord(key, value)
          } catch {
            return previous.value
          }
        }
      } else {
        memoryOnly.set(key, value)
      }
    } else {
      // Before a POST there is no lock. Keep embedded drafts private to the frame.
      const stored = storeWithFallback(key, value, payment, { historyOnly: embedded })
      if (stored) value = stored
      else {
        // Keep the full autosaved answers in memory, including hidden totals.
        value ??= serializeDraft(payment)
        memoryOnly.set(key, value)
      }
    }
    if (previous && previous.value !== value) discard(previous)
    return value
  }

  function paymentSnapshot(current, answers, receipt) {
    if (!current) return
    const { id } = current
    const intent = paymentIntent(current.form, answers)
    // A block named payment_status holds the intent, not the Stripe status.
    const status = (receipt?.id === intent && receipt?.status) || answers.payment_status
    if (!intent || !['processing', 'succeeded'].includes(status)) return

    const key = receiptKey(current, intent)
    const previous = readRecord(current, key)
    const payment = paymentFields(current.form, id, intent, status)
    // Never persist the client secret, retired hash or submission response.
    if (receipt?.id === intent) payment[draftReceipt] = { amount: receipt.amount, currency: receipt.currency, status, retryToken: receipt.retryToken }
    return { key, previous, payment, intent }
  }

  function isDraftBackup(current, record) {
    return record?.receipt?.draftOnly && (!current.embedded || record.local)
  }

  function backupDraft(answers, receipt, fingerprint) {
    const current = context()
    const snapshot = paymentSnapshot(current, answers, receipt)
    if (!snapshot?.payment[draftReceipt] || wasPaymentSubmitted(current.formKey, snapshot.intent)) return
    const { key, previous, payment, intent } = snapshot
    // A definitive 422 reopens the editable draft before finish() runs.
    const request = posting.get(key)
    if (request ? !request.rejected : previous && !isDraftBackup(current, previous)) return

    sessionKey = key
    if (current.embedded) frameReceipt(current.key, key)
    payment[draftReceipt].draftOnly = true
    if (fingerprint != null) payment[draftReceipt].localDraft = fingerprint
    const value = storeSnapshot(key, answers, payment, previous, current)
    // A detached partial can reclaim its draft after the manager switched
    // forms. Retire only these bytes, never a subsequent POST or retry.
    return saved => {
      if (paymentIntent(current.form, saved) === intent) discard({ key, value })
    }
  }

  function prepareClosedDraft(answers, receipt, detached) {
    const current = context()
    if (!current || !receipt || receipt.id !== paymentIntent(current.form, answers)) return
    const key = receiptKey(current, receipt.id)
    return () => {
      if (wasPaymentSubmitted(current.formKey, receipt.id)) return
      // Do not replace an existing recovery or interfere with a real POST.
      const previous = readRecord(current, key)
      if (posting.has(key) || (previous && !isDraftBackup(current, previous))) return
      const request = remember(answers, receipt, false, { current, detached, closedDraft: true })
      if (request?.ready) request.ready.then(() => request.finish(false))
      else request?.finish(false)
    }
  }

  function remember(answers, receipt, retry, { current = context(), detached = false, closedDraft = false } = {}) {
    const snapshot = paymentSnapshot(current, answers, receipt)
    if (!snapshot) return
    const { id, localKey } = current
    const { key, previous, payment, intent } = snapshot
    if (completedInSibling(intent) || wasPaymentSubmitted(current.formKey, intent)) throw new Error('Payment already submitted')
    const invalidRetry = retry && (sessionKey !== key || !previous)
    if (current.embedded && (posting.has(key) || invalidRetry || (!retry && previous && !isDraftBackup(current, previous)))) {
      throw new Error('This payment is no longer available for retry.')
    }
    if (!detached) sessionKey = key
    if (current.embedded) frameReceipt(current.key, key)
    // Even a later 422 cannot tell us whether another tab used this payment.
    if (previous?.receipt?.closedDraft || closedDraft) payment[draftReceipt] = { ...payment[draftReceipt], closedDraft: true }
    // A sibling may have lock access even when we don't. Keep a new receipt
    // private until the lock is held, including during a pending partial save.
    const value = current.embedded && retry
      ? previous.value
      : storeSnapshot(key, answers, payment, previous, current)
    // A successful POST may need to retire an inactive history entry.
    let inHistory = !!value && readHistoryRecord(key) === value

    // Only a remount awaiting this exact request can receive its private links.
    let settle
    const pending = new Promise(resolve => { settle = resolve })
    const request = {
      value, pending, localKey, embedded: current.embedded, closedDraft: !!payment[draftReceipt]?.closedDraft, refresh, finish,
    }
    posting.set(key, request)
    let locked = false
    if (current.embedded && !previous?.local) {
      let grant
      const ready = new Promise(resolve => { grant = resolve })
      const lock = withPaymentLock(key, intent, () => {
        locked = true
        request.lockOwner = owner
        // Reset or an early validation failure may have retired this attempt.
        if (!retry && posting.get(key) === request && memoryOnly.get(key) === value) {
          const stored = storeWithFallback(key, value, payment, { publish: true })
          if (stored !== undefined) {
            memoryOnly.delete(key)
            // Ownership checks and cleanup must compare the exact stored bytes.
            request.value = stored
            inHistory = !!stored && readHistoryRecord(key) === stored
          }
        }
        grant()
        return pending
      })
      // A refused request also settles ready. Only a private receipt can
      // proceed without a grant.
      const keepPrivate = () => {
        if (locked || retry || posting.get(key) !== request || memoryOnly.get(key) !== value) return
        // Without a lock, persist only in this frame's history. A sibling
        // must never see a shared receipt for an uncoordinated POST.
        try {
          writeHistoryRecord(key, value)
          inHistory = true
          memoryOnly.delete(key)
        } catch {
          // Keep the private in-memory receipt for same-document retries.
        }
      }
      if (lock) request.ready = Promise.race([ready, lock]).then(keepPrivate)
      else keepPrivate()
    }
    return request

    function refresh(submitted) {
      if (completedInSibling(intent) || wasPaymentSubmitted(current.formKey, intent)) throw new Error('Payment already submitted')
      const reopened = !request.closedDraft && payment[draftReceipt]?.closedDraft
      if (reopened) delete payment[draftReceipt].closedDraft
      const update = reopened || (config.value.auto_save && (submitted !== answers || retry))
      if (!current.embedded && !update) return
      const record = read()
      if (posting.get(key) !== request || record?.key !== key || record.value !== request.value ||
        (current.embedded && !record.local && !locked) ||
        record.intent !== intent || paymentIntent(current.form, submitted) !== intent) {
        if (current.embedded) throw new Error('This payment is no longer available for retry.')
        return
      }
      if (!update) return
      request.value = storeSnapshot(key, submitted, payment, record, current)
      inHistory = readHistoryRecord(key) === request.value
    }

    function finish(saved, result, submittedHash, submittedAnswers) {
      if (saved) {
        retirePaidSubmission(localKey, current.form, id, intent, submittedHash)
        if (current.autoSave) recordSubmittedPayment(current.formKey, intent, submittedHash)
      }
      if (saved && inHistory) completedHistoryKeys.add(key)
      if (posting.get(key) === request) {
        posting.delete(key)
        // A definitive 422 may have restored the regular, editable draft.
        if (saved || request.declined || (request.rejected && hasSavedPayment(localKey, current.form, intent))) {
          discard({ key, value: request.value }, saved && intent, locked)
        }
      }
      // Like the edit and PDF links, these answers stay with the exact request
      // in this document. Other widgets only receive the success flag.
      settle({
        saved, submissionId: result?.submission_id, pdfDownloadUrl: result?.pdf_download_url,
        answers: saved && current.autoSave ? submittedAnswers : undefined,
      })
    }
  }

  return { beginSession, read, remember, prepareClosedDraft, backupDraft, discardSession, completedInSibling }
}
