<template>
  <input-wrapper v-bind="inputWrapperProps" :group-label-id="groupLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <div 
      class="rectangle-outer grid grid-cols-5 gap-2"
      role="radiogroup"
      :aria-labelledby="(label || accessibleLabel) && !$slots.label ? groupLabelId : undefined"
      :aria-label="(label || accessibleLabel) && !$slots.label ? undefined : label || accessibleLabel || $t('forms.select.options')"
      :aria-describedby="descriptionIds"
      :aria-required="required || undefined"
      :aria-invalid="hasError || undefined"
    >
      <div
        v-for="(i, index) in scaleList"
        :key="i"
        :class="[
          compVal === i ? selectedTextClass : '',
          { 'font-semibold': compVal === i },
          ui.button({ class: props.ui?.slots?.button }),
          compVal !== i ? ui.buttonUnselected({ class: props.ui?.slots?.buttonUnselected }) : '',
          compVal !== i ? ui.buttonHover({ class: props.ui?.slots?.buttonHover }) : ''
        ]"
        class="focus-visible:ring-2 focus-visible:ring-form/100 focus-visible:outline-none"
        :style="compVal === i ? { backgroundColor: color } : undefined"
        role="radio"
        :tabindex="getScaleTabIndex(i)"
        :aria-checked="compVal === i"
        :aria-disabled="disabled || undefined"
        @click="setScale(i)"
        @keydown="handleKeydown($event, index)"
      >
        {{ formatNumber(i) }}
      </div>
    </div>

    <template v-if="$slots.help" #help>
      <slot name="help" />
    </template>
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </input-wrapper>
</template>

<script>
import { useId } from 'vue'
import { inputProps, useFormInput } from "../useFormInput.js"
import { contrastingTextClass } from "~/lib/forms/contrasting-text"
import { scaleInputTheme } from "~/lib/forms/themes/scale-input.theme.js"

export default {
  name: "ScaleInput",
  components: { },

  props: {
    ...inputProps,
    minScale: { type: Number, default: 1 },
    maxScale: { type: Number, default: 5 },
    stepScale: { type: Number, default: 1 },
  },

  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: scaleInputTheme
    })
    return {
      ...formInput,
      groupLabelId: useId(),
      props
    }
  },

  data() {
    return {}
  },

  computed: {
    scaleList() {
      const list = []
      if (!Number.isFinite(Number(this.stepScale)) || Number(this.stepScale) <= 0) {
        list.push(this.minScale)
        return list
      }
      for (let i = this.minScale; i <= this.maxScale; i += Number(this.stepScale)) {
        list.push(i)
      }
      return list
    },
    selectedTextClass() {
      return contrastingTextClass(this.color, {
        translucentDarkThreshold: 0.55,
        translucentDarkClass: 'text-black',
      })
    },
  },

  mounted() {
    if (typeof this.compVal === "string" && this.compVal.trim() !== "" && Number.isFinite(Number(this.compVal))) {
      this.compVal = Number(this.compVal)
    }
  },

  methods: {
    formatNumber(num) {
      if (Math.floor(num) === num) {
        // return as Integer
        return num
      } else {
        // Fformat to 2 decimal places
        return parseFloat(num.toFixed(2))
      }
    },
    setScale(val) {
      if (this.disabled) {
        return
      }
      if (this.compVal === val) {
        this.compVal = null
      } else {
        this.compVal = val
        if (val !== null && val !== undefined) {
          this.$emit('input-filled')
        }
      }
    },
    handleKeydown(event, currentIndex) {
      if (this.disabled) return

      const maxIndex = this.scaleList.length - 1
      let nextIndex = currentIndex

      switch (event.key) {
        case 'ArrowRight':
        case 'ArrowUp':
          event.preventDefault()
          nextIndex = Math.min(currentIndex + 1, maxIndex)
          break
        case 'ArrowLeft':
        case 'ArrowDown':
          event.preventDefault()
          nextIndex = Math.max(currentIndex - 1, 0)
          break
        case 'Enter':
        case ' ':
          event.preventDefault()
          this.setScale(this.scaleList[currentIndex])
          return
        case 'Home':
          event.preventDefault()
          nextIndex = 0
          break
        case 'End':
          event.preventDefault()
          nextIndex = maxIndex
          break
        default: {
          // Handle direct number input
          const inputNum = parseFloat(event.key)
          const scaleIndex = this.scaleList.findIndex(scale => scale === inputNum)
          if (scaleIndex >= 0) {
            event.preventDefault()
            this.setScale(inputNum)
            nextIndex = scaleIndex
          } else {
            return
          }
          break
        }
      }

      // Move focus to the next scale button
      if (nextIndex !== currentIndex) {
        this.focusOnScale(nextIndex)
      }
    },
    focusOnScale(index) {
      // Find the scale element and focus it
      this.$nextTick(() => {
        const scaleElements = this.$el.querySelectorAll('[role="radio"]')
        const scaleElement = scaleElements[index]
        if (scaleElement) {
          scaleElement.focus()
        }
      })
    },
    getScaleTabIndex(scaleValue) {
      // Make the current value focusable, or first scale if no value
      const currentIndex = this.compVal !== null && this.compVal !== undefined 
        ? this.scaleList.findIndex(scale => scale === this.compVal)
        : 0
      const targetIndex = currentIndex >= 0 ? currentIndex : 0
      const thisIndex = this.scaleList.findIndex(scale => scale === scaleValue)
      return thisIndex === targetIndex ? '0' : '-1'
    },
  },
}
</script>
