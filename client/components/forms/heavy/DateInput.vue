<template>
  <InputWrapper v-bind="inputWrapperProps">
    <template #label>
      <slot name="label" />
    </template>

    <div class="relative">
      <UPopover
        v-model:open="pickerOpen"
        arrow
        :disabled="props.disabled"
        :content="{ side: 'bottom', align: 'center', 'aria-label': [props.label || props.accessibleLabel, $t('forms.dateInput.select')].filter(Boolean).join(' — ') }"
      >
        <button
          :id="props.id || props.name"
          ref="triggerButton"
          type="button"
          class="overflow-hidden"
          :class="ui.input({ class: props.ui?.slots?.input, isOpen: pickerOpen })"
          :disabled="props.disabled"
          :aria-expanded="pickerOpen"
          :aria-invalid="hasError || undefined"
          :aria-describedby="descriptionIds"
          :aria-label="[props.label || props.accessibleLabel, formattedDatePreview ? $t('forms.dateInput.selected', { date: formattedDatePreview }) : $t('forms.dateInput.select')].filter(Boolean).join(' — ')"
          @keydown="handleTriggerKeydown"
        >
          <div class="flex items-stretch min-w-0"
            :class="{ 'pe-10': fromDate && !props.disabled }">
            <div
              class="grow min-w-0 flex items-center gap-x-2"
              :class="ui.inner({ class: props.ui?.slots?.inner })"
            >
              <Icon
                name="heroicons:calendar-20-solid"
                class="w-4 h-4 shrink-0"
                dynamic
              />
              <div class="grow truncate overflow-hidden flex items-center">
                <p
                  v-if="formattedDatePreview"
                  class="grow truncate"
                >
                  {{ formattedDatePreview }}
                </p>
                <p
                  v-else
                  class="text-transparent"
                >
                  -
                </p>
              </div>
            </div>
          </div>
        </button>

        <template #content>
          <div @keydown.capture="handlePickerKeydown">
            <DatePicker
              :key="props.dateRange"
              ref="datePicker"
              v-model="modeledValue"
              :model-modifiers="{ range: props.dateRange }"
              class="rounded-md"
              :mode="props.withTime ? 'dateTime' : 'date'"
              :is24hr="props.timeFormat == '24'"
              is-required
              borderless
              :min-date="minDate"
              :max-date="maxDate"
              :is-dark="props.isDark"
              color="form"
              :locale="props.locale"
              @update:model-value="updateModelValue"
              :style="datePickerStyles"
            >
              <template v-for="(navigation, slot) in calendarNavigation" #[slot]>
                <Icon :name="navigation.icon" class="size-6 rtl:-scale-x-100" aria-hidden="true" />
                <span class="sr-only">{{ translateUi(navigation.label) }}</span>
              </template>
            </DatePicker>
          </div>
        </template>
      </UPopover>
      <button
        v-if="fromDate && !props.disabled"
        type="button"
        class="absolute inset-y-px end-px rounded-e-[inherit]"
        :class="ui.clearButton({ class: props.ui?.slots?.clearButton })"
        :aria-label="[props.label || props.accessibleLabel, $t('forms.dateInput.clear')].filter(Boolean).join(' — ')"
        @click="clear"
        @keydown="handleClearKeydown"
      >
        <Icon
          name="heroicons:x-mark-20-solid"
          class="w-5 h-5 text-neutral-500"
          width="2em"
          dynamic
        />
      </button>
    </div>

    <template v-if="$slots.help" #help>
      <slot name="help" />
    </template>
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </InputWrapper>
</template>

<script setup>
import { inputProps, useFormInput } from '../useFormInput.js'
import { getCurrentInstance, nextTick } from 'vue'
import { DatePicker } from 'v-calendar'
import { useLocale } from '@nuxt/ui/composables/useLocale'
import 'v-calendar/dist/style.css'
import { format, startOfDay, endOfDay } from 'date-fns'
import { tailwindcssPaletteGenerator } from '~/lib/colors.js'
import { dateInputTheme } from '~/lib/forms/themes/date-input.theme.js'

const props = defineProps({
  ...inputProps,
  withTime: { type: Boolean, default: false },
  dateRange: { type: Boolean, default: false },
  disablePastDates: { type: Boolean, default: false },
  disableFutureDates: { type: Boolean, default: false },
  dateFormat: { type: String, default: 'dd/MM/yyyy' },
  timeFormat: { type: String, default: '24' },
  outputDateFormat: { type: String, default: 'yyyy-MM-dd\'T\'HH:mm:ssXXX' },
  isDark: { type: Boolean, default: false }
})

const {
  ui,
  compVal,
  inputWrapperProps,
  hasError,
  descriptionIds
} = useFormInput(props, getCurrentInstance(), {
  variants: dateInputTheme
})
const { t: translateUi } = useLocale()
const calendarNavigation = {
  'header-prev-button': { icon: 'i-heroicons-chevron-left', label: 'calendar.prevMonth' },
  'header-next-button': { icon: 'i-heroicons-chevron-right', label: 'calendar.nextMonth' },
  'nav-prev-button': { icon: 'i-heroicons-chevron-left', label: 'pagination.prev' },
  'nav-next-button': { icon: 'i-heroicons-chevron-right', label: 'pagination.next' },
}
const fromDate = ref(null)
const toDate = ref(null)
const triggerButton = ref(null)
const datePicker = ref(null)
const pickerOpen = ref(false)

