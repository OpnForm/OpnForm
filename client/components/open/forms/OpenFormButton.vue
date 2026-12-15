<template>
  <UButton
    color="form"
    :type="nativeType"
    :disabled="disabled || loading"
    :loading="loading"
    class="btn hover:bg-form active:bg-form hover:shadow-sm active:shadow-none"
    :class="buttonClass"
    :size="buttonSize"
    :icon="icon"
  >
    <slot />
  </UButton>
</template>

<script setup>
import { contrastingFormButtonClass } from '~/lib/forms/contrasting-text'

const props = defineProps({
  form: {
    type: Object,
    required: true,
  },
  nativeType: {
    type: String,
    default: "submit",
  },
  loading: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  icon: {
    type: String,
    default: null,
  },
})

const buttonClass = computed(() => {
  const classes = [
    contrastingFormButtonClass(props.form.color),
  ]
  
 
  // Add border radius classes
  if (props.form.border_radius) {
    const radiusClasses = {
      'none': 'rounded-none',
      'full': 'rounded-full'
    }
    if (radiusClasses[props.form.border_radius]) {
      classes.push(radiusClasses[props.form.border_radius])
    }
  }
  
  return classes
})

const buttonSize = computed(() => {
  return {
    'sm': 'md',
    'md': 'lg',
    'lg': 'xl'
  }[props.form.size]
})

</script>
