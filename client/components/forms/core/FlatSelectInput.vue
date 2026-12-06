<template>
  <input-wrapper v-bind="inputWrapperProps" :group-label-id="groupLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <Loader
      v-if="loading"
      key="loader"
      class="h-6 w-6 text-blue-500 mx-auto"
    />
    <div
      v-else
      :class="[
        ui.container({ class: props.ui?.slots?.container }),
        hasImages ? imageContainerClass : ''
      ]"
      :role="multiple ? 'group' : 'radiogroup'"
      :aria-labelledby="(label || accessibleLabel) && !$slots.label ? groupLabelId : undefined"
      :aria-label="(label || accessibleLabel) && !$slots.label ? undefined : label || accessibleLabel || $t('forms.select.options')"
      :aria-required="!multiple && required ? true : undefined"
      :aria-describedby="descriptionIds"
      :aria-invalid="hasError || undefined"
    >
      <template
        v-if="options && options.length"
      >
        <div
          v-for="(option, index) in options"
          :key="option[optionKey]"
          :role="multiple?'checkbox':'radio'"
          :aria-checked="isSelected(option[optionKey])"
          :aria-disabled="disabled || disableOptions.includes(option[optionKey]) || isOptionDisabled(option[optionKey]) || undefined"
          :aria-describedby="hasError ? descriptionIds : undefined"
          :class="[
            ui.option({ optionDisabled: disabled || disableOptions.includes(option[optionKey]) || isOptionDisabled(option[optionKey]), class: props.ui?.slots?.option }),
            hasImages ? imageOptionClass : ''
          ]"
          :tabindex="getOptionTabIndex(index)"
          @click="onSelect(option[optionKey])"
          @keydown="handleKeydown($event, index)"
        >
          <!-- Radio/Checkbox icon -->
          <template v-if="!hasImages || optionDisplayMode !== 'image_only'">
            <template v-if="multiple">
              <CheckboxIcon
                :is-checked="isSelected(option[optionKey])"
                :color="color"
                :theme="resolvedTheme"
              />
            </template>
            <template v-else>
              <RadioButtonIcon
                :is-checked="isSelected(option[optionKey])"
                :color="color"
                :theme="resolvedTheme"
              />
            </template>
          </template>
          
          <UTooltip
            :text="optionDisplayMode === 'image_only' ? option[displayKey] : disableOptionsTooltip"
            :disabled="optionDisplayMode !== 'image_only' && !disableOptions.includes(option[optionKey])"
            class="w-full"
          >
            <slot
              name="option"
              :option="option"
              :selected="isSelected(option[optionKey])"
            >
              <div 
                :class="[
                  'flex items-center',
                  hasImages && optionDisplayMode === 'image_only' ? 'justify-center' : ''
                ]"
              >
                <!-- Image -->
                <div v-if="hasImages" :class="imageWrapperClass">
                  <img
                    v-if="option.image"
                    :src="option.image"
                    :alt="option[displayKey]"
                    :class="imageSizeClass"
                    class="rounded object-cover"
                  >
                  <div
                    v-else
                    :class="[imageSizeClass, 'bg-neutral-200 dark:bg-neutral-700 rounded flex items-center justify-center']"
                  >
                    <Icon name="heroicons:photo" class="w-4 h-4 text-neutral-400" />
                  </div>
                  <!-- Selection indicator for image_only mode -->
                  <div
                    v-if="optionDisplayMode === 'image_only' && isSelected(option[optionKey])"
                    class="absolute top-1 right-1 w-5 h-5 rounded-full flex items-center justify-center"
                    :style="{ backgroundColor: color }"
                  >
                    <Icon name="heroicons:check" class="w-3 h-3 text-white" />
                  </div>
                </div>
                <!-- Text (unless image_only mode) -->
                <p 
                  v-if="optionDisplayMode !== 'image_only'" 
                  class="flex-grow"
                >
                  {{ option[displayKey] }}
                  <span
                    v-if="option.note"
                    class="ml-2 text-sm opacity-70"
                  >{{ option.note }}</span>
                </p>
              </div>
            </slot>
          </UTooltip>
        </div>
      </template>
      <div
        v-else-if="!allowCreation"
        :class="[ui.option({ class: props.ui?.slots?.option }), '!text-neutral-500 !cursor-not-allowed']"
      >
        {{ $t('forms.select.noOptionAvailable') }}
      </div>
      <!-- "Other": the respondent's own answer, saved as they type it -->
      <div
        v-if="allowCreation"
        data-testid="flat-select-other"
        :role="multiple ? 'checkbox' : 'radio'"
        :aria-checked="otherChosen"
        :aria-disabled="disabled || isOtherDisabled || undefined"
        :class="ui.option({ optionDisabled: disabled || isOtherDisabled, class: props.ui?.slots?.option })"
        :tabindex="getOptionTabIndex(options.length)"
        @click="onSelectOther"
        @keydown="handleKeydown($event, options.length)"
      >
        <CheckboxIcon
          v-if="multiple"
          :is-checked="otherChosen"
          :color="color"
          :theme="resolvedTheme"
        />
        <RadioButtonIcon
          v-else
          :is-checked="otherChosen"
          :color="color"
          :theme="resolvedTheme"
        />
        <div class="flex items-center gap-2 w-full min-w-0">
          <span class="shrink-0">{{ $t('forms.select.other') }}</span>
          <span
            v-if="otherNote"
            class="shrink-0 text-sm opacity-70"
          >{{ otherNote }}</span>
          <input
            ref="otherInput"
            type="text"
            :value="otherText"
            :aria-label="$t('forms.select.other')"
            :disabled="disabled || isOtherDisabled"
            class="flex-grow min-w-0 bg-transparent border-0 border-b border-current/30 rounded-none px-0 py-0.5 focus:outline-none focus:ring-0"
            @click.stop="onOtherInputClick"
            @keydown.stop
            @input="onOtherInput($event.target.value)"
          >
        </div>
      </div>
    </div>

    <template #help>
      <slot name="help" />
    </template>

    <template
      v-if="multiple && (minSelection || maxSelection) && selectedCount > 0"
      #bottom_after_help
    >
      <small :class="ui.help({ class: props.ui?.slots?.help })">
        <span v-if="minSelection && maxSelection">
          {{ selectedCount }} of {{ minSelection }}-{{ maxSelection }}
        </span>
        <span v-else-if="minSelection">
          {{ selectedCount }} selected (min {{ minSelection }})
        </span>
        <span v-else-if="maxSelection">
          {{ selectedCount }}/{{ maxSelection }} selected
        </span>
      </small>
    </template>

    <template #error>
      <slot name="error" />
    </template>
  </input-wrapper>
