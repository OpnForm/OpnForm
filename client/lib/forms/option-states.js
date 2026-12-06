import { conditionsMet } from './FormLogicConditionChecker.js'
import { fieldsHiddenByLogic } from './hidden-by-logic.js'

/**
 * Each option of a select or multi-select, and its "Other" choice, is at any moment available,
 * closed (shown greyed out, with an optional note such as "Full") or hidden. Only available ones can
 * be chosen. An option starts in its default state and may have one logic rule: an option available
 * by default can be hidden or closed, a hidden one shown, a closed one opened.
 * Keep in sync with FormOptionStates in the API.
 */
export const OPTION_AVAILABLE = 'available'
export const OPTION_CLOSED = 'closed'
export const OPTION_HIDDEN = 'hidden'

// The actions a rule may take, by the option's default state, and the state each leads to
export const OPTION_ACTIONS = {
  [OPTION_AVAILABLE]: ['hide-option', 'close-option'],
  [OPTION_HIDDEN]: ['show-option'],
  [OPTION_CLOSED]: ['open-option'],
}
const ACTION_STATES = {
  'hide-option': OPTION_HIDDEN,
  'close-option': OPTION_CLOSED,
  'show-option': OPTION_AVAILABLE,
  'open-option': OPTION_AVAILABLE,
}

const SELECT_TYPES = ['select', 'multi_select']

export function defaultOptionState(option) {
  if (option?.default_state === OPTION_HIDDEN) return OPTION_HIDDEN
  if (option?.default_state === OPTION_CLOSED) return OPTION_CLOSED
  return OPTION_AVAILABLE
}

/**
 * The option's state for these answers.
 * @param {Object} option - An option, or a field's other_option
 * @param {Object} data - The answers that count, with the computed variables' values
 * @param {Array} properties - The form's fields
 */
export function optionState(option, data, properties = []) {
  const state = defaultOptionState(option)
  const action = option?.logic?.actions?.[0]
  if (!option?.logic?.conditions || !OPTION_ACTIONS[state].includes(action)) return state
  return conditionsMet(option.logic.conditions, data, properties) ? ACTION_STATES[action] : state
}

function fieldOptions(field) {
  return field?.[field.type]?.options ?? field?.options ?? []
}

/** Whether the field has "Other": the respondent's own answer. */
export function allowsOther(field) {
  return field?.allow_creation === true
}

/** Whether any option of the field, or its Other, may be anything but available. */
export function hasOptionStates(field) {
  if (!SELECT_TYPES.includes(field?.type)) return false
  const varies = option => defaultOptionState(option) !== OPTION_AVAILABLE || !!option?.logic?.conditions
  return fieldOptions(field).some(varies) || (allowsOther(field) && varies(field.other_option))
}

/**
 * The states of the field's options, by option name, and of its Other (null without Other).
 */
export function fieldOptionStates(field, data, properties = []) {
  const options = {}
  for (const option of fieldOptions(field)) {
    if (option?.name !== undefined && option?.name !== null) options[option.name] = optionState(option, data, properties)
  }
  return {
    options,
    other: allowsOther(field) ? optionState(field.other_option, data, properties) : null,
  }
}

function answerList(field, value) {
  if (value === null || value === undefined || value === '') return []
  if (field.type === 'multi_select') return Array.isArray(value) ? value : [value]
  return [value]
}

/**
 * The chosen answers that cannot be chosen now: unavailable options, and the respondent's own answer
 * while Other is unavailable. An own answer is one that is no option at all, hidden ones included.
 */
export function unavailableAnswers(field, value, states) {
  return answerList(field, value).filter((answer) => {
    if (Object.prototype.hasOwnProperty.call(states.options, answer)) return states.options[answer] !== OPTION_AVAILABLE
    return states.other !== null && states.other !== OPTION_AVAILABLE
  })
}

/**
 * The answers without the choices that cannot be chosen now, as the form takes them away. Taking a
 * choice away can change other options' states, so this repeats until nothing changes; each round
 * takes away all it finds at once, and what is taken away never comes back by itself. Fields logic
 * hides are left alone, as their answers count for nothing; they are settled when shown again.
 *
 * @param {Array} properties - The form's fields
 * @param {Object} values - The answers, by field id
 * @param {Function} withComputedValues - Adds the computed variables' values to answers
 * @returns {{values: Object, removed: Object}} The answers left, and what was taken away, by field id
 */
export function settleOptionAnswers(properties, values, withComputedValues = data => data) {
  const fields = (properties || []).filter(hasOptionStates)
  const removed = {}
  if (fields.length === 0) return { values, removed }

  let current = values
  // Each round takes at least one answer away, so this ends; the bound is only a safeguard
  for (let round = 0; round < 1000; round++) {
    const hidden = fieldsHiddenByLogic(properties, current, withComputedValues)
    const counted = { ...current }
    for (const id of hidden) delete counted[id]
    const data = withComputedValues(counted)
    let next = null
    for (const field of fields) {
      if (hidden.includes(field.id)) continue
      const value = current[field.id]
      const gone = unavailableAnswers(field, value, fieldOptionStates(field, data, properties))
      if (gone.length === 0) continue
      next = next ?? { ...current }
      next[field.id] = field.type === 'multi_select'
        ? answerList(field, value).filter(answer => !gone.includes(answer))
        : null
      removed[field.id] = [...(removed[field.id] ?? []), ...gone]
    }
    if (!next) break
    current = next
  }

  return { values: current, removed }
}
