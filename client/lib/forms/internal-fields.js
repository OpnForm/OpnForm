// Fields the respondent alone can fill in: paying, signing, scanning a code, choosing a password.
const RESPONDENT_ONLY_TYPES = ['payment', 'signature', 'barcode', 'qrcode', 'password']

/**
 * Whether a field may be internal, filled in by the form's team only: a field that takes an
 * answer (not a layout block such as a page break or a text block), and one the team can fill in.
 */
export function canBeInternal(field) {
  const type = field?.type
  return typeof type === 'string' && !type.startsWith('nf-') && !RESPONDENT_ONLY_TYPES.includes(type)
}
