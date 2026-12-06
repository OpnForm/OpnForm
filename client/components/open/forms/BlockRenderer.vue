<template>
  <ClientOnlyWrapper v-if="block && hasComponent" :client-only="clientOnlyVal" :key="'dyn-' + (block?.id || 'dyn')">
    <Suspense suspensible>
      <component
        :is="componentVal"
        v-bind="boundProps"
        @input-filled="$emit('input-filled', { blockId: block?.id })"
      />
      <template #fallback>
        <USkeleton class="w-full h-16 my-1.5" />
      </template>
    </Suspense>
    <div
      v-if="optionMessages.length"
      role="status"
      data-testid="option-notice"
      class="-mt-1 mb-3 rounded-md bg-neutral-100 px-3 py-2 text-sm text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300"
    >
      <p
        v-for="message in optionMessages"
        :key="message"
      >
        {{ message }}
      </p>
    </div>
    <template #fallback>
      <USkeleton class="w-full h-16 my-1.5" />
    </template>
  </ClientOnlyWrapper>
  <div v-else-if="block" :key="'static-' + (block?.id || 'static')">
    <div
      v-if="block.type === 'nf-text' && block.content"
      :id="block.id"
      tabindex="-1"
      :key="'text-' + block.id"
      class="nf-text w-full my-1.5 break-words whitespace-break-spaces"
      :class="[getFieldAlignClasses(block)]"
    >
      <TextBlock
        :content="block.content"
        :mentions-allowed="true"
        :form="form"
        :form-data="debouncedFormData"
        :computed-values="computedValues"
        :media="shouldInjectBetweenMedia ? block.image : null"
      />
    </div>
    <div
      v-else-if="block.type === 'nf-code' && block.content"
      :id="block.id"
      :key="'code-' + block.id"
      class="nf-code w-full px-2 my-1.5"
    >
      <div
        v-if="!allowCustomCodeExecution || disableCustomCodeExecution"
        class="rounded-lg border border-dashed bg-neutral-50 p-4 text-sm text-neutral-500"
      >
        Custom code is disabled in this view.
      </div>
      <div v-else v-html="block.content" />
    </div>
    <div
      v-else-if="block.type === 'nf-divider'"
      :id="block.id"
      :key="'divider-' + block.id"
      class="border-b my-4 w-full mx-2"
    />
    <div
      v-else-if="block.type === 'nf-image' && (isAdminPreview || (!isAdminPreview && block.image_block))"
      :id="block.id"
      :key="'image-' + block.id"
      class="my-4 w-full"
      :class="[getFieldAlignClasses(block)]"
      @dblclick="editFieldOptions"
    >
      <div
        v-if="!block.image_block"
        class="p-4 border border-dashed text-center"
      >
        <a
          href="#"
          class="text-blue-800 dark:text-blue-200"
          @click.prevent="editFieldOptions"
        >Open block settings to upload image.</a>
      </div>
      <img
        v-else
        :alt="block.name"
        :src="block.image_block"
        class="max-w-full inline-block"
        :class="roundedClass"
      >
    </div>
    <div
      v-else-if="block.type === 'nf-video' && (isAdminPreview || (!isAdminPreview && block.video_block))"
      :id="block.id"
      :key="'video-' + block.id"
      class="my-4 w-full"
      :class="[getFieldAlignClasses(block)]"
      @dblclick="editFieldOptions"
    >
      <div
        v-if="!block.video_block"
        class="p-4 border border-dashed text-center"
      >
        <a
          href="#"
          class="text-blue-800 dark:text-blue-200"
          @click.prevent="editFieldOptions"
        >Open block settings to add video URL.</a>
      </div>
      <LazyEmbedMedia
        v-else
        :src="block.video_block"
        :is-dark="darkMode"
      />
    </div>
    <div
      v-else-if="block.type === 'nf-audio' && (isAdminPreview || (!isAdminPreview && block.audio_block))"
      :id="block.id"
      :key="'audio-' + block.id"
      class="my-4 w-full"
      :class="[getFieldAlignClasses(block)]"
      @dblclick="editFieldOptions"
    >
      <div
        v-if="!block.audio_block"
        class="p-4 border border-dashed text-center"
      >
        <a
          href="#"
          class="text-blue-800 dark:text-blue-200"
          @click.prevent="editFieldOptions"
        >Open block settings to add audio.</a>
      </div>
      <LazyEmbedMedia
        v-else
        :src="block.audio_block"
        :force-audio="true"
        :is-dark="darkMode"
      />
    </div>
  </div>
