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

// Send the legacy Stripe fields only when they don't belong to the form.
// The payment block itself always carries the intent, even for a reserved name.
export function paymentFields(config, id, intent, status) {
  const fields = { stripe_payment_intent_id: intent, payment_status: status }
  for (const field of config?.properties ?? []) {
    if (field) delete fields[field.id]
  }
  if (id) fields[id] = intent
  return fields
}

export function paymentIntent(config, answers, id = config?.properties?.find(field => field?.type === 'payment')?.id) {
  const intent = id && answers?.[id]
  if (typeof intent !== 'string' || !intent.startsWith('pi_')) return
  if (answers.stripe_payment_intent_id === intent ||
    config?.properties?.some(field => field?.id === 'stripe_payment_intent_id')) return intent
}
