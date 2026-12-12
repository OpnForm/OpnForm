// Field IDs can be any string. Keep the receipt out of the answer namespace
// both in memory and on disk. Existing drafts are plain answer objects.
export const draftReceipt = Symbol('payment receipt')

export function serializeDraft(data) {
  const receipt = data?.[draftReceipt]
  return JSON.stringify(receipt ? [data, receipt] : data)
}

export function parseDraft(value) {
  const stored = JSON.parse(value)
  if (!Array.isArray(stored)) return stored
  const [answers, receipt] = stored
  return { ...answers, [draftReceipt]: receipt }
}

// A text field can legitimately use the name of a Stripe transport field.
// Only a matching payment block identifies a payment in the answers.
export function paymentIntent(config, answers) {
  const intent = answers?.stripe_payment_intent_id
  if (typeof intent !== 'string' || !intent.startsWith('pi_')) return
  const block = config?.properties?.find(field => field?.type === 'payment')
  if (block && answers[block.id] === intent) return intent
}
