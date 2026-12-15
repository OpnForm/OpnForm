<template>
  <input-wrapper v-bind="inputWrapperProps" :group-label-id="groupLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <div
      :class="ui.root({ class: props.ui?.slots?.root })"
      role="group"
      :aria-labelledby="(label || accessibleLabel) && !$slots.label ? groupLabelId : undefined"
      :aria-label="(label || accessibleLabel) && !$slots.label ? undefined : label || accessibleLabel || $t('forms.ratingInput.label')"
      :aria-describedby="descriptionIds"
    >
      <button
        v-for="i in starsCount"
        :key="i"
        ref="stars"
        type="button"
        :disabled="disabled"
        :class="ui.star({
          disabled: disabled,
          isActive: i <= compVal,
          isHover: i > compVal && i <= hoverRating,
          class: props.ui?.slots?.star
        })"
        :tabindex="getStarTabIndex(i)"
        :aria-label="$t('forms.ratingInput.stars', i)"
        :aria-pressed="compVal === i"
        :aria-invalid="hasError || undefined"
        @focus="focusedStar = i"
        @click="setRating(i)"
        @mouseenter="onMouseHover(i)"
        @mouseleave="hoverRating = -1"
        @keydown="handleKeydown($event, i)"
      >
        <img
          v-if="ratingDisplays[i - 1].mode === 'image'"
          :src="ratingDisplays[i - 1].value"
          alt=""
          :class="ui.image({
            isActive: i <= compVal,
            isHover: i > compVal && i <= hoverRating,
            class: props.ui?.slots?.image
          })"
        >
        <span
          v-else-if="ratingDisplays[i - 1].mode === 'character'"
          :class="ui.character({
            isActive: i <= compVal,
            isHover: i > compVal && i <= hoverRating,
            class: props.ui?.slots?.character
          })"
        >{{ ratingDisplays[i - 1].value }}</span>
        <Icon
          v-else
          name="heroicons:star-20-solid"
          :class="ui.icon({ class: props.ui?.slots?.icon })"
        />
      </button>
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
import { ratingInputTheme } from "~/lib/forms/themes/rating-input.theme.js"

export default {
  name: "RatingInput",
  components: {},

  props: {
    ...inputProps,
    numberOfStars: { type: Number, default: 5 },
    // string = same for all, array = per rating level (index 0 = rating 1)
    ratingIcon: { type: [String, Array], default: null },
    ratingImage: { type: [String, Array], default: null },
  },

  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: ratingInputTheme
    })
    return {
      ...formInput,
      groupLabelId: useId(),
      props
    }
  },

  data() {
    return {
      hoverRating: -1,
      focusedStar: null,
    }
  },

  computed: {
    starsCount() {
      if (!this.numberOfStars || this.numberOfStars < 1) {
        return 5
      }
      return this.numberOfStars
    },
    ratingDisplays() {
      return Array.from({ length: this.starsCount }, (_, index) => {
        if (Array.isArray(this.ratingImage)) {
          const image = this.ratingImage[index]
          if (image) return { mode: 'image', value: image }
        } else if (this.ratingImage) {
          return { mode: 'image', value: this.ratingImage }
        }

        if (Array.isArray(this.ratingIcon)) {
          const icon = this.ratingIcon[index]
          if (icon) return { mode: 'character', value: icon }
        } else if (this.ratingIcon) {
          return { mode: 'character', value: this.ratingIcon }
        }

        return { mode: 'star', value: null }
      })
    },
  },

  mounted() {
    if (!this.compVal) this.compVal = 0
  },

  updated() {
    if (!this.compVal) {
      this.compVal = 0
    }
  },

  methods: {
    onMouseHover(i) {
      this.hoverRating = this.disabled ? -1 : i
    },
    setRating(val) {
      if (this.disabled) {
        return
      }
      if (this.compVal === val) {
        this.compVal = 0
      } else {
        this.compVal = val
        if (val && val > 0) {
          this.$emit('input-filled')
        }
      }
    },
    handleKeydown(event, currentStar) {
      if (this.disabled) return

      let nextStar = currentStar

      switch (event.key) {
        case 'ArrowRight':
        case 'ArrowUp':
          event.preventDefault()
          nextStar = Math.min(currentStar + 1, this.starsCount)
          break
        case 'ArrowLeft':
        case 'ArrowDown':
          event.preventDefault()
          nextStar = Math.max(currentStar - 1, 1)
          break
        case 'Enter':
        case ' ':
          event.preventDefault()
          this.setRating(currentStar)
          return
        case 'Home':
          event.preventDefault()
          nextStar = 1
          break
        case 'End':
          event.preventDefault()
          nextStar = this.starsCount
          break
        case '0':
        case 'Backspace':
        case 'Delete':
          event.preventDefault()
          this.setRating(0)
          return
        default: {
          // Handle number keys 1-9
          const num = parseInt(event.key)
          if (num >= 1 && num <= this.starsCount) {
            event.preventDefault()
            this.setRating(num)
            nextStar = num
          } else {
            return
          }
          break
        }
      }

      // Move focus to the next star
      if (nextStar !== currentStar) {
        this.focusOnStar(nextStar)
      }
    },
    focusOnStar(starNumber) {
      // Find the star element and focus it
      this.$nextTick(() => {
        this.$refs.stars?.[starNumber - 1]?.focus()
      })
    },
    getStarTabIndex(starNumber) {
      const targetStar = [this.focusedStar, this.compVal].find(
        star => Number.isInteger(star) && star >= 1 && star <= this.starsCount
      ) ?? 1
      return starNumber === targetStar ? '0' : '-1'
    },
  },
}
</script>
