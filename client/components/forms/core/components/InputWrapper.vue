<template>
  <div
    :class="wrapperClasses"
    :style="inputStyle"
  >
    <slot name="label">
      <VTransition name="fadeHeight">
      <InputLabel
        v-if="label && !hideFieldName"
        :label="label"
        :required="required"
        :as="groupLabelId ? 'span' : 'label'"
        :id="groupLabelId"
        :native-for="groupLabelId ? null : id || name"
        :uppercase-labels="uppercaseLabels"
        :theme="theme"
        :size="size"
        :ui="ui?.label"
      />
      <span v-else-if="groupLabelId && (accessibleLabel || label)" :id="groupLabelId" class="sr-only">{{ accessibleLabel || label }}</span>
      <label v-else-if="accessibleLabel" :for="id || name" class="sr-only">{{ accessibleLabel }}</label>
      </VTransition>
    </slot>
    
    <slot
      v-if="helpPosition === 'above_input'"
      name="help"
    >
    <VTransition name="fadeHeight">
      <InputHelp
        :id="helpId"
        :help="help"
        :help-classes="ui.help({ class: props.ui?.slots?.help })"
      >
        <template #after-help v-if="!!$slots['bottom_after_help']">
          <slot name="bottom_after_help" />
        </template>
      </InputHelp>
    </VTransition>
    </slot>
    <template v-if="media && media.url">
      <div :class="ui.media({ class: props.ui?.slots?.media })">
        <BlockMediaLayout
          :image="media"
          :fallback-height="''"
          :class="ui.mediaComponent({ class: props.ui?.slots?.mediaComponent })"
          :img-class="ui.mediaImg({ class: props.ui?.slots?.mediaImg })"
        />
      </div>
    </template>

    <slot />

    <slot
      v-if="helpPosition === 'below_input'"
      name="help"
    >
    <VTransition name="fadeHeightDown">
      <InputHelp
        :id="helpId"
        :help="help"
        :help-classes="ui.help({ class: props.ui?.slots?.help })"
      >
        <template #after-help v-if="!!$slots['bottom_after_help']">
          <slot name="bottom_after_help" />
        </template>
      </InputHelp>
    </VTransition>
    </slot>
    <slot name="error">
      <VTransition name="fadeHeightDown">
      <has-error
        v-if="hasValidation && form"
        :id="errorId"
        :form="form"
        :field-id="name"
        :field-name="label"
        :error-classes="ui.error({ class: props.ui?.slots?.error })"
      />
    </VTransition>
    </slot>
  </div>
</template>

<script setup>
import { computed, inject, ref } from 'vue'
import InputLabel from './InputLabel.vue'
import InputHelp from './InputHelp.vue'
import { tv } from "tailwind-variants"
import { inputWrapperTheme } from "~/lib/forms/themes/input-wrapper.theme.js"
import BlockMediaLayout from '~/components/open/forms/components/BlockMediaLayout.vue'

const props = defineProps({
  id: { type: String, required: false },
  name: { type: String, required: false },
  helpId: { type: String, default: undefined },
  errorId: { type: String, default: undefined },
  groupLabelId: { type: String, default: undefined },
  label: { type: String, required: false },
  accessibleLabel: { type: String, required: false },
  form: { type: Object, required: false },
  wrapperClass: { type: String, required: false },
  inputStyle: { type: Object, required: false },
  help: { type: String, required: false },
  helpPosition: { type: String, default: 'below_input' },
  uppercaseLabels: { type: Boolean, default: true },
  hideFieldName: { type: Boolean, default: true },
  required: { type: Boolean, default: false },
  hasValidation: { type: Boolean, default: true },
  media: { type: Object, default: null },
  // Theme configuration as strings for tailwind-variants
  theme: {type: String, default: 'default'},
  size: {type: String, default: 'md'}, 
  borderRadius: {type: String, default: 'small'},
  ui: {type: Object, default: () => ({})}
})

const injectedPresentationStyle = computed(() => {
  return inject('formPresentationStyle', ref('classic'))?.value || 'classic'
})

// OPTIMIZED: Single computed following Nuxt UI pattern
const ui = computed(() => {
  return tv(inputWrapperTheme, props.ui)({
    size: props.size,
    borderRadius: props.borderRadius,
    mediaStyle: 'intrinsic',
    presentation: injectedPresentationStyle.value
  })
})

// Wrapper classes with twMerge operation - makes sense as computed property
const wrapperClasses = computed(() => ui.value.wrapper({ class: props.wrapperClass }))

</script>
