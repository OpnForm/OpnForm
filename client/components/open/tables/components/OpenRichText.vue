<template>
  <div 
    class="text-sm text-neutral-900"
    v-html="safeHtml"
  />
</template>

<script setup>
import { useMounted } from '@vueuse/core'
import { sanitizeQuillHtml } from '~/lib/quill/sanitizeQuillHtml'

const props = defineProps({
  value: {
    type: String,
    required: false,
    default: ''
  },
})

// A deleted rich text column may share an ID with a newer plain text field.
const mounted = useMounted()
const safeHtml = computed(() => mounted.value && typeof props.value === 'string'
  ? sanitizeQuillHtml(props.value)
  : '')
</script>


