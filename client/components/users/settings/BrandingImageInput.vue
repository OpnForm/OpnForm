<template>
  <UFormField :label="label" :name="name" :error="error" :help="help">
    <div class="flex items-center gap-2">
      <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-default">
        <img v-if="src" :src="src" :alt="label" class="size-8 object-contain">
        <UIcon v-else name="i-heroicons-photo" class="size-5 text-muted" />
      </span>
      <input ref="input" type="file" class="hidden" :name="name" :accept="accept" :disabled="disabled" @change="selectFile">
      <UButton
        color="neutral"
        variant="outline"
        icon="i-heroicons-arrow-up-tray"
        :label="src ? 'Replace' : 'Upload'"
        :aria-label="(src ? 'Replace ' : 'Upload ') + label"
        :disabled="disabled"
        @click="input.click()"
      />
      <UButton
        v-if="src"
        color="neutral"
        variant="ghost"
        icon="i-heroicons-trash"
        :aria-label="'Remove ' + label"
        :disabled="disabled"
        @click="image = null"
      />
    </div>
  </UFormField>
</template>

<script setup>
import { useObjectUrl } from '@vueuse/core'

const props = defineProps({
  name: { type: String, required: true },
  label: { type: String, required: true },
  help: String,
  disabled: Boolean,
  error: String,
})
const image = defineModel({ type: [String, File], default: null })
const input = useTemplateRef('input')
const emit = defineEmits(['invalid'])
const accept = computed(() => 'image/png,image/jpeg,image/webp,image/svg+xml' + (props.name === 'favicon_url' ? ',image/x-icon,image/vnd.microsoft.icon,.ico' : ''))
const localUrl = useObjectUrl(computed(() => image.value instanceof File ? image.value : null))
const src = computed(() => typeof image.value === 'string' ? image.value : localUrl.value)

function selectFile(event) {
  const file = event.target.files[0]
  event.target.value = ''
  if (!file) return
  if (!accept.value.split(',').includes(file.type) && !(props.name === 'favicon_url' && /\.ico$/i.test(file.name))) {
    emit('invalid', 'Choose a PNG, JPEG, WebP or SVG image.')
  } else if (file.size > 5000000) {
    emit('invalid', 'Choose an image up to 5 MB.')
  } else {
    image.value = file
  }
}
</script>
