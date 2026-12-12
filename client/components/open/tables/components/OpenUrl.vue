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
import OpenFile from './OpenFile.vue'

const props = defineProps({
  property: { type: Object, default: null },
  value: {
    type: [String, Array],
    required: false,
    default: null,
  },
})

// Partial URL answers can contain arbitrary objects. Only let the signed
// submission-file endpoint serve previews, including on split API hosts.
const origin = useRequestURL().origin
const { apiBase, appUrl } = useRuntimeConfig().public
const attachments = computed(() => {
  if (!Array.isArray(props.value)) return []
  return props.value.filter((file) => {
    if (typeof file?.file_url !== 'string') return false
    try {
      const url = new URL(file.file_url, origin)
      return [origin, apiBase, appUrl].some(base => base && new URL(base, origin).origin === url.origin)
        && /\/forms\/[^/]+\/submissions\/file\/[^/]+$/.test(url.pathname)
        && !!url.searchParams.get('signature') && !!url.searchParams.get('expires')
    } catch {
      return false
    }
  })
})
</script>