</template>

<script setup>
import { refDebounced } from '@vueuse/core'
import ClientOnlyWrapper from '~/components/global/ClientOnlyWrapper.vue'
import { useComponentRegistry } from '~/composables/components/useComponentRegistry'
import TextBlock from '~/components/forms/core/TextBlock.vue'
import { shuffleArray } from '~/lib/utils.js'
import { getFieldOptions } from '~/lib/forms/field-options.js'
import { OPTION_AVAILABLE, OPTION_CLOSED, OPTION_HIDDEN } from '~/lib/forms/option-states.js'
import { loadMentionParser } from '~/lib/forms/mention-parser-loader.js'

const props = defineProps({
  block: { type: Object, required: false, default: null },
  formManager: { type: Object, required: true }
})

const nuxtApp = useNuxtApp()
const { t } = useI18n()
const form = computed(() => props.formManager?.config?.value || {})
const dataForm = computed(() => props.formManager?.form || {})
const darkMode = computed(() => props.formManager?.darkMode?.value || false)
const strategy = computed(() => props.formManager?.strategy?.value || {})
const isAdminPreview = computed(() => strategy.value?.admin?.showAdminControls || false)
const allowCustomCodeExecution = inject('allowCustomCodeExecution', false)
const disableCustomCodeExecution = inject('disableCustomCodeExecution', false)

// Debounce form data changes to avoid excessive re-renders when user types. Mentions show only the
// answers that count: a field logic hides has no answer.
const formDataForMentions = computed(() => props.formManager?.countedAnswers?.value ?? dataForm.value?.data?.() ?? {})
const debouncedFormData = refDebounced(formDataForMentions, 300)
const computedValues = computed(() => props.formManager?.computedValues?.value || {})
const mentionParser = shallowRef(null)

const needsMentionParser = computed(() => {
  const field = props.block || {}
  return [
    field.content,
    field.placeholder,
    field.help,
    field.amount,
    field.prefill_name,
    field.prefill_email,
  ].some(value => typeof value === 'string' && value.includes('mention-field-id'))
})

watch(needsMentionParser, (isNeeded) => {
  if (!isNeeded || mentionParser.value) return
  loadMentionParser()
    .then((parser) => {
      mentionParser.value = parser
    })
    .catch((error) => console.error('Failed to load the mention parser:', error))
}, { immediate: true })

// Use centralized fieldState from manager
const fieldState = computed(() => props.formManager?.fieldState)

const { getFormComponent } = useComponentRegistry()

const usesFocusedSelector = computed(() => form.value.presentation_style === 'focused' && props.block?.use_focused_selector !== false)
const usesFlatSelector = computed(() => !usesFocusedSelector.value && props.block?.without_dropdown)

const componentInfo = computed(() => {
  const field = props.block
  if (!field || !field.type) return null
  let componentName
  if (field.type === 'text' && field.multi_lines) componentName = 'TextAreaInput'
  else if (field.type === 'text' && field.input_mask) componentName = 'MaskInput'
  else if (field.type === 'url' && field.file_upload) componentName = 'FileInput'
  // In focused mode, use FocusedSelectorInput by default unless explicitly disabled
  else if (['select','multi_select'].includes(field.type) && usesFocusedSelector.value) componentName = 'FocusedSelectorInput'
  else if (['select','multi_select'].includes(field.type) && usesFlatSelector.value) componentName = 'FlatSelectInput'
  // In focused mode, use FocusedToggleInput by default unless explicitly disabled
  else if (field.type === 'checkbox' && form.value.presentation_style === 'focused' && field.use_focused_toggle !== false) componentName = 'FocusedToggleInput'
  else if (field.type === 'checkbox' && field.use_toggle_switch) componentName = 'ToggleSwitchInput'
  else if (field.type === 'signature') componentName = 'SignatureInput'
  else if (field.type === 'phone_number' && !field.use_simple_text_input) componentName = 'PhoneInput'
  else {
    componentName = {
      text: 'TextInput',
      rich_text: 'RichTextAreaInput',
      number: 'TextInput',
      rating: 'RatingInput',
      scale: 'ScaleInput',
      slider: 'SliderInput',
      select: 'SelectInput',
      multi_select: 'SelectInput',
      date: 'DateInput',
      files: 'FileInput',
      checkbox: 'CheckboxInput',
      url: 'TextInput',
      email: 'TextInput',
      phone_number: 'TextInput',
      matrix: 'MatrixInput',
      barcode: 'BarcodeInput',
      payment: 'PaymentInput',
      code: 'CodeInput'
    }[field.type]
  }
  return getFormComponent(componentName)
})

