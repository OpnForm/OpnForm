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
