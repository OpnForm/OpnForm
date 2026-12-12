<template>
  <span v-if="Array.isArray(value) && value.every(item => typeof item === 'string')">
    {{ value.join(', ') }}
  </span>
  <OpenFile
    v-else-if="attachments.length"
    :value="attachments"
    :property="property"
  />
  <a
    v-else-if="typeof value === 'string' && value"
    class="text-sm text-neutral-900 underline decoration-neutral-300"
    :href="value"
    target="_blank"
    rel="nofollow"
  >{{ value }}</a>
</template>

<script setup>
import { useSubmissionFileFilter } from '~/lib/forms/submissionFilePreviews'
import OpenFile from './OpenFile.vue'

const props = defineProps({
  property: { type: Object, default: null },
  value: {
    type: [String, Array],
    required: false,
    default: null,
  },
})

const isSubmissionFile = useSubmissionFileFilter()
const attachments = computed(() => Array.isArray(props.value) ? props.value.filter(isSubmissionFile) : [])
</script>
