<template>
  <span v-if="Array.isArray(value) && value.every(item => typeof item === 'string')">
    {{ value.join(', ') }}
  </span>
  <OpenFile
    v-else-if="Array.isArray(value)"
    :value="value"
    :property="property"
  />
  <a
    v-else-if="value"
    class="text-sm text-neutral-900 underline decoration-neutral-300"
    :href="value"
    target="_blank"
    rel="nofollow"
  >{{ value }}</a>
</template>

<script setup>
import OpenFile from './OpenFile.vue'

defineProps({
  property: { type: Object, default: null },
  value: {
    type: [String, Array],
    required: false,
    default: null,
  },
})
</script>
