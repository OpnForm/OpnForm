<template>
  <InputWrapper
    v-bind="inputWrapperProps"
    :group-label-id="groupLabelId"
    wrapper-class="not-draggable"
  >
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <div
      class="rich-editor resize-y notranslate relative"
      :class="[
        ui.container({ class: props.ui?.slots?.container }),
        { 'theme-transparent': resolvedTheme === 'transparent', 'source-mode': isSource }
      ]"
      :style="inputStyle"
    >
      <MentionDropdown
        v-if="enableMentions && mentionState"
        :mention-state="mentionState"
        :mentions="mentions"
        :computed-variables="computedVariables"
        :content="{ position: 'bottom', align: 'start' }"
      >
        <span class="absolute left-4 bottom-2" />
      </MentionDropdown>
      
      <ClientOnly>
      <QuillyEditor
        :id="id ? id : name"
        ref="editor"
        v-if="!isFullscreen"
        v-model="compVal"
        :options="quillOptions"
        :disabled="disabled"
        :style="inputStyle"
        @ready="onEditorReady"
      />
        <template #fallback>
          <USkeleton class="w-full h-10" />
        </template>
      </ClientOnly>
      <template v-if="isSource && !isFullscreen">
        <textarea
          v-model="sourceHtml"
          class="rich-editor-source"
          aria-label="HTML source"
          spellcheck="false"
          @input="onSourceInput"
        />
        <p class="rich-editor-source-note">
          Only what the toolbar offers is kept: other tags (tables, images, div), classes and styles are removed when you go back to the editor.
        </p>
      </template>
    </div>

    <!-- Fullscreen Modal -->
  <UModal v-if="allowFullscreen" v-model:open="isFullscreen" fullscreen>
    <template #content>
    <div class="flex flex-col h-full">
      <div class="flex items-center justify-between p-4 border-b">
        <div>
          <h3 class="text-lg font-medium text-neutral-900 dark:text-white">
            {{ label || 'Rich Text Editor' }}
          </h3>
        </div>
        <UButton
          @click="closeFullscreen"
          variant="ghost"
          size="sm"
          icon="i-heroicons-x-mark"
          :ui="{ rounded: 'rounded-md' }"
          title="Exit fullscreen"
        />
      </div>

      <!-- Editor Container for Fullscreen -->
      <div class="flex-1 overflow-hidden">
        <div 
          class="rich-editor h-full" 
          :class="{ 'theme-transparent': resolvedTheme === 'transparent', 'source-mode': isSource }"
          style="resize: none;"
        >
          <MentionDropdown
            v-if="enableMentions && mentionState"
            :mention-state="mentionState"
            :mentions="mentions"
            :computed-variables="computedVariables"
            :content="{ position: 'bottom', align: 'start' }"
          >
            <span class="absolute right-4 top-24" />
          </MentionDropdown>
          
          <ClientOnly>
            <QuillyEditor
              v-model="compVal"
              :options="modalQuillOptions"
              :disabled="disabled"
              :style="{ height: '100%' }"
              @ready="onEditorReady"
            />
            <template #fallback>
              <USkeleton class="w-full h-full" />
            </template>
          </ClientOnly>
          <template v-if="isSource">
            <textarea
              v-model="sourceHtml"
              class="rich-editor-source"
              aria-label="HTML source"
              spellcheck="false"
              @input="onSourceInput"
            />
            <p class="rich-editor-source-note">
              Only what the toolbar offers is kept: other tags (tables, images, div), classes and styles are removed when you go back to the editor.
            </p>
          </template>
        </div>
      </div>
    </div>
    </template>
  </UModal>

    <template
      v-if="$slots.help"
      #help
    >
      <slot name="help" />
    </template>

    <template
      v-if="maxCharLimit && showCharLimit"
      #bottom_after_help
    >
      <small :class="ui.help({ class: props.ui?.slots?.help })">
        {{ charCount }}/{{ maxCharLimit }}
      </small>
    </template>

    <template
      v-if="$slots.error"
      #error
    >
      <slot name="error" />
    </template>
  </InputWrapper>
