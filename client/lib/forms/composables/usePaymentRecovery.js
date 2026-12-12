// A full reload loses the original POST's outcome. Keep its payment separate
// from shared drafts so neither another tab nor a fresh answer inherits it.
const posting = new Map()

export function usePaymentRecovery(config, draftKey) {
  function context() {
    if (import.meta.server) return
    const block = config.value?.properties?.find(field => field?.type === 'payment')
    if (!block) return
    const key = JSON.stringify(['opnform-payment', draftKey.value, config.value.slug, block.id,
      block.stripe_account_id, block.amount, block.currency])
    return { key, id: block.id }
  }

  function read() {
    const current = context()
    if (!current) return
    try {
      const { key, id } = current
      const value = window.sessionStorage.getItem(key)
      if (!value) return
      const { _stripeReceipt: receipt, ...data } = JSON.parse(value)
      const intent = data.stripe_payment_intent_id
      if (typeof intent !== 'string' || !intent.startsWith('pi_') || data[id] !== intent) return
      return { key, value, data, receipt, pending: posting.get(key) }
    } catch {
      // Storage may be disabled in an embedded form.
    }
  }

  function discard(record) {
    if (!record) return
    const { key, value } = record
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

  function remember(answers, receipt) {
    const current = context()
    if (!current) return
    const { key, id } = current
    const intent = answers.stripe_payment_intent_id
    if (typeof intent !== 'string' || !intent.startsWith('pi_') || answers[id] !== intent ||
      !['processing', 'succeeded'].includes(answers.payment_status)) return

    const localKey = draftKey.value
    const data = config.value.auto_save ? { ...answers } : {
      [id]: intent, stripe_payment_intent_id: intent, payment_status: answers.payment_status,
    }
    delete data.submission_hash
    try {
      // Only Stripe's minor-unit amount and currency belong here, never the
      // client secret or the answers used to calculate a dynamic amount.
      if (receipt?.id === intent) data._stripeReceipt = { amount: receipt.amount, currency: receipt.currency }
      const value = JSON.stringify(data)
      window.sessionStorage.setItem(key, value)
      // A same-document remount can still observe the original request.
      let settle
      const pending = new Promise(resolve => { settle = resolve })
      posting.set(key, pending)
      return (saved, rejected) => {
        if (posting.get(key) === pending) {
          posting.delete(key)
          // A definitive 422 may have restored the regular, editable draft.
          // Keep the fallback if autosave was disabled or the slot was taken.
          if (saved || (rejected && hasSavedPayment(localKey, intent))) discard({ key, value })
        }
        settle(saved)
      }
    } catch {
      // A storage failure must not block submission after a charge.
    }
  }

  return { read, remember, discard }
}
