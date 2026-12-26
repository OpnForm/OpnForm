<template>
  <div
    ref="capContainer"
    class="cap-container"
    :class="{ 'cap-dark': theme === 'dark' }"
  />
</template>

<script>
// Shared by every widget on the page: Cap's script defines <cap-widget> once.
let scriptLoadPromise = null

const loadCapScript = (src) => {
  if (window.customElements?.get('cap-widget')) return Promise.resolve()
  if (scriptLoadPromise) return scriptLoadPromise

  scriptLoadPromise = new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = src
    script.async = true
    script.onload = () => resolve()
    script.onerror = (error) => {
      scriptLoadPromise = null
      reject(error)
    }
    document.head.appendChild(script)
  })
  return scriptLoadPromise
}
</script>

<script setup>
// Cap (https://capjs.js.org), a self-hosted proof-of-work captcha. The widget's script and its
// WebAssembly come from the Cap server itself (its "Widget files" setting), next to the site
// key's endpoint: https://cap.example.com/<site key>/ -> https://cap.example.com/assets/widget.js.
// So the browser only talks to that server, and a Cap update brings the widget that matches it.
const props = defineProps({
  apiEndpoint: {
    type: String,
    required: true
  },
  theme: {
    type: String,
    default: 'light'
  },
  language: {
    type: String,
    default: 'en'
  }
})

const emit = defineEmits(['verify', 'expired'])
const capContainer = ref(null)
let widget = null

const assetUrl = (file) => new URL(`../assets/${file}`, props.apiEndpoint).href

const renderCap = async () => {
  // Otherwise the widget fetches its WebAssembly from a CDN
  window.CAP_CUSTOM_WASM_URL ??= assetUrl('cap_wasm_bg.wasm')
  window.CAP_CUSTOM_HASHWX_URL ??= assetUrl('hashwx.wasm')
  // Otherwise the widget's "Cap" link tells trycap.dev the form's address and where the visitor came from
  window.CAP_DISABLE_WIDGET_REF ??= true
  try {
    await loadCapScript(assetUrl('widget.js'))
  } catch {
    return
  }
  if (!capContainer.value) return

  capContainer.value.innerHTML = ''
  widget = document.createElement('cap-widget')
  widget.setAttribute('data-cap-api-endpoint', props.apiEndpoint)
  widget.setAttribute('data-cap-lang', props.language)
  widget.addEventListener('solve', (event) => emit('verify', event.detail.token))
  // A token expires after a while: the widget resets itself and the visitor solves it again
  widget.addEventListener('reset', () => emit('expired'))
  capContainer.value.appendChild(widget)
}

onMounted(() => {
  renderCap()
})

onBeforeUnmount(() => {
  widget?.remove()
  widget = null
})

defineExpose({
  reset: () => {
    if (widget?.reset) {
      widget.reset()
    } else {
      renderCap()
    }
  }
})
</script>

<style>
.cap-container.cap-dark cap-widget {
  --cap-background: #262626;
  --cap-border-color: #525252;
  --cap-color: #f5f5f5;
  --cap-checkbox-background: #404040;
  --cap-checkbox-border: 1px solid #737373;
}
</style>
