import { computed, toValue } from 'vue'
import FormLogicPropertyResolver from '~/lib/forms/FormLogicPropertyResolver.js'
import { fieldsHiddenByLogic } from '~/lib/forms/hidden-by-logic.js'
import { evaluateComputedVariables } from '~/composables/components/useParseMention.js'
import { fieldOptionStates, hasOptionStates } from '~/lib/forms/option-states.js'

/**
 * Centralized field state resolver for a form instance.
 * Required inputs: formDataRef, formRef (with properties), strategyRef.
 * Provides a big computed map to minimize recomputation and a getState(field) accessor.
 *
 * Fields are decided as the server decides them: the answers to fields the form's logic hides count
 * for nothing (see fieldsHiddenByLogic), nor do they count in the computed variables' values.
 *
 * Unified state shape:
 * { hidden, required, disabled, effectiveDisabled, hiddenIndicator }
 */
export function useFieldState(formDataRef, formRef, strategyRef) {
  // The answers that count, with the computed variables' values, and the fields logic hides
  const answers = computed(() => {
    const form = toValue(formRef) || {}
    const values = toValue(formDataRef) || {}
    const properties = form.properties || []
    const withComputedValues = data => ({ ...data, ...evaluateComputedVariables(form, data) })
    let hiddenByLogic = []
    try {
      hiddenByLogic = fieldsHiddenByLogic(properties, values, withComputedValues)
    } catch {
      hiddenByLogic = []
    }
    const counted = { ...values }
    for (const id of hiddenByLogic) delete counted[id]
    const computedValues = evaluateComputedVariables(form, counted)
    return {
      counted,
      data: { ...counted, ...computedValues },
      hiddenByLogic: new Set(hiddenByLogic),
      computedValues
    }
  })

  function resolveRawState(field) {
    try {
      const { data, hiddenByLogic } = answers.value
      const resolver = new FormLogicPropertyResolver(field, data, toValue(formRef)?.properties || [])
      return {
        hidden: hiddenByLogic.has(field.id) || !!resolver.isHidden(),
        required: !!resolver.isRequired(),
        disabled: !!resolver.isDisabled()
      }
    } catch {
      return {
        hidden: !!field?.hidden,
        required: !!field?.required,
        disabled: !!field?.disabled
      }
    }
  }

  function withDerived(raw, strategy) {
    const effectiveDisabled = strategy?.display?.disableFields === true
      ? true
      : (strategy?.display?.enableDisabledFields === true ? false : !!raw.disabled)
    const hiddenIndicator = !!(strategy?.display?.showHiddenFields === true && raw.hidden)
    return {
      hidden: raw.hidden,
      required: raw.required,
      disabled: raw.disabled,
      effectiveDisabled,
      hiddenIndicator
    }
  }

  // Big computed map keyed by field.id over formRef.properties
  const statesById = computed(() => {
    const form = toValue(formRef) || {}
    const strategy = toValue(strategyRef) || {}
    const properties = form?.properties || []
    const map = new Map()
    for (const field of properties) {
      if (!field || !field.id) continue
      const raw = resolveRawState(field)
      map.set(field.id, withDerived(raw, strategy))
    }
    return map
  })

  // The states of the options of each select field that has option rules, by field id, decided from
  // the answers that count (see option-states.js)
  const optionStatesById = computed(() => {
    const properties = toValue(formRef)?.properties || []
    const map = new Map()
    for (const field of properties) {
      if (!field?.id || !hasOptionStates(field)) continue
      try {
        map.set(field.id, fieldOptionStates(field, answers.value.data, properties))
      } catch {
        // A malformed rule leaves the options as they are
      }
    }
    return map
  })

  /**
   * Get the unified state for a given field; prefers precomputed map entry.
   */
  function getState(field) {
    const strategy = toValue(strategyRef) || {}
    if (field?.id && statesById.value.has(field.id)) return statesById.value.get(field.id)
    const raw = resolveRawState(field)
    return withDerived(raw, strategy)
  }

  return {
    getState,
    statesById,
    // The states of select fields' options and of their Other, by field id (see option-states.js)
    optionStatesById,
    // The answers that count: those to fields logic does not hide
    countedAnswers: computed(() => answers.value.counted),
    // The computed variables' values from the answers that count
    computedValues: computed(() => answers.value.computedValues)
  }
}
