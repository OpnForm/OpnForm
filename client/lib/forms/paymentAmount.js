export function parsePaymentAmount(value) {
  const text = String(value ?? '').replace(/<[^>]*>/g, '').replace(/,/g, '')
  const amount = Number(text.match(/-?\d+(?:\.\d+)?/)?.[0])
  return amount > 0 ? amount : 0
}

// Match CreatePaymentIntentRequest: resolve mentions from the raw submission,
// not the debounced or formatted answers displayed by the renderer.
export function matchesPaymentAmount(block, answers, receipt, isLaterField) {
  const currency = String(block.currency ?? '').toUpperCase()
  const template = document.createElement('template')
  template.innerHTML = String(block.amount ?? '')
  const mentions = template.content.querySelectorAll('span[mention]')
  // Older records have no receipt. Only fixed amounts are bound by the recovery key.
  if (receipt.amount == null && !mentions.length) return true
  if (!currency || currency !== String(receipt.currency ?? '').toUpperCase()) return false
  if (!Number.isInteger(receipt.amount) || receipt.amount <= 0) return false
  for (const mention of mentions) {
    const id = mention.getAttribute('mention-field-id')
    // Only intermediate navigation may defer the comparison until final submission.
    if (isLaterField?.(id)) return true
    // The intent endpoint trims strings and converts empty strings to null.
    const answer = typeof answers[id] === 'string' ? answers[id].trim() : answers[id]
    const value = answer == null || answer === '' ? mention.getAttribute('mention-fallback') : answer
    mention.replaceWith(Array.isArray(value) ? value.join(', ') : String(value ?? ''))
  }
  // Match MentionParser::domToText so separate lines cannot become one number.
  for (const element of template.content.querySelectorAll('div, p, br, h1, h2, h3, h4, h5, h6, ul, ol, li')) {
    element.before('\n')
    element.after('\n')
  }
  const amount = parsePaymentAmount(template.content.textContent)
  // Keep the zero-decimal list in sync with FormPaymentController::toMinorUnits.
  const zeroDecimal = ['JPY', 'KRW', 'VND'].includes(currency)
  // Shift the decimal point before rounding (10.075 * 100 is 1007.4999999999999).
  const minorUnits = Math.round(zeroDecimal ? amount : Number(`${amount}e2`))
  return minorUnits > 0 && minorUnits === receipt.amount
}
