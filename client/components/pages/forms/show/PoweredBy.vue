<template>
  <UButton
    :to="targetLink"
    color="form"
    :label="props.label ?? `${$t('forms.powered_by')} OpnForm`"
    trailing-icon="i-heroicons-arrow-up-right-20-solid"
    class="hover:no-underline hover:bg-form active:bg-form hover:shadow-lg hover:scale-105 transition-all powered-by-button"
    :class="appearanceClass"
    size="sm"
    target="_blank"
  />
</template>

<script setup>
import { contrastingFormButtonClass } from '~/lib/forms/contrasting-text'

const props = defineProps({
  source: {
    type: String,
    default: "form",
  },
  label: {
    type: String,
    default: null,
  },
  color: {
    type: String,
    default: "#3B82F6", // Default blue
  },
})

const targetLink = computed(() => {
  return (
    "https://opnform.com?utm_source=" +
    props.source +
    "&utm_content=powered_by_btn"
  )
})

const appearanceClass = computed(() => contrastingFormButtonClass(props.color, { branding: true }))
</script>

<style>
.powered-by-button,
.powered-by-button span {
  font-family: euclid-circular-b, sans-serif !important;
}
</style>