</template>

<script setup>
import Quill from 'quill'
import { inputProps, useFormInput } from '../useFormInput.js'
import QuillyEditor from './components/QuillyEditor.vue'
import MentionDropdown from './components/MentionDropdown.vue'
import registerMentionExtension from '~/lib/quill/quillMentionExtension.js'
import { TOOLBAR_COLORS, showUnlistedColors } from '~/lib/quill/toolbarColors.js'
import { formatHtmlSource, readHtmlSource } from '~/lib/quill/htmlSource.js'
import { sanitizeQuillHtml } from '~/lib/quill/sanitizeQuillHtml.js'
import { richTextAreaInputTheme } from '~/lib/forms/themes/rich-text-area-input.theme.js'

// Global icon registration - only happens once
if (import.meta.client) {
  const icons = Quill.import("ui/icons")
  if (!icons["fullscreen"]) {
    icons["fullscreen"] = `<svg viewBox="0 0 18 18" width="14" height="14">
      <path fill="none" class="ql-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M2.8 2.8v3.4m0-3.4h3.4m-3.4 0L6.8 6.8M2.8 15.2v-3.4m0 3.4h3.4m-3.4 0L6.8 11.2M15.2 2.8h-3.4m3.4 0v3.4m0-3.4L11.2 6.8m4 8.4h-3.4m3.4 0v-3.4m0 3.4L11.2 11.2"/>
    </svg>`
  }
  if (!icons["source"]) {
    icons["source"] = `<svg viewBox="0 0 18 18" width="14" height="14">
      <path fill="none" class="ql-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.2" d="M6 5L2 9l4 4M12 5l4 4-4 4M10.5 3.5l-3 11"/>
    </svg>`
  }
}

