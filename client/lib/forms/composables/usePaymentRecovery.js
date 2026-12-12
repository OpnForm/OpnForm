import { hash } from '~/lib/utils.js'

// A full reload loses the original POST's outcome. Keep its payment separate
// from shared drafts so neither another tab nor a fresh answer inherits it.
const posting = new Map()
const memoryOnly = new Map()
// A late success cannot replace an inactive history entry. Keep only the
// intent ID for this document so Back can retire that entry when it returns.
const completedHistoryIntents = new Set()

// Separate embedded documents share sessionStorage but not the posting Map. Queue
// behind the original POST without passing its result between documents.
// The browser releases the lock even if the posting iframe is removed.
function withPaymentLock(key, intent, callback) {
  try {
    return window.navigator.locks?.request('opnform-payment-' + hash(key + intent), callback)
      .catch(() => ({ saved: false }))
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

function store(key, value) {
  try {
    window.sessionStorage.setItem(key, value)
  } catch {
    try {
      writeHistoryRecord(key, value)
    } catch {
      return false
    }
  }
  return true
}

function readHistoryRecord(key) {
  try {
    const value = window.history.state?.[key]
    if (!value || !completedHistoryIntents.size) return value
    if (!completedHistoryIntents.has(JSON.parse(value).stripe_payment_intent_id)) return value
    writeHistoryRecord(key, null)
  } catch {
    // History access can be blocked. Never return a completed receipt.
  }
}

// A new iframe may need to recover a payment from a previous document.
// Each intent has its own entry so concurrent writers never replace a sibling.
function embeddedReceiptKeys(scope, previousKey) {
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
    return { key, id: block.id, embedded: window.self !== window.top || Array.isArray(scope) }
  }

  // If access is revoked during the wait, the respondent can still resume
  // the receipt they saw. A successful read, including a removal, wins.
  let observed
  function readSession(key) {
    try {
      const value = window.sessionStorage.getItem(key)
      if (observed?.key === key) observed = value ? { key, value } : null
      return value
    } catch {
      if (observed?.key === key) return observed.value
    }
  }

  // A reset or resume must never discover a payment made after initialization.
  let sessionKey
  function beginSession(canRecover) {
    const previousKey = sessionKey
    observed = null
    sessionKey = null
    if (!canRecover) return
    const current = context()
    if (!current) return
    const keys = current.embedded ? embeddedReceiptKeys(current.key, previousKey) : [current.key]
    for (const key of keys) {
      const record = readRecord(current, key, true)
      if (!record) continue
      sessionKey = key
      return record
    }
  }

  function read() {
    if (!sessionKey) return
    const current = context()
    if (current) return readRecord(current, sessionKey)
  }

  function receiptKey(current, intent) {
    return current.embedded ? current.key + ':' + intent : current.key
  }

  function readRecord(current, key, waitForPost = false) {
    try {
      const { id } = current
      const local = memoryOnly.get(key) ?? readHistoryRecord(key)
      const value = local ?? readSession(key)
      if (!value) return
      const { _stripeReceipt: receipt, ...data } = JSON.parse(value)
      const intent = data.stripe_payment_intent_id
      if (typeof intent !== 'string' || !intent.startsWith('pi_') || data[id] !== intent) return
      if (key !== receiptKey(current, intent)) return
      const request = posting.get(key)
      let pending = request?.value === value ? request.pending : null
      // A replacement SDK instance may wait for the outcome, but private links
      // belong only to the original instance.
      if (pending && request.localKey !== draftKey.value) {
        pending = pending.then(({ saved }) => ({ saved }))
      }
      if (!pending && waitForPost && current.embedded && !local) {
        observed = { key, value }
        pending = withPaymentLock(key, intent, () => ({ saved: readSession(key) === completionMarker(intent) }))
      }
      // Autosave may have been turned off since the interrupted submission.
      const answers = config.value.auto_save ? data : paymentFields(id, intent, data.payment_status)
      return { key, value, data: answers, receipt, pending }
    } catch {
      // Storage may be disabled in an embedded form.
    }
  }

  function discard(record, completedIntent) {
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
      if (completedIntent) {
        // Only queued documents need the outcome. Replace the receipt while
        // holding the lock, then queue cleanup behind them. A reset just removes it.
        const marker = completionMarker(completedIntent)
        try {
          window.sessionStorage.setItem(key, marker)
          if (withPaymentLock(key, completedIntent, () => discard({ key, value: marker }))) return
        } catch {
          // A full store can still allow removal.
        }
      }
      window.sessionStorage.removeItem(key)
    } catch {
      // Storage access can change during the request.
    }
  }

  function hasSavedPayment(key, intent) {
    try {
      return JSON.parse(window.localStorage.getItem(key))?.stripe_payment_intent_id === intent
    } catch {
      return false
    }
  }

  function paymentFields(id, intent, status) {
    return { [id]: intent, stripe_payment_intent_id: intent, payment_status: status }
  }

  function storeSnapshot(key, answers, payment, previous) {
    let value
    if (config.value.auto_save) {
      try {
        value = JSON.stringify({ ...answers, submission_hash: undefined, ...payment })
      } catch {
        // A non-serializable answer can still fall back to the receipt alone.
      }
    }
    if (!value || !store(key, value)) {
      value = JSON.stringify(payment)
      // If the browser blocks both stores, still cover same-document remounts.
      if (!store(key, value)) memoryOnly.set(key, value)
    }
    if (previous && previous.value !== value) discard(previous)
    return value
  }

  function remember(answers, receipt, retry) {
    const current = context()
    if (!current) return
    const { id } = current
    const intent = answers.stripe_payment_intent_id
    if (typeof intent !== 'string' || !intent.startsWith('pi_') || answers[id] !== intent ||
      !['processing', 'succeeded'].includes(answers.payment_status)) return

    const key = receiptKey(current, intent)
    if (current.embedded && retry && sessionKey !== key) throw new Error('This payment is no longer available for retry.')
    sessionKey = key
    const localKey = draftKey.value
    const payment = paymentFields(id, intent, answers.payment_status)
    // Never persist the client secret, retired hash or submission response.
    if (receipt?.id === intent) payment._stripeReceipt = { amount: receipt.amount, currency: receipt.currency }
    // Publish a new payment immediately, even before a pending partial save.
    // A retry must never recreate a receipt another document already consumed.
    const previous = readRecord(current, key)
    const value = current.embedded && retry ? previous?.value : storeSnapshot(key, answers, payment, previous)
    // A retry can write to sessionStorage while its original history copy remains.
    let inHistory = !!value && readHistoryRecord(key) === value

    // Only a remount awaiting this exact request can receive its private links.
    let settle
    const pending = new Promise(resolve => { settle = resolve })
    const request = { value, pending, localKey, embedded: current.embedded, refresh, finish }
    let locked = false
    if (current.embedded) {
      if (value) observed = { key, value }
      let grant
      const ready = new Promise(resolve => { grant = resolve })
      const lock = withPaymentLock(key, intent, () => {
        locked = true
        grant()
        return pending
      })
      // Wait for the grant before posting. If access is denied, the lock
      // request settles instead and we still check the receipt locally.
      if (lock) request.ready = Promise.race([ready, lock])
    }
    posting.set(key, request)
    return request

    function refresh(submitted) {
      const update = config.value.auto_save && (submitted !== answers || retry)
      if (!current.embedded && !update) return
      const record = read()
      if (posting.get(key) !== request || record?.key !== key || record.value !== request.value ||
        record.data.stripe_payment_intent_id !== intent || submitted.stripe_payment_intent_id !== intent || submitted[id] !== intent) {
        if (current.embedded) throw new Error('This payment is no longer available for retry.')
        return
      }
      if (!update) return
      request.value = storeSnapshot(key, submitted, payment, record)
      inHistory = readHistoryRecord(key) === request.value
    }

    function finish(saved, rejected, result) {
      if (saved && inHistory) completedHistoryIntents.add(intent)
      if (posting.get(key) === request) {
        posting.delete(key)
        // A definitive 422 may have restored the regular, editable draft.
        if (saved || (rejected && hasSavedPayment(localKey, intent))) {
          discard({ key, value: request.value }, saved && locked && intent)
        }
      }
      settle({ saved, submissionId: result?.submission_id, pdfDownloadUrl: result?.pdf_download_url })
    }
  }

  return { beginSession, read, remember, discard }
}