const componentVal = computed(() => {
  const val = componentInfo.value
  if (!val) return null
  // Registry may return a string/async component directly OR an object { component, clientOnly }
  if (typeof val === 'string' || typeof val === 'function') return val
  if (typeof val === 'object' && val) {
    return val.component || val // if it already is a component
  }
  return null
})

const clientOnlyVal = computed(() => {
  const val = componentInfo.value
  if (val && typeof val === 'object' && 'clientOnly' in val) return !!val.clientOnly
  return false
})

const hasComponent = computed(() => !!componentVal.value)

function getFieldAlignClasses(field) {
  if (!field.align || field.align === 'left') return 'text-start'
  else if (field.align === 'right') return 'text-end'
  else if (field.align === 'center') return 'text-center'
  else if (field.align === 'justify') return 'text-justify'
}

const shouldInjectBetweenMedia = computed(() => (
  props.block?.image &&
  props.block.image.url &&
  props.block.image.layout === 'between' &&
  form.value?.presentation_style === 'focused' &&
  !(strategy.value?.display?.forceClassicPresentation === true)
)) 

const roundedClass = computed(() => {
  const radius = form.value?.border_radius || 'small'
  const map = {
    none: 'rounded-none',
    small: 'rounded-lg',
    full: 'rounded-[20px]'
  }
  return map[radius] || 'rounded-lg'
})

// Map select options once at component creation (shuffle if enabled)
const selectOptions = computed(() => {
  const field = props.block
  if (!field || !['select', 'multi_select'].includes(field.type)) return null
  const options = getFieldOptions(field)
  return field.shuffle_options && options.length > 1 ? shuffleArray(options) : options
})

// The options' states, when the field has option rules (see option-states.js). Respondents see only
// available and closed options, closed ones greyed out with their note; staff see every option, marked
const showAllOptions = computed(() => strategy.value?.display?.showAllOptions === true)
const optionStates = computed(() => props.formManager?.optionStates?.value?.get(props.block?.id) ?? null)
const rawOptions = computed(() => {
  const field = props.block
  return field?.[field?.type]?.options ?? field?.options ?? []
})
const stateMark = state => (state === OPTION_HIDDEN ? ' (Hidden)' : (state === OPTION_CLOSED ? ' (Closed)' : ''))
const displayedOptions = computed(() => {
  const options = selectOptions.value ?? []
  const states = optionStates.value?.options
  if (!states) return options
  if (showAllOptions.value) {
    return options.map(option => (states[option.value] && states[option.value] !== OPTION_AVAILABLE
      ? { ...option, name: option.name + stateMark(states[option.value]) }
      : option))
  }
  const notes = new Map(rawOptions.value.map(option => [option.name, option.closed_note]))
  return options
    .filter(option => states[option.value] !== OPTION_HIDDEN)
    .map(option => (states[option.value] === OPTION_CLOSED
      ? { ...option, disabled: true, note: notes.get(option.value) || '' }
      : option))
})
const otherState = computed(() => optionStates.value?.other ?? OPTION_AVAILABLE)

// Under the field: the options taken away from the respondent's answers, and for a required field
// whose options are all unavailable, that there are none to choose
const optionMessages = computed(() => {
  const field = props.block
  if (!field || !['select', 'multi_select'].includes(field.type) || showAllOptions.value) return []
  const messages = (props.formManager?.optionNotices?.value?.[field.id] ?? [])
    .map(option => t('forms.select.optionNoLongerAvailable', { option }))
  const states = optionStates.value
  const required = !!fieldState.value?.getState(field)?.required
  if (states && required
    && Object.values(states.options).every(state => state !== OPTION_AVAILABLE)
    && states.other !== OPTION_AVAILABLE) {
    messages.push(t('forms.select.noOptionsAvailableNow'))
  }
  return messages
})