</template>

<script>
import { useId } from 'vue'
import {inputProps, useFormInput} from "../useFormInput.js"
import RadioButtonIcon from "./components/RadioButtonIcon.vue"
import CheckboxIcon from "./components/CheckboxIcon.vue"
import { flatSelectInputTheme } from "~/lib/forms/themes/flat-select-input.theme.js"
import { applyExclusiveOptions } from "~/lib/forms/exclusive-options.js"

/**
 * Options: {name,value} objects
 */
export default {
  name: "FlatSelectInput",
  components: {RadioButtonIcon, CheckboxIcon},

  props: {
    ...inputProps,
    options: {type: Array, required: true},
    optionKey: {type: String, default: "value"},
    emitKey: {type: String, default: "value"},
    displayKey: {type: String, default: "name"},
    loading: {type: Boolean, default: false},
    multiple: { type: Boolean, default: false },
    disableOptions: { type: Array, default: () => [] },
    disableOptionsTooltip: { type: String, default: "Not allowed" },
    clearable: { type: Boolean, default: false },
    minSelection: { type: Number, default: null },
    maxSelection: { type: Number, default: null },
    optionDisplayMode: { type: String, default: 'text_only' },
    optionImageSize: { type: String, default: 'md' },
    // Adds an "Other" choice with a text box: the respondent's text is the answer
    allowCreation: { type: Boolean, default: false },
    // Other greyed out, as a closed option is, and a note shown next to it
    otherDisabled: { type: Boolean, default: false },
    otherNote: { type: String, default: '' },
    // Every option's value, those not shown included: an answer among them is not the respondent's own
    knownValues: { type: Array, default: null }
  },
  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: flatSelectInputTheme,
      additionalVariants: {
        loading: props.loading,
        multiple: props.multiple
      }
    })
    return {
      ...formInput,
      groupLabelId: useId(),
      props
    }
  },
  data() {
    return {
      otherChosen: false,
      otherText: '',
      // The value this input set last, so that watching it tells apart a change made elsewhere
      ownValue: undefined
    }
  },
  computed: {
    selectedOptions() {
      if (!this.compVal) return []
      
      if (this.multiple) {
        return this.options.filter(option => this.compVal.includes(option[this.optionKey]))
      }
      
      return this.options.find(option => option[this.optionKey] === this.compVal) || null
    },
    // Exclusive options are a whole answer, so the counter leaves them out (and hides when one is chosen)
    selectedCount() {
      if (!this.multiple || !Array.isArray(this.compVal)) return 0
      return this.compVal.filter(value => !this.exclusiveValues.has(value)).length
    },
    // Exclusive options, such as "None of the above", are chosen alone, so they never reach the limit
    exclusiveValues() {
      return new Set((this.options || []).filter(option => option.exclusive).map(option => option[this.optionKey]))
    },
    maxSelectionReached() {
      if (!this.multiple || !this.maxSelection) return false
      return this.selectedCount >= this.maxSelection
    },
    hasImages() {
      return ['text_and_image', 'image_only'].includes(this.optionDisplayMode)
    },
    optionValues() {
      return (this.options || []).map(option => option[this.optionKey])
    },
    isOtherDisabled() {
      return this.otherDisabled || (!this.otherChosen && this.maxSelectionReached)
    },
    // The option to reach with Tab: the first selected one, else "Other" when chosen, else the first
    focusIndex() {
      const values = this.multiple ? (Array.isArray(this.compVal) ? this.compVal : []) : [this.compVal]
      const selectedIndex = this.optionValues.findIndex(value => values.includes(value))
      if (selectedIndex >= 0) return selectedIndex
      return this.allowCreation && this.otherChosen ? this.optionValues.length : 0
    },
    imageSizeClass() {
      const sizes = {
        sm: 'w-12 h-12',
        md: 'w-20 h-20',
        lg: 'w-28 h-28'
      }
      return sizes[this.optionImageSize] || sizes.md
    },
    imageContainerClass() {
      if (this.optionDisplayMode === 'image_only') {
        return 'flex flex-wrap justify-center gap-2'
      }
      return ''
    },
    imageOptionClass() {
      if (this.optionDisplayMode === 'image_only') {
        return 'flex-col items-center justify-center !p-0 border-2 rounded-lg transition-all'
      }
      return ''
    },
    imageWrapperClass() {
      if (this.optionDisplayMode === 'image_only') {
        return 'relative shrink-0'
      }
      return 'relative shrink-0 mr-3'
    },
  },
  watch: {
    compVal: {
      handler(value) {
        if (JSON.stringify(value ?? null) === JSON.stringify(this.ownValue ?? null)) return
        // Set elsewhere (a saved submission, a URL parameter, a restart): answers that are not
        // options are the respondent's own, shown in "Other"
        const own = this.ownAnswers(value)
        this.otherChosen = own.length > 0
        this.otherText = own.join(', ')
      },
      immediate: true,
      deep: true
    }
  },
  methods: {
    setValue(value) {
      this.ownValue = value
      this.compVal = value
    },
    ownAnswers(value) {
      if (!this.allowCreation || value === null || value === undefined || value === '') return []
      const values = this.multiple ? (Array.isArray(value) ? value : []) : [value]
      return values.filter(item => !this.optionValues.includes(item) && !(this.knownValues || []).includes(item))
    },
    onSelectOther() {
      if (this.disabled || this.isOtherDisabled) return
      if (this.otherChosen) {
        if (this.multiple) {
          const options = (Array.isArray(this.compVal) ? this.compVal : []).filter(item => this.optionValues.includes(item))
          if (this.minSelection && options.length < this.minSelection) return
          if (!this.clearable && options.length < 1) return
          this.otherChosen = false
          this.setValue(options)
        } else if (this.clearable) {
          this.otherChosen = false
          this.setValue(null)
        }
        return
      }
      this.otherChosen = true
      this.applyOther()
      this.$nextTick(() => this.$refs.otherInput?.focus())
    },
    onOtherInputClick() {
      if (!this.otherChosen) this.onSelectOther()
    },
    onOtherInput(text) {
      this.otherText = text
      if (!this.otherChosen) {
        if (this.disabled || this.isOtherDisabled) return
        this.otherChosen = true
      }
      this.applyOther()
    },
    applyOther() {
      const text = this.otherText.trim()
      if (this.multiple) {
        // Choosing Other unticks the exclusive options, even before anything is typed
        const options = (Array.isArray(this.compVal) ? this.compVal : [])
          .filter(item => this.optionValues.includes(item) && !this.exclusiveValues.has(item))
        this.setValue(text ? [...options, text] : options)
      } else {
        this.setValue(text || null)
      }
    },
    onSelect(value) {
      if (this.disabled || this.disableOptions.includes(value) || this.isOptionDisabled(value)) {
        return
      }

      if (this.multiple) {
        const emitValue = Array.isArray(this.compVal) ? [...this.compVal] : []

        // Already in value, remove it only if clearable or not the last item
        if (this.isSelected(value)) {
          const nextLen = emitValue.length - 1
          if (this.minSelection && nextLen < this.minSelection) return
          if (this.clearable || nextLen >= 1) {
            this.setValue(emitValue.filter((item) => item !== value))
          }
          return
        }

        // Otherwise add value. An exclusive option unticks the others, Other included, and any other
        // option unticks the exclusive ones
        if (this.exclusiveValues.has(value)) {
          this.otherChosen = false
          this.otherText = ''
        }
        this.setValue(applyExclusiveOptions(this.compVal, [...emitValue, value], this.exclusiveValues))
      } else {
        // For single select, only change value if it's different or clearable
        if (this.compVal !== value || this.clearable) {
          const nextVal = this.compVal === value && this.clearable ? null : value
          this.otherChosen = false
          this.setValue(nextVal)
          if (nextVal !== null && nextVal !== undefined) {
            this.$emit('input-filled')
          }
        }
      }
    },
    isSelected(value) {
      if (!this.compVal) return false

      if (this.multiple) {
        return this.compVal.includes(value)
      }
      return this.compVal === value
    },
    isOptionDisabled(value) {
      // A closed option, greyed out
      if (this.options.find(option => option[this.optionKey] === value)?.disabled) return true
      if (!this.multiple || !this.maxSelection) return false
      // Allow deselection of already selected options
      const isSelected = this.isSelected(value)
      return !isSelected && !this.exclusiveValues.has(value) && this.maxSelectionReached
    },
    getOptionName(option) {
      return option ? option[this.displayKey] : ''
    },
    getSelectedOptionsNames() {
      if (!this.compVal) return []
      
      if (this.multiple) {
        return this.selectedOptions.map(option => option[this.displayKey])
      }
      
      return [this.getOptionName(this.selectedOptions)]
    },
    handleKeydown(event, currentIndex) {
      const count = (this.options?.length || 0) + (this.allowCreation ? 1 : 0)
      if (this.disabled || count === 0) return

      const maxIndex = count - 1
      let nextIndex = currentIndex

      switch (event.key) {
        case 'ArrowDown':
          event.preventDefault()
          nextIndex = Math.min(currentIndex + 1, maxIndex)
          break
        case 'ArrowUp':
          event.preventDefault()
          nextIndex = Math.max(currentIndex - 1, 0)
          break
        case 'Enter':
        case ' ':
          event.preventDefault()
          if (this.options[currentIndex]) {
            this.onSelect(this.options[currentIndex][this.optionKey])
          } else if (this.allowCreation) {
            this.onSelectOther()
          }
          return
        case 'Home':
          event.preventDefault()
          nextIndex = 0
          break
        case 'End':
          event.preventDefault()
          nextIndex = maxIndex
          break
        default:
          // For single select, allow typing to jump to options
          if (!this.multiple && event.key.length === 1 && this.options.length) {
            const char = event.key.toLowerCase()
            const startIndex = (currentIndex + 1) % this.options.length
            
            for (let i = 0; i < this.options.length; i++) {
              const searchIndex = (startIndex + i) % this.options.length
              const option = this.options[searchIndex]
              const optionText = option[this.displayKey].toLowerCase()
              
              if (optionText.startsWith(char)) {
                event.preventDefault()
                nextIndex = searchIndex
                break
              }
            }
          } else {
            return
          }
          break
      }

      // Move focus to the next option
      if (nextIndex !== currentIndex) {
        this.focusOnOption(nextIndex)
      }
    },
    focusOnOption(index) {
      // Find the option element and focus it
      this.$nextTick(() => {
        const optionElements = this.$el.querySelectorAll('[role="checkbox"], [role="radio"]')
        const optionElement = optionElements[index]
        if (optionElement) {
          optionElement.focus()
        }
      })
    },
    getOptionTabIndex(index) {
      // Make the first selected option focusable, or first option if none selected
      return index === this.focusIndex ? '0' : '-1'
    },
  },
}
</script>
