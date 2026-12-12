import { hash } from '~/lib/utils.js'

// A full reload loses the original POST's outcome. Keep its payment separate
// from shared drafts so neither another tab nor a fresh answer inherits it.
const posting = new Map()
const memoryOnly = new Map()
// A late success cannot replace an inactive history entry. Keep only the
// intent ID for this document so Back can retire that entry when it returns.
const completedHistoryIntents = new Set()

// Separate SDK documents share sessionStorage but not the posting Map. Queue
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
    return { key, id: block.id, sdk: Array.isArray(scope) }
  }

  // If access is revoked during the wait, the respondent can still resume
  // the receipt they saw. A successful read, including a removal, wins.
  let observed
  function readSession(key) {
    try {
      return window.sessionStorage.getItem(key)
    } catch {
      if (observed?.key === key) return observed.value
    }
  }

  function read({ waitForPost = false } = {}) {
    if (waitForPost) observed = null
    const current = context()
    if (!current) return
    try {
      const { key, id } = current
      const local = memoryOnly.get(key) ?? readHistoryRecord(key)
      const value = local ?? readSession(key)
      if (!value) return
      const { _stripeReceipt: receipt, ...data } = JSON.parse(value)
      const intent = data.stripe_payment_intent_id
      if (typeof intent !== 'string' || !intent.startsWith('pi_') || data[id] !== intent) return
      const request = posting.get(key)
      let pending = request?.value === value ? request.pending : null
      // A replacement SDK instance may wait for the outcome, but private links
      // belong only to the original instance.
      if (pending && request.localKey !== draftKey.value) {
        pending = pending.then(({ saved }) => ({ saved }))
      }
      if (!pending && waitForPost && current.sdk && !local) {
        observed = { key, value }
        pending = withPaymentLock(key, intent, () => ({ saved: readSession(key) === null }))
      }
      // Autosave may have been turned off since the interrupted submission.
      const answers = config.value.auto_save ? data : paymentFields(id, intent, data.payment_status)
      return { key, value, data: answers, receipt, pending }
    } catch {
      // Storage may be disabled in an embedded form.
    }
  }

  function discard(record) {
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
      if (window.sessionStorage.getItem(key) === value) window.sessionStorage.removeItem(key)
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

  function remember(answers, receipt) {
    const current = context()
    if (!current) return
    const { key, id } = current
    const intent = answers.stripe_payment_intent_id
    if (typeof intent !== 'string' || !intent.startsWith('pi_') || answers[id] !== intent ||
      !['processing', 'succeeded'].includes(answers.payment_status)) return

    const localKey = draftKey.value
    const payment = paymentFields(id, intent, answers.payment_status)
    // Never persist the client secret, retired hash or submission response.
    if (receipt?.id === intent) payment._stripeReceipt = { amount: receipt.amount, currency: receipt.currency }
    const value = storeSnapshot(key, answers, payment, read())
    // A retry can write to sessionStorage while its original history copy remains.
    let inHistory = readHistoryRecord(key) === value

    // Only a remount awaiting this exact request can receive its private links.
    let settle
    const pending = new Promise(resolve => { settle = resolve })
    const request = { value, pending, localKey, sdk: current.sdk, refresh, finish }
    if (current.sdk) withPaymentLock(key, intent, () => pending)
    posting.set(key, request)
    return request

    function refresh(submitted) {
      if (!config.value.auto_save || posting.get(key) !== request) return
      const previous = read()
      if (previous?.key !== key || previous.value !== request.value) return
      request.value = storeSnapshot(key, submitted, payment, previous)
      inHistory = readHistoryRecord(key) === request.value
    }

    function finish(saved, rejected, result) {
      if (saved && inHistory) completedHistoryIntents.add(intent)
      if (posting.get(key) === request) {
        posting.delete(key)
        // A definitive 422 may have restored the regular, editable draft.
        if (saved || (rejected && hasSavedPayment(localKey, intent))) {
          discard({ key, value: request.value })
        }
      }
      settle({ saved, submissionId: result?.submission_id, pdfDownloadUrl: result?.pdf_download_url })
    }
  }

  return { read, remember, discard }
}
