<template>
  <div 
    class="text-sm text-neutral-900"
    v-html="safeHtml"
  />
</template>

<script setup>
import { useMounted } from '@vueuse/core'
import DOMPurify from 'dompurify'

const props = defineProps({
  value: {
    type: String,
    required: false,
    default: ''
  },
})

// A deleted rich text column may share an ID with a newer plain text field.
const mounted = useMounted()
const safeHtml = computed(() => {
  if (!mounted.value || typeof props.value !== 'string') return ''
  // Match the server's rich-text formatting policy, including for historical
  // columns that now receive plain text instead of server-sanitized markup.
  const body = DOMPurify.sanitize(props.value, {
    ALLOWED_TAGS: ['h1', 'h2', 'b', 'u', 's', 'strong', 'i', 'em', 'a', 'ul', 'ol', 'li', 'p', 'br', 'span'],
    ALLOWED_ATTR: ['href', 'title', 'style', 'mention', 'mention-field-id', 'mention-field-name', 'mention-fallback'],
    ALLOW_DATA_ATTR: false,
    RETURN_DOM: true,
  })
  for (const element of body.querySelectorAll('[style]')) {
    const styles = element.style
    for (const name of Array.from(styles)) {
      if (!['font', 'font-size', 'font-weight', 'font-style', 'text-decoration', 'color', 'text-align'].includes(name)) {
        styles.removeProperty(name)
      }
    }
    element.setAttribute('style', styles.cssText)
  }
  for (const link of body.querySelectorAll('a[href]')) {
    link.setAttribute('target', '_blank')
    link.setAttribute('rel', 'nofollow noopener noreferrer')
  }
  return body.innerHTML
})
</script>
