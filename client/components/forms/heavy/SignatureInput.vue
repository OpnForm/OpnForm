<template>
  <InputWrapper v-bind="inputWrapperProps" :group-label-id="groupLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <div
      v-if="loading || file"
      :class="ui.container({ class: props.ui?.slots?.container })"
    >
      <div
        v-if="loading"
        class="text-neutral-600 dark:text-neutral-400"
      >
        <Loader class="mx-auto h-6 w-6" />
        <p role="status" class="mt-2 text-center text-sm text-neutral-500">
          {{ $t('forms.fileInput.uploadingFile') }}
        </p>
        <div class="flex justify-center pb-2">
          <UButton ref="cancelUploadButton" type="button" color="neutral" variant="outline" size="sm" @click="cancelUpload">
            {{ $t('forms.fileInput.cancelUpload') }}
          </UButton>
        </div>
      </div>
    
      <uploaded-file
        v-else
        :key="file.url"
        :file="file"
        :show-remove="false"
        :disabled="disabled"
      />
    </div>

    <VueSignaturePad
      v-if="!file"
      v-show="!loading"
      ref="signaturePad"
      class="not-draggable"
      :class="ui.container({ class: props.ui?.slots?.container })"
      :style="inputStyle"
      height="150px"
      :name="name"
      :options="{ onEnd, penColor }"
      :tabindex="disabled ? -1 : 0"
      @pointerdown="!disabled && $event.currentTarget.focus()"
    />

    <template #bottom_after_help>
      <small
        v-if="!file && !loading"
        :class="ui.help({ class: props.ui?.slots?.help })"
        class="flex-auto"
      >
        <input
          ref="actual-input"
          class="hidden"
          :multiple="false"
          type="file"
          accept=".pdf,.png,.jpg,.jpeg"
          @change="manualFileUpload"
        >
        <button
          ref="uploadSignature"
          type="button"
          :class="ui.help({ class: props.ui?.slots?.help })"
          :aria-label="[$t('forms.signatureInput.uploadFileInstead'), label || accessibleLabel].filter(Boolean).join(' — ')"
          :aria-describedby="descriptionIds"
          :aria-invalid="hasError || undefined"
          :disabled="disabled || uploadLocked"
          @click="openFileUpload"
        >{{ $t('forms.signatureInput.uploadFileInstead') }}</button>
      </small>

      <small v-if="!loading" :class="ui.help({ class: props.ui?.slots?.help })">
        <button
          ref="clearSignature"
          type="button"
          :class="ui.help({ class: props.ui?.slots?.help })"
          :aria-label="[$t('forms.signatureInput.clear'), label || accessibleLabel].filter(Boolean).join(' — ')"
          :disabled="disabled || uploadLocked"
          @click="clear"
        >{{ $t('forms.signatureInput.clear') }}</button>
      </small>
    </template>

    <p role="alert" class="text-sm text-red-700 dark:text-red-300" :class="{ 'mt-2': uploadError }">
      {{ uploadError }}
    </p>
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </InputWrapper>
</template>

<script>
import { useId } from 'vue'
import { VueSignaturePad } from 'vue-signature-pad'
import { inputProps, useFormInput } from '../useFormInput.js'
import { abortableFileRequest, storeFile } from '~/lib/file-uploads.js'
import { getNormalizedSignatureData } from '~/lib/forms/normalize-signature.js'
import { signatureInputTheme } from '~/lib/forms/themes/signature-input.theme.js'

export default {
  name: 'SignatureInput',
  components: { VueSignaturePad },

  props: {
    ...inputProps,
    beginFileUpload: { type: Function, default: null },
    uploadLocked: { type: Boolean, default: false },
  },

  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: signatureInputTheme
    })
    return {
      ...formInput,
      groupLabelId: useId(),
      props
    }
  },

  data: () => ({
    file: null,
    loading: false,
    uploadError: '',
    uploadController: null,
    releaseFileUpload: null,
    unmounting: false,
  }),

  watch: {
    file: {
      handler(file) {
        this.compVal = file?.url || null
      }
    }
  },

  computed: {
    penColor() {
      return this.isDark ? '#fff' : '#000'
    }
  },
  
  mounted() {
    this.$nextTick(() => {
      if (this.$refs.signaturePad) {
        this.$refs.signaturePad.resizeCanvas()
      }
    })
  },

  beforeUnmount() {
    this.unmounting = true
    this.cancelUpload()
    this.finishFileUpload()
  },

  methods: {
    clear() {
      if (this.uploadLocked) return
      this.uploadError = ''
      this.file = null
      this.$refs.signaturePad?.clearSignature()
      this.onEnd()
    },
    onEnd() {
      if (!this.$refs.signaturePad) {
        this.form[this.name] = null
        return
      }

      if (this.disabled) {
        this.$refs.signaturePad.clearSignature()
      } else {
        this.form[this.name] = getNormalizedSignatureData(this.$refs.signaturePad)
      }
    },
    openFileUpload() {
      if (this.disabled || this.uploadLocked || this.loading || !this.$refs['actual-input']) return
      this.$refs['actual-input'].click()
    },
    manualFileUpload(e) {
      const file = e.target.files.item(0)
      if (file) this.uploadFileToServer(file)
    },
    uploadFileToServer(file) {
      if (this.disabled || this.uploadLocked || this.loading) return
      this.releaseFileUpload = this.beginFileUpload?.()
      this.uploadError = ''
      this.loading = true
      const controller = new AbortController()
      this.uploadController = controller
      this.$nextTick(() => {
        if (document.activeElement === document.body) this.$refs.cancelUploadButton?.$el?.focus()
      })
      return abortableFileRequest(controller.signal, signal => storeFile(file, { signal }))
        .then((response) => {
          if (this.unmounting || controller.signal.aborted) return
          this.file = {
            file: file,
            url: file.name.split('.').slice(0, -1).join('.') + '_' + response.uuid + '.' + response.extension,
            src: this.getFileSrc(file)
          }
        })
        .catch(() => {
          if (!this.unmounting && !controller.signal.aborted) {
            this.file = null
            this.uploadError = this.$t('forms.fileInput.uploadFailed')
          }
        })
        .finally(() => {
          this.finishFileUpload()
          if (!this.unmounting) {
            this.$nextTick(() => {
              // The pad can resize to zero while hidden if the viewport changes.
              const pad = this.$refs.signaturePad
              if (pad?.signaturePad?.canvas?.width === 0) pad.resizeCanvas()
              if (document.activeElement === document.body) {
                const action = this.$refs.uploadSignature || this.$refs.clearSignature
                action?.focus()
              }
            })
          }
        })
    },
    cancelUpload() {
      this.uploadController?.abort()
    },
    finishFileUpload() {
      this.uploadController = null
      this.loading = false
      this.releaseFileUpload?.()
      this.releaseFileUpload = null
    },
    getFileSrc(file) {
      if (file.type && file.type.split('/')[0] === 'image') {
        return URL.createObjectURL(file)
      }
      return null
    }
  },
}
</script>
