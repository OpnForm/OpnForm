import { resolveFieldState } from './FormLogicPropertyResolver.js'

const has = (values, id) => Object.prototype.hasOwnProperty.call(values, id)

function without(values, ids) {
  const result = { ...values }
  for (const id of ids) delete result[id]
  return result
}

/**
 * Whether the field is hidden in the form to carry a value: a URL parameter, a default value or a
 * generated ID. Logic never shows it, so its answer is kept although respondents never see it.
 * Keep in sync with FormLogicPropertyResolver::carriesHiddenValue in the API.
 */
export function carriesHiddenValue(field) {
  if (!field?.hidden) return false
  if (field.generates_uuid || field.generates_auto_increment_id) return true
  const actions = field.logic?.actions
  return !(Array.isArray(actions) && actions.includes('show-block'))
}

/**
 * The ids of the fields the form's logic hides from a respondent with these answers. Their answers
 * count for nothing: the server neither validates nor keeps them, and the logic of other fields
 * does not see them, so a field that depends on a hidden field is decided as if that field had no
 * answer. Each round decides every field from the answers to the fields not hidden in the round
 * before, and from its own answer; a loop that never settles ends with the last round.
 * Keep in sync with FormLogicPropertyResolver::fieldsHiddenByLogic in the API.
 *
 * @param {Array} properties - The form's fields
 * @param {Object} values - The answers, by field id
 * @param {Function} withComputedValues - Adds the computed variables' values to answers
 */
export function fieldsHiddenByLogic(properties, values, withComputedValues = data => data) {
  const fields = (properties || []).filter(field =>
    field?.id && field.type && field.logic
    && !String(field.type).startsWith('nf-')
    && !carriesHiddenValue(field)
  )

  const fieldsById = new Map()
  for (const field of properties || []) {
    if (field?.id && !fieldsById.has(field.id)) fieldsById.set(field.id, field)
  }

  let hidden = []
  for (let round = 0; round <= fields.length; round++) {
    const visibleValues = without(values, hidden)
    const visibleData = withComputedValues(visibleValues)
    const next = fields.filter((field) => {
      const data = hidden.includes(field.id) && has(values, field.id)
        ? withComputedValues({ ...visibleValues, [field.id]: values[field.id] })
        : visibleData
      return resolveFieldState(field, data, fieldsById).hidden
    }).map(field => field.id)
    if (next.length === hidden.length && next.every((id, index) => id === hidden[index])) break
    hidden = next
  }

  return hidden
}

/**
 * The answers that count: those to fields the form's logic does not hide.
 */
export function answersCountedByLogic(properties, values, withComputedValues = data => data) {
  return without(values, fieldsHiddenByLogic(properties, values, withComputedValues))
}
