/**
 * Exclusive options of a multi-select, such as "None of the above": choosing one unticks every other
 * answer, Other's included, and choosing any other answer unticks it.
 * Keep in sync with the server's check in AnswerFormRequest.
 */

/**
 * The names of a field's exclusive options.
 * @param {Object} field - A form property
 * @returns {Set<string>}
 */
export function exclusiveOptionNames(field) {
  if (field?.type !== 'multi_select') return new Set()
  const options = field.multi_select?.options ?? field.options ?? []
  return new Set(options.filter(option => option?.exclusive === true).map(option => option.name))
}

/**
 * The answers once the exclusive options have had their effect on a change.
 * @param {Array|null} previous - The answers before the change
 * @param {Array|null} next - The answers after the change
 * @param {Set<string>} exclusive - The names of the field's exclusive options
 * @returns {Array|null} next itself if nothing is unticked, otherwise a new array
 */
export function applyExclusiveOptions(previous, next, exclusive) {
  if (!Array.isArray(next) || exclusive.size === 0) return next
  const before = new Set(Array.isArray(previous) ? previous : [])
  const added = next.filter(value => !before.has(value))
  if (added.length === 0) return next

  // Choosing an exclusive option leaves it alone (the last one, if several arrive at once)
  const addedExclusive = added.filter(value => exclusive.has(value))
  if (addedExclusive.length > 0) {
    const kept = addedExclusive[addedExclusive.length - 1]
    return next.length === 1 ? next : [kept]
  }

  // Choosing anything else unticks the exclusive options
  const others = next.filter(value => !exclusive.has(value))
  return others.length === next.length ? next : others
}
