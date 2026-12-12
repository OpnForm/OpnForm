function paymentText(html) {
  // MentionParser decodes the serialized HTML, then parses it a second time.
  // Keep rich answers in an inert template, including any resources or scripts.
  const entities = { '&lt;': '<', '&gt;': '>', '&amp;': '&', '&quot;': '"', '&nbsp;': '\u00a0' }
  const template = document.createElement('template')
  template.innerHTML = html.replace(/&(?:lt|gt|amp|quot|nbsp);/g, entity => entities[entity])
  // libxml treats script and style contents as CDATA, which domToText skips.
  for (const element of template.content.querySelectorAll('script, style')) element.remove()
  for (const element of template.content.querySelectorAll('div, p, br, h1, h2, h3, h4, h5, h6, ul, ol, li')) {
    element.before('\n')
    element.after('\n')
  }
  return template.content.textContent
}

export function parsePaymentAmount(value) {
  const html = String(value ?? '')
  const raw = import.meta.client && /[<&]/.test(html) ? paymentText(html) : html.replace(/<[^>]*>/g, '')
  // PHP trim and array_filter drop an exact "0" line, but keep "0.00" and NBSP.
  const text = raw.split(/\\n|\n/)
    .filter(line => !/^[ \t\r\v]*0[ \t\r\v]*$/.test(line))
    .join('\n').replace(/,/g, '')
  const amount = Number(text.match(/-?\d+(?:\.\d+)?/)?.[0])
  return amount > 0 ? amount : 0
}

function paymentMention(answer, fallback) {
  // The intent endpoint trims strings and converts empty strings to null.
  if (typeof answer === 'string') answer = answer.trim()
  if (answer == null || answer === '') return fallback ?? ''
  if (typeof answer === 'boolean') return answer ? 'Yes' : 'No'
  if (typeof answer !== 'object') return String(answer)

  // MentionParser uses implode for lists and associative arrays (matrix rows).
  // Only top-level booleans get labels. Inside an array PHP casts them to strings.
  return Object.values(answer).map(value => {
    if (typeof value === 'boolean') return value ? '1' : ''
    return typeof value === 'string' ? value.trim() : value
  }).join(', ')
}

function amountTemplate(block) {
  const template = document.createElement('template')
  template.innerHTML = String(block.amount ?? '')
  return template
}

// Drafts saved before receipts were introduced cannot prove a dynamic total.
export function missingPaymentAmount(block, receipt) {
  return !!receipt && (receipt.amount == null || !receipt.currency) &&
    !!amountTemplate(block).content.querySelector('span[mention]')
}

// Match CreatePaymentIntentRequest: resolve mentions from the raw submission,
// not the debounced or formatted answers displayed by the renderer.
export function matchesPaymentAmount(block, answers, receipt, isLaterField) {
  const currency = String(block.currency ?? '').toUpperCase()
  const template = amountTemplate(block)
  const mentions = template.content.querySelectorAll('span[mention]')
  // Older records have no receipt. Only fixed amounts are bound by the recovery key.
  if (receipt.amount == null && !mentions.length) return true
  if (!currency || currency !== String(receipt.currency ?? '').toUpperCase()) return false
  if (!Number.isInteger(receipt.amount) || receipt.amount <= 0) return false
  for (const mention of mentions) {
    const id = mention.getAttribute('mention-field-id')
    // Only intermediate navigation may defer the comparison until final submission.
    if (isLaterField?.(id)) return true
    mention.replaceWith(paymentMention(answers[id], mention.getAttribute('mention-fallback')))
  }
  const amount = parsePaymentAmount(template.innerHTML)
  // Keep the zero-decimal list in sync with FormPaymentController::toMinorUnits.
  const zeroDecimal = ['JPY', 'KRW', 'VND'].includes(currency)
  // Shift the decimal point before rounding (10.075 * 100 is 1007.4999999999999).
  const minorUnits = Math.round(zeroDecimal ? amount : Number(`${amount}e2`))
  return minorUnits > 0 && minorUnits === receipt.amount
}