// Process mentions helper
// Set asText=true to strip HTML (for plain text attributes like placeholder)
const processMention = (content, { asText = false } = {}) => {
  if (!content) return content
  const processed = mentionParser.value
    ? mentionParser.value(content, true, form.value, debouncedFormData.value, computedValues.value)
    : content
  if (!processed) return content
  if (!asText) return processed
  // Strip HTML tags to get plain text
  return String(processed).replace(/<[^>]*>/g, '')
}

// Process mentions in placeholder and help text
const processedPlaceholder = ref('')
const processedHelp = ref('')

watch(() => [props.block?.placeholder, props.block?.help, debouncedFormData.value, computedValues.value, mentionParser.value], () => {
  const field = props.block
  if (!field) {
    processedPlaceholder.value = ''
    processedHelp.value = ''
    return
  }

  processedPlaceholder.value = processMention(field.placeholder, { asText: true }) || ''
  processedHelp.value = processMention(field.help) || ''
}, { immediate: true })

const boundProps = computed(() => {
  const field = props.block
  if (!field) return {}
  const unified = fieldState.value?.getState(field) || { required: !!field?.required, effectiveDisabled: !!field?.disabled, hiddenIndicator: !!field?.hidden }
  const isFileField = field.type === 'files' || (field.type === 'url' && field.file_upload)

  const inputProperties = {
    key: field.id,
    name: field.id,
    form: dataForm.value,
    label: (field.hide_field_name) ? null : field.name + (unified.hiddenIndicator ? ' (Hidden Field)' : ''),
    accessibleLabel: field.hide_field_name ? field.name : undefined,
    color: form.value.color,
    placeholder: processedPlaceholder.value,
    help: processedHelp.value,
    helpPosition: (field.help_position) ? field.help_position : 'below_input',
    uppercaseLabels: form.value.uppercase_labels == 1 || form.value.uppercase_labels == true,
    showCharLimit: field.show_char_limit || false,
    isDark: darkMode.value,
    locale: (form.value?.language) ? form.value.language : 'en',
    media: shouldInjectBetweenMedia.value ? field.image : null,
    required: !!unified.required,
    disabled: !!unified.effectiveDisabled
  }

  if (['text', 'email', 'rich_text', 'number'].includes(field.type) || (field.type === 'url' && !field.file_upload) || (field.type === 'phone_number' && field.use_simple_text_input)) {
    inputProperties.maxCharLimit = field.max_char_limit ? parseInt(field.max_char_limit) : null
  }
  if (field.type === 'matrix') {
    inputProperties.rows = field.rows
    inputProperties.columns = field.columns
  }
  if (field.type === 'barcode') inputProperties.decoders = field.decoders
  if (isFileField || field.type === 'signature') {
    inputProperties.beginFileUpload = props.formManager?.beginFileUpload
    inputProperties.uploadLocked = props.formManager?.state?.isProcessing
  }

  if (['select', 'multi_select'].includes(field.type)) {
    inputProperties.options = displayedOptions.value
    inputProperties.multiple = (field.type === 'multi_select')
    // Other follows its own state: hidden, it is not offered; closed, it is greyed out (with the
    // dropdown, which has no Other to show, new options cannot be created)
    const other = showAllOptions.value ? OPTION_AVAILABLE : otherState.value
    inputProperties.allowCreation = field.allow_creation === true
      && (usesFlatSelector.value ? other !== OPTION_HIDDEN : other === OPTION_AVAILABLE)
    if (usesFlatSelector.value && field.allow_creation === true) {
      inputProperties.otherDisabled = other === OPTION_CLOSED
      inputProperties.otherNote = showAllOptions.value
        ? stateMark(otherState.value).trim()
        : (other === OPTION_CLOSED ? (field.other_option?.closed_note || '') : '')
      // The respondent's own answer is one that is no option at all, hidden ones included
      inputProperties.knownValues = rawOptions.value.map(option => option.name)
    }
    if (!usesFlatSelector.value && !usesFocusedSelector.value) inputProperties.searchable = inputProperties.options.length > 4
    inputProperties.clearable = !unified.required
    // Image display options
    inputProperties.optionDisplayMode = field.option_display_mode || 'text_only'
    inputProperties.optionImageSize = field.option_image_size || 'md'
    if (field.type === 'multi_select') {
      inputProperties.minSelection = field.min_selection || null
      inputProperties.maxSelection = field.max_selection || null
    }
  } else if (field.type === 'date') {
    inputProperties.dateFormat = field.date_format
    inputProperties.timeFormat = field.time_format
    if (field.with_time) inputProperties.withTime = true
    if (field.date_range) inputProperties.dateRange = true
    if (field.disable_past_dates) inputProperties.disablePastDates = true
    else if (field.disable_future_dates) inputProperties.disableFutureDates = true
  } else if (isFileField) {
    inputProperties.multiple = (field.multiple !== undefined && field.multiple)
    inputProperties.cameraUpload = (field.camera_upload !== undefined && field.camera_upload)
    let maxFileSize = (form.value?.workspace && form.value?.workspace.max_file_size) ? form.value?.workspace?.max_file_size : 10
    if (field?.max_file_size > 0) maxFileSize = Math.min(field.max_file_size, maxFileSize)
    inputProperties.mbLimit = maxFileSize
    inputProperties.accept = field.allowed_file_types || ''
  } else if (field.type === 'rating') {
    inputProperties.numberOfStars = parseInt(field.rating_max_value) ?? 5
  } else if (field.type === 'scale') {
    inputProperties.minScale = parseFloat(field.scale_min_value) ?? 1
    inputProperties.maxScale = parseFloat(field.scale_max_value) ?? 5
    inputProperties.stepScale = parseFloat(field.scale_step_value) ?? 1
  } else if (field.type === 'slider') {
    inputProperties.minSlider = parseFloat(field.slider_min_value) ?? 0
    inputProperties.maxSlider = parseFloat(field.slider_max_value) ?? 50
    inputProperties.stepSlider = parseFloat(field.slider_step_value) ?? 5
  } else if (field.type === 'number' || (field.type === 'phone_number' && field.use_simple_text_input)) {
    inputProperties.pattern = '/d*'
  } else if (field.type === 'phone_number' && !field.use_simple_text_input) {
    inputProperties.unavailableCountries = field.unavailable_countries ?? []
  } else if (field.type === 'text' && field.secret_input) {
    inputProperties.nativeType = 'password'
  } else if(field.type === 'text' && field.input_mask) {
    inputProperties.mask = field.input_mask
    inputProperties.slotChar = field.slot_char
  } else if (field.type === 'payment') {
    inputProperties.direction = form.value.layout_rtl ? 'rtl' : 'ltr'
    inputProperties.currency = field.currency
    // Parse amount with mentions - field.amount may contain mention HTML
    const parsedAmount = processMention(field.amount, { asText: true })
    const sanitizedAmount = String(parsedAmount ?? '')
      .replace(/<[^>]*>/g, '')
      .replace(/,/g, '')
      .trim()
    const amountMatch = sanitizedAmount.match(/-?\d+(\.\d+)?/)
    const numericAmount = amountMatch ? parseFloat(amountMatch[0]) : NaN
    inputProperties.amount = (!isNaN(numericAmount) && numericAmount > 0) ? numericAmount : 0
    inputProperties.oauthProviderId = field.stripe_account_id

    // Parse prefill fields with mentions
    if (field.prefill_name) {
      const parsed = processMention(field.prefill_name, { asText: true })
      inputProperties.prefillName = String(parsed ?? '').replace(/<[^>]*>/g, '').trim()
    }
    if (field.prefill_email) {
      const parsed = processMention(field.prefill_email, { asText: true })
      inputProperties.prefillEmail = String(parsed ?? '').replace(/<[^>]*>/g, '').trim()
    }
    if (props.formManager?.payment) {
      try { inputProperties.paymentData = props.formManager.payment.getPaymentData(field) } catch (e) { console.error(e) }
    }
  }

  return inputProperties
})

const editFieldOptions = () => {
  if (!isAdminPreview.value) return
  import('~/stores/working_form').then(({ useWorkingFormStore }) => {
    nuxtApp.runWithContext(() => useWorkingFormStore()).openSettingsForField(props.block, true)
  })
}
</script>