const props = defineProps({
  ...inputProps,
  maxCharLimit: { type: Number, required: false, default: null },
  editorOptions: {
    type: Object,
    default: () => ({})
  },
  enableMentions: {
    type: Boolean,
    default: false
  },
  mentions: {
    type: Array,
    default: () => []
  },
  computedVariables: {
    type: Array,
    default: () => []
  },
  allowFullscreen: {
    type: Boolean,
    default: false
  },
  enableImage: {
    type: Boolean,
    default: false
  },
  // A toolbar button that shows the HTML to edit it as text, for the form's builders.
  allowSource: {
    type: Boolean,
    default: false
  }
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const slots = useSlots()
const groupLabelId = useId()
const { compVal, inputStyle, inputWrapperProps, ui, resolvedTheme, descriptionIds, hasError } = useFormInput(props, { emit, slots }, {
  variants: richTextAreaInputTheme,
  additionalVariants: {
    focused: true // focus style is handled via focus-within by CSS
  }
})
const editor = ref(null)
const editorRoot = shallowRef(null)
const mentionState = ref(null)

// Fullscreen functionality
const isFullscreen = ref(false)

const openFullscreen = () => {
  if (isSource.value) toggleSource({ focus: false })
  isFullscreen.value = true
}

// HTML source mode (allowSource): the editor gives way to its HTML, one block a line, to paste
// or fix markup by hand. The value follows the text as it is typed, so saving keeps it; going
// back, Quill keeps what its formats allow and that becomes the value.
const isSource = ref(false)
const sourceHtml = ref('')
const currentQuill = shallowRef(null)
// The HTML as shown on entering, and the value it came from
let sourceStart = { text: '', value: null }

const toggleSource = async ({ focus = true } = {}) => {
  if (!isSource.value) {
    sourceHtml.value = formatHtmlSource(compVal.value || '')
    sourceStart = { text: sourceHtml.value, value: compVal.value }
    isSource.value = true
    return
  }
  isSource.value = false
  const quill = currentQuill.value
  if (!quill) return
  // Unchanged HTML is left as it was: going through Quill again would rewrite what it writes
  // differently from the saved value (a link's rel), and the form would count as changed.
  if (sourceHtml.value !== sourceStart.text) {
    quill.clipboard.dangerouslyPasteHTML(sanitizeQuillHtml(readHtmlSource(sourceHtml.value)), 'silent')
    compVal.value = quill.getSemanticHTML()
  }
  if (!focus) return
  // Once the editor is shown again, or the focus stays on the source button and keeps it highlighted
  await nextTick()
  quill.focus()
}

const onSourceInput = () => {
  compVal.value = sourceHtml.value === sourceStart.text
    ? sourceStart.value
    : sanitizeQuillHtml(readHtmlSource(sourceHtml.value))
}

const closeFullscreen = () => {
  isFullscreen.value = false
}

// Handle keyboard shortcuts
defineShortcuts({
  escape: {
    usingInput: true,
    handler: () => {
      if (isFullscreen.value) {
        closeFullscreen()
      }
    }
  }
})

// Add this watch to clean up empty HTML content
watch(compVal, (val) => {
  if (val && val.replace(/<[^>]*>/g, '').trim() === '') {
    compVal.value = null
  }
}, { immediate: true })

// Initialize mention extension - always register blot to prevent crashes
if (import.meta.client) {
  // Always register mention blot globally for backward compatibility
  // This ensures any content with mentions can be parsed without crashing
  mentionState.value = registerMentionExtension(Quill)
}

watchEffect(() => {
  const root = editorRoot.value
  if (!root) return

  root.setAttribute('role', 'textbox')
  root.setAttribute('aria-multiline', 'true')
  if (!isFullscreen.value && !slots.label && (props.label || props.accessibleLabel)) {
    root.setAttribute('aria-labelledby', groupLabelId)
    root.removeAttribute('aria-label')
  } else {
    root.removeAttribute('aria-labelledby')
    root.setAttribute('aria-label', props.label || props.accessibleLabel || t('forms.richTextInput.label'))
  }
  root.setAttribute('aria-required', String(props.required))
  root.setAttribute('aria-disabled', String(props.disabled))
  root.setAttribute('aria-invalid', String(!!hasError.value))
  if (descriptionIds.value) root.setAttribute('aria-describedby', descriptionIds.value)
  else root.removeAttribute('aria-describedby')
})

// Quill renders its palettes with custom buttons. Add the missing names and Space activation.
const colorPickerNames = {
  color: { picker: 'forms.richTextInput.textColor', none: 'forms.richTextInput.defaultColor' },
  background: { picker: 'forms.richTextInput.highlightColor', none: 'forms.richTextInput.noHighlight' },
}
const configureColorPicker = (quillInstance, format) => {
  const picker = quillInstance.theme.pickers?.find(item => item.container.classList.contains(`ql-${format}`))
  if (!picker) return
  const names = colorPickerNames[format]

  picker.label.setAttribute('aria-label', t(names.picker))
  picker.label.addEventListener('keydown', event => {
    if (event.key !== ' ') return
    event.preventDefault()
    picker.togglePicker()
  })
  picker.container.querySelectorAll('.ql-picker-item').forEach(option => {
    const color = option.dataset.value
    option.setAttribute('aria-label', color ? t('forms.richTextInput.colorValue', { color }) : t(names.none))
    if (!color) option.setAttribute('title', t(names.none))
    option.addEventListener('keydown', event => {
      if (event.key !== ' ') return
      event.preventDefault()
      option.click()
    })
  })
}

const onEditorReady = (quillInstance) => {
  currentQuill.value = quillInstance
  editorRoot.value = quillInstance.root
  configureColorPicker(quillInstance, 'color')
  configureColorPicker(quillInstance, 'background')
  showUnlistedColors(quillInstance)
  // If we have a mention module, get its state
  if (props.enableMentions && quillInstance) {
    const mentionModule = quillInstance.getModule('mention')
    if (mentionModule && mentionModule.state) {
      mentionState.value = mentionModule.state
    }
  }

  // Limit the number of characters
  if (props.maxCharLimit) {
    quillInstance.on('text-change', function() {
      if (quillInstance.getLength() > props.maxCharLimit) {
        quillInstance.deleteText(props.maxCharLimit, quillInstance.getLength())
      }
    })
  }
}

const buildQuillOptions = (includeFullscreen = false) => {
  // Build formats array dynamically based on enabled features. Every format kept here has its
  // control in the toolbar, so text pasted with it shows it and can lose it; "clean" takes off
  // them all. Quill drops any other format when text is pasted.
  const baseFormats = ['bold', 'color', 'background', 'italic', 'link', 'strike', 'underline', 'header', 'list', 'align']
  
  const baseOptions = {
    placeholder: props.placeholder || '',
    theme: 'snow',
    formats: baseFormats,
    modules: {
      toolbar: [
        [{ header: [1, 2, 3, 4, 5, 6, false] }],
        ['bold', 'italic', 'underline', 'strike'],
        ['link'],
        [{ list: 'ordered' }, { list: 'bullet' }],
        [{ align: [] }],
        [{ color: TOOLBAR_COLORS }, { background: TOOLBAR_COLORS }],
        ['clean'],
        ...(props.enableImage ? [['image']] : []),
      ],
      keyboard: {
        bindings: {
          tab: {
            key: 'Tab',
            handler: () => true // Allow Tab to navigate out of editor for accessibility
          }
        }
      },
      ...(props.enableImage ? {
        resize: {
          modules: ['DisplaySize', 'Toolbar', 'Resize', 'Keyboard'],
          keyboardSelect: true,
          tools: ['left', 'center', 'right', 'full']
        }
      } : {})
    }
  }

  const mergedOptions = { 
    ...baseOptions, 
    ...props.editorOptions, 
    modules: { 
      ...baseOptions.modules, 
      ...props.editorOptions.modules 
    } 
  }
  
  // Ensure mention format is always included when mentions are enabled
  // (must be done after merge to not be overwritten by editorOptions.formats)
  if (props.enableMentions) {
    const formats = mergedOptions.formats || baseFormats
    if (!formats.includes('mention')) {
      mergedOptions.formats = [...formats, 'mention']
    }
  }
  
  // Add the source button to the toolbar if enabled, and the fullscreen one if requested (not in
  // the fullscreen editor itself). Both editors share the source mode: the inline one is not
  // there while the fullscreen one is, and the editor shown last is currentQuill.
  const handlers = {}
  if (props.allowSource) {
    mergedOptions.modules.toolbar.push(['source'])
    handlers.source = () => toggleSource()
  }
  if (includeFullscreen && props.allowFullscreen) {
    mergedOptions.modules.toolbar.push(['fullscreen'])
    handlers.fullscreen = () => openFullscreen()
  }
  if (Object.keys(handlers).length) {
    mergedOptions.modules.toolbar = {
      container: mergedOptions.modules.toolbar,
      handlers
    }
  }

  // Add image and resize alignment formats if enabled
  if (props.enableImage) {
    const formats = mergedOptions.formats || baseFormats
    const toAdd = ['image', 'resize-inline', 'resize-block'].filter((f) => !formats.includes(f))
    if (toAdd.length) {
      mergedOptions.formats = [...formats, ...toAdd]
    }
  }
  
  // Add mentions module and toolbar button if enabled
  if (props.enableMentions) {
    mergedOptions.modules.mention = true
    
    // Handle toolbar container properly
    const toolbar = mergedOptions.modules.toolbar
    if (toolbar.container) {
      toolbar.container.push(['mention'])
    } else {
      mergedOptions.modules.toolbar.push(['mention'])
    }
  }
  
  return mergedOptions
}

const quillOptions = computed(() => buildQuillOptions(true))
const modalQuillOptions = computed(() => buildQuillOptions(false))

const charCount = computed(() => {
  return compVal.value ? compVal.value.replace(/<[^>]*>/g, '').trim().length : 0
})

const showCharLimit = computed(() => {
  return props.maxCharLimit && props.maxCharLimit > 0
})
</script>

<style lang="scss">
@reference '../../../css/app.css';

// Transparent theme specific styles
.rich-editor.theme-transparent {
  .ql-editor {
    padding: 12px 0;
  }
}

.rich-editor {
  .ql-container {
    border-bottom: 0px !important;
    border-right: 0px !important;
    border-left: 0px !important;
    font-size: var(--font-size);

    .ql-editor {
      min-height: 100px !important;
    }
  }

  .ql-toolbar {
    border-top: 0px !important;
    border-right: 0px !important;
    border-left: 0px !important;
  border-bottom: 1px solid var(--color-neutral-300);
  :where(.dark) & {
    border-bottom: 1px solid var(--color-neutral-600);
  }
  }

  .ql-header {
    @apply rounded-md;
  }

  // The palettes' first swatch, no color (lib/quill/toolbarColors.js): a crossed-out bar above
  // the colors.
  .ql-snow .ql-color-picker .ql-picker-item:not([data-value]) {
    width: calc(100% - 4px);
    background: linear-gradient(to top right, transparent calc(50% - 1px), #e60000, transparent calc(50% + 1px)) #fff;
    border-color: var(--color-neutral-300);
  }

  .ql-editor.ql-blank:before {
    @apply text-neutral-400 dark:text-neutral-500 not-italic;
  }

  .ql-snow .ql-toolbar .ql-picker-item.ql-selected,
  .ql-snow .ql-toolbar .ql-picker-item:hover,
  .ql-snow .ql-toolbar .ql-picker-label.ql-active,
  .ql-snow .ql-toolbar .ql-picker-label:hover,
  .ql-snow .ql-toolbar button.ql-active,
  .ql-snow .ql-toolbar button:focus,
  .ql-snow .ql-toolbar button:hover,
  .ql-snow.ql-toolbar .ql-picker-item.ql-selected,
  .ql-snow.ql-toolbar .ql-picker-item:hover,
  .ql-snow.ql-toolbar .ql-picker-label.ql-active,
  .ql-snow.ql-toolbar .ql-picker-label:hover,
  .ql-snow.ql-toolbar button.ql-active,
  .ql-snow.ql-toolbar button:focus,
  .ql-snow.ql-toolbar button:hover {
    @apply text-blue-500;
  }
}

.ql-mention {
  padding-top: 0px !important;
}
.ql-mention::after {
  content: '@';
  font-size: 16px;
}


.rich-editor, .mention-input {
  span[mention] {
    @apply inline-flex items-center align-baseline leading-tight text-sm relative bg-blue-100 text-blue-800 border border-blue-200 rounded-md px-1 py-0.5 mx-0.5;
    max-width: 200px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}

/* HTML source mode: the textarea in place of the editor; of the toolbar, only its button works */
.rich-editor.source-mode {
  .ql-container {
    display: none;
  }

  .ql-toolbar .ql-formats > :not(.ql-source) {
    opacity: 0.4;
    pointer-events: none;
  }

  .ql-toolbar button.ql-source .ql-stroke {
    @apply stroke-blue-500;
  }
}

.rich-editor-source {
  @apply block w-full min-h-[200px] p-3 font-mono text-xs bg-transparent border-0 outline-none resize-y;
}

.rich-editor-source-note {
  @apply px-3 pb-2 text-xs text-neutral-500 dark:text-neutral-400;
}

/* Fullscreen editor styles */
.rich-editor.h-full.source-mode {
  @apply flex flex-col;

  .quilly-editor {
    height: auto !important;
  }

  .rich-editor-source {
    @apply flex-1 min-h-0 resize-none;
  }
}

.rich-editor.h-full .ql-container {
  height: calc(100% - 42px) !important; /* Subtract toolbar height */
}

.rich-editor.h-full .ql-editor {
  height: 100% !important;
  min-height: 100% !important;
}
</style>