const twColors = computed(() => {
  return tailwindcssPaletteGenerator(props.color).primary
})

const datePickerStyles = computed(() => {
  if (!twColors.value) {
    return {}
  }
  const styles = {}
  for (const shade in twColors.value) {
    styles[`--vc-accent-${shade}`] = twColors.value[shade]
  }
  return styles
})

const writeSelection = (start, end = null) => {
  if (fromDate.value === start && toDate.value === end) return
  fromDate.value = start
  toDate.value = end
  compVal.value = props.dateRange ? [start, end] : start
}

const modeledValue = computed({
  get () {
    return props.dateRange ? { start: fromDate.value, end: toDate.value } : fromDate.value
  },
  set (value) {
    const start = props.dateRange ? value?.start : value
    const end = props.dateRange ? value?.end : null
    writeSelection(
      start == null ? null : format(start, props.outputDateFormat),
      end == null ? null : format(end, props.outputDateFormat),
    )
  }
})

const updateModelValue = () => {
  if (!props.withTime && !props.dateRange && modeledValue.value) {
    pickerOpen.value = false
    // Return focus to trigger button after selection
    returnFocusToTrigger()
  }
}


const minDate = computed(() => {
  if (props.disablePastDates) {
    return startOfDay(new Date())
  }
  return undefined
})
const maxDate = computed(() => {
  if (props.disableFutureDates) {
    return endOfDay(new Date())
  }
  return undefined
})
const handleCompValChange = () => {
  if (compVal.value) {
    if (Array.isArray(compVal.value)) {
      fromDate.value = compVal.value[0] ?? null
      toDate.value = compVal.value[1] ?? null
    } else {
      fromDate.value = compVal.value
    }
  }
}

const setInputColor = () => {
  if (triggerButton.value) {
    triggerButton.value.style.setProperty('--tw-ring-color', props.color)
    triggerButton.value.style.setProperty('--form-color', props.color)
    triggerButton.value.style.setProperty('--form-focus-color', hasError.value ? 'var(--color-red-500)' : props.color)
    triggerButton.value.style.setProperty('--bg-form-color', props.color)
  }
}

const clear = () => {
  writeSelection(null)
  pickerOpen.value = false
  // Return focus to trigger button after clearing
  returnFocusToTrigger()
}

// Focus management helpers
const returnFocusToTrigger = () => {
  nextTick(() => {
    triggerButton.value?.focus()
  })
}

const handlePickerKeydown = (event) => {
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    pickerOpen.value = false
    returnFocusToTrigger()
    return
  }

  // v-calendar's header arrows also handle the native button keys on keydown.
  if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('.vc-header .vc-arrow')) {
    event.stopPropagation()
  }
}

const handleTriggerKeydown = (event) => {
  if (props.disabled) return

  switch (event.key) {
    case 'Escape':
      if (pickerOpen.value) {
        event.preventDefault()
        pickerOpen.value = false
      }
      break
    case 'Enter':
    case ' ':
      if (!pickerOpen.value) {
        event.preventDefault()
        pickerOpen.value = true
      }
      break
    case 'Backspace':
    case 'Delete':
      if (fromDate.value && !pickerOpen.value) {
        event.preventDefault()
        clear()
      }
      break
  }
}

const handleClearKeydown = (event) => {
  if (props.disabled || (event.key !== 'Enter' && event.key !== ' ')) return
  event.preventDefault()
  event.stopPropagation()
  clear()
}

const formattedDate = (value) => {
  if (props.withTime) {
    try {
      return format(new Date(value), props.dateFormat + (props.timeFormat == 12 ? ' p':' HH:mm'))
    } catch {
      console.error('Error formatting date')
      return ''
    }
  }
  try {
    return format(new Date(value), props.dateFormat)
  } catch {
    return ''
  }
}

const formattedDatePreview = computed(() => {
  if (!fromDate.value) return ''
  if (props.dateRange) {
    if (!toDate.value) return formattedDate(fromDate.value)
    return `${formattedDate(fromDate.value)} - ${formattedDate(toDate.value)}`
  }
  return formattedDate(fromDate.value)
})

watch([() => props.color, hasError], () => {
  setInputColor()
}, { immediate: true })

watch(() => props.dateRange, () => {
  if (fromDate.value || toDate.value) writeSelection(null)
})

watch(() => compVal.value, (val, oldVal) => {
  if (!oldVal) handleCompValChange()
}, { immediate: false })

onMounted(() => {
  handleCompValChange()
  setInputColor()
})
</script>

<style>
.vc-title {
  padding: 0px 4px;
  border-radius: 4px;
}

.vc-title:focus, .vc-title:hover {
  background: var(--vc-header-arrow-hover-bg) !important;
}
</style>
