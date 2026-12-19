<template>
  <OptionSelectorInput
    :options="availableOptions"
    v-model="selectedOption"
    :multiple="false"
    :disabled="false"
    :clearable="true"
    :columns="availableOptions.length"
    name="field_state"
  />
</template>

<script setup>
import { computed } from 'vue'
import { canBeInternal } from '~/lib/forms/internal-fields.js'

const props = defineProps({
  field: {
    type: Object,
    required: true
  },
  canBeDisabled: {
    type: Boolean,
    default: true
  },
  canBeRequired: {
    type: Boolean,
    default: true
  },
  canBeHidden: {
    type: Boolean,
    default: true
  }
})
const emit = defineEmits(['update:field'])

const options = [
  {
    name: 'required',
    label: 'Required',
    icon: 'ph:asterisk-bold',
    selectedIcon: 'ph:asterisk-bold',
    iconClass: (isActive) => isActive ? 'text-red-500' : '',
  },
  {
    name: 'hidden',
    label: 'Hidden',
    icon: 'heroicons:eye',
    selectedIcon: 'heroicons:eye-slash-solid',
  },
  {
    name: 'disabled',
    label: 'Disabled',
    icon: 'heroicons:lock-open',
    selectedIcon: 'heroicons:lock-closed-solid',
  },
  {
    name: 'internal',
    label: 'Internal',
    icon: 'heroicons:user-group',
    selectedIcon: 'heroicons:user-group-solid',
    tooltip: 'Only your team fills it in, from the submissions table or the API. Respondents never see it.',
  }
]

const availableOptions = computed(() => {
  return options.filter(option => {
    if (option.name === 'disabled') return props.canBeDisabled
    if (option.name === 'required') return props.canBeRequired
    if (option.name === 'hidden') return props.canBeHidden
    // A field made internal before it could not be keeps the option, to be switched off
    if (option.name === 'internal') return props.canBeHidden && (canBeInternal(props.field) || !!props.field.internal)
    return true
  })
})

const selectedOption = computed({
  get() {
    // Only one can be true at a time, priority: required > internal > hidden > disabled
    if (props.field.required) return 'required'
    if (props.field.internal) return 'internal'
    if (props.field.hidden) return 'hidden'
    if (props.field.disabled) return 'disabled'
    return null
  },
  set(optionName) {
    // Reset all
    props.field.required = false
    props.field.hidden = false
    props.field.disabled = false
    props.field.internal = false
    // Apply business logic
    if (optionName === 'required') {
      props.field.required = true
      props.field.hidden = false
    } else if (optionName === 'hidden') {
      props.field.hidden = true
      props.field.required = false
      props.field.disabled = false
      props.field.generates_uuid = false
      props.field.generates_auto_increment_id = false
    } else if (optionName === 'internal') {
      // Internal fields are hidden from respondents; the team fills them in. Logic, which acts on
      // what respondents see, has nothing to do: a Show Block rule would only drop the team's answer.
      props.field.internal = true
      props.field.hidden = true
      props.field.logic = null
      props.field.generates_uuid = false
      props.field.generates_auto_increment_id = false
    } else if (optionName === 'disabled') {
      props.field.disabled = true
      props.field.hidden = false
    }
    emit('update:field', { ...props.field })
  }
})
</script>