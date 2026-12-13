<template>
  <input-wrapper v-bind="inputWrapperProps">
    <template #label>
      <slot name="label" />
    </template>
    <div
      v-if="cameraUpload && isInWebcam"
      class="hidden sm:block w-full"
      :class="ui.container({ class: props.ui?.slots?.container })"
    >
      <ClientOnly>
      <CameraUpload
        v-if="cameraUpload"
        @upload-image="cameraFileUpload"
        @stop-webcam="closeWebcam"
      />
      </ClientOnly>
    </div>
    <div
      v-else
      :style="inputStyle"
      :class="ui.container({ class: [props.ui?.slots?.container, { 'cursor-pointer': !disabled && !loading }] })"
      @click="handleUploadZoneClick"
      @dragover.prevent="uploadDragoverEvent=true"
      @dragleave.prevent="uploadDragoverEvent=false"
      @drop.prevent="onUploadDropEvent"
    >
      <input
        ref="actual-input"
        class="hidden"
        :multiple="multiple"
        type="file"
        :name="name"
        :accept="acceptExtensions"
        @change="manualFileUpload"
      >
      <p :id="`${uploadDescriptionId}-status`" role="status" class="sr-only">{{ uploadAnnouncement }}</p>
      <div v-if="loading" class="text-neutral-600 dark:text-neutral-400">
        <Loader class="mx-auto h-6 w-6" />
        <p class="mt-2 text-center text-sm">
          {{ $t('forms.fileInput.uploadingFile') }}
        </p>
        <div v-if="uploadController" class="flex justify-center pb-2">
          <UButton ref="cancelUploadButton" type="button" color="neutral" variant="outline" size="sm" @click.stop="cancelUpload">
            {{ $t('forms.fileInput.cancelUpload') }}
          </UButton>
        </div>
      </div>
      <template v-else>
        <div v-if="files.length" class="flex flex-wrap items-center justify-center gap-4 mt-3">
          <uploaded-file
            v-for="(file, index) in files"
            :key="file.url"
            :file="file"
            :disabled="disabled"
            @remove="clearFile(index)"
          />
        </div>
        <button
          ref="choose-file"
          :id="id || name"
          type="button"
          class="flex flex-1 flex-col items-center justify-center w-full px-3 py-2 rounded-[inherit] text-sm text-neutral-700 dark:text-neutral-200 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-current disabled:cursor-not-allowed"
          :disabled="disabled || uploadLocked"
          :aria-describedby="uploadDescriptionIds"
          :aria-invalid="hasError || !!uploadError || undefined"
          :aria-label="label || accessibleLabel ? `${chooseFilesLabel} — ${label || accessibleLabel}` : undefined"
          @click="openFileUpload"
        >
          <Icon v-if="!files.length" name="i-heroicons-arrow-up-tray" class="size-5 mb-2" />
          {{ chooseFilesLabel }}
        </button>
        <p v-if="!files.length" :id="`${uploadDescriptionId}-limit`" class="pb-3 text-xs text-neutral-600 dark:text-neutral-300 text-center">
          {{ $t('forms.fileInput.sizeLimit', mbLimit) }}
        </p>
      </template>
      <div v-if="cameraUpload" class="w-full items-center justify-center my-2 hidden sm:flex">
        <UButton
          ref="open-camera"
          type="button"
          icon="i-heroicons-camera"
          :aria-label="$t('forms.barcodeInput.clickToOpenCamera')"
          :disabled="disabled || uploadLocked"
          :loading="loading"
          color="neutral"
          variant="outline"
          class="px-2"
          @click="openWebcam"
        />
      </div>
    </div>

    <p
      :id="`${uploadDescriptionId}-error`"
      role="alert"
      aria-live="assertive"
      aria-atomic="true"
      class="text-sm text-red-700 dark:text-red-300"
      :class="{ 'mt-2': uploadError }"
    >
      {{ uploadError }}
    </p>
    <template v-if="$slots.help" #help>
      <slot name="help" />
    </template>
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </input-wrapper>
</template>

<script>
import { useId } from 'vue'
import {inputProps, useFormInput} from '../useFormInput.js'
import UploadedFile from './components/UploadedFile.vue'
import CameraUpload from './components/CameraUpload.vue'
import { abortableFileRequest, storeFile, withFormFileRequestTimeout } from "~/lib/file-uploads.js"
import { formsApi } from '~/api'
import { submissionFilePreviews } from '~/lib/forms/submissionFilePreviews'
import { fileInputTheme } from '~/lib/forms/themes/file-input.theme.js'

export default {
  name: 'FileInput',
  components: {UploadedFile, CameraUpload},
  mixins: [],
  props: {
    ...inputProps,
    multiple: {type: Boolean, default: true},
    cameraUpload: {type: Boolean, default: false},
    mbLimit: {type: Number, default: 5},
    accept: {type: String, default: ''},
    moveToFormAssets: {type: Boolean, default: false},
    beginFileUpload: {type: Function, default: null},
    uploadLocked: {type: Boolean, default: false},
  },

  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: fileInputTheme
    })
    return {
      ...formInput,
      uploadDescriptionId: useId(),
      props
    }
  },

  data: () => ({
    files: [],
    uploadQueue: [],
    uploadController: null,
    releaseFileUpload: null,
    uploadDragoverEvent: false,
    loading: false,
    unmounting: false,
    uploadAnnouncement: '',
    uploadError: '',
    isInWebcam: false
  }),

  computed: {
    chooseFilesLabel() {
      return this.$t('forms.fileInput.chooseFiles', { n: this.multiple ? 1 : 0 })
    },
    uploadDescriptionIds() {
      return [
        this.descriptionIds,
        !this.files.length && `${this.uploadDescriptionId}-limit`,
        this.uploadAnnouncement && `${this.uploadDescriptionId}-status`,
        this.uploadError && `${this.uploadDescriptionId}-error`,
      ].filter(Boolean).join(' ') || undefined
    },
    currentUrl() {
      return this.form[this.name]
    },
    allowedExtensions() {
      return this.accept.split(',')
        .map(extension => extension.trim().replace(/^\./, '').toLowerCase())
        .filter(Boolean)
    },
    acceptExtensions() {
      return this.allowedExtensions.map(extension => '.' + extension).join(',') || null
    }
  },

  watch: {
    files: {
      deep: true,
      handler(files) {
        this.compVal = files.map((file) => file.url)
      }
    },
    'compVal': {
      deep: true,
      handler(newVal, oldVal) {
        // Newly uploaded files already have a local File. Their temporary
        // storage keys cannot be fetched as URLs when the initial value is null.
        if (!oldVal && this.files.length === 0) {
          this.handleCompValChange()
        }
      }
    }
  },

  mounted() {
    this.handleCompValChange()
  },

  beforeUnmount() {
    this.unmounting = true
    this.files.forEach(file => { if (file.src) URL.revokeObjectURL(file.src) })
    this.cancelUpload()
    this.releaseFileUpload?.()
    this.releaseFileUpload = null
  },

  methods: {
    storedFiles() {
      const values = Array.isArray(this.compVal) ? this.compVal : [this.compVal]
      const previews = this.form?.[submissionFilePreviews]?.get(this.name)
      return values.map(value => typeof value === 'object' ? value?.file_url : value)
        .filter(value => typeof value === 'string' && value)
        .map(url => ({
          url,
          // A restored upload key without a signed preview is not a relative URL.
          preview: previews?.get(url) ?? (/^(https?:\/\/|\/)/i.test(url) ? url : null)
        }))
    },
    handleCompValChange() {
      const stored = this.storedFiles()
      if (!stored.length || this.loading) return

      let changed = false

      this.loading = true
      return Promise.all(stored.map(({ url, preview }) => {
        const name = preview === url ? url.split(/[?#]/, 1)[0].split('/').pop() || url : url
        const fallback = { file: { name }, url }
        if (!preview) return fallback
        return this.getFileFromUrl(preview, fallback.file.name)
          .then(file => ({ file, url, src: this.getFileSrc(file) }))
          .catch(() => fallback)
      }))
        .then(files => {
          const current = this.storedFiles()
          changed = current.length !== stored.length || stored.some(({ url, preview }, index) =>
            url !== current[index].url || preview !== current[index].preview)
          if (this.unmounting || changed) {
            files.forEach(file => { if (file.src) URL.revokeObjectURL(file.src) })
            return
          }
          this.files = files
        })
        .finally(() => {
          if (this.unmounting) return
          this.loading = false
          if (changed) this.handleCompValChange()
          this.resumeQueuedUploads()
        })
    },
    clearAll() {
      // Revoke object URLs to prevent memory leaks
      this.files.forEach(f => {
        if (f && f.src) {
          URL.revokeObjectURL(f.src)
        }
      })
      this.files = []
    },
    clearFile(index) {
      const f = this.files[index]
      if (f && f.src) {
        URL.revokeObjectURL(f.src)
      }
      this.files.splice(index, 1)
      if (f) this.uploadAnnouncement = this.$t('forms.fileInput.fileRemoved', { name: f.file.name })
      this.$nextTick(() => this.$refs['choose-file']?.focus())
    },
    onUploadDropEvent(e) {
      this.uploadDragoverEvent = false
      this.droppedFiles(e.dataTransfer.files)
    },
    droppedFiles(droppedFiles, preserveError = false) {
      if (!droppedFiles?.length || this.disabled || this.uploadLocked) return

      const files = Array.from({ length: droppedFiles.length }, (_, index) =>
        droppedFiles[index] ?? droppedFiles.item?.(index)).filter(Boolean)
      if (this.loading) {
        this.releaseFileUpload ??= this.beginFileUpload?.()
        this.uploadQueue.push(files)
        return
      }

      const previousError = this.uploadError
      if (!preserveError) this.uploadError = ''
      const acceptedFiles = files.filter(file => {
        const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : ''
        return !this.allowedExtensions.length || this.allowedExtensions.includes(extension)
      })
      if (acceptedFiles.length < files.length) {
        const error = this.$t('forms.fileInput.invalidFileType', {
          types: this.allowedExtensions.join(', ')
        })
        if (error === previousError) {
          this.uploadError = ''
          this.$nextTick(() => { if (!this.uploadError) this.uploadError = error })
        } else {
          this.uploadError = error
        }
      }
      if (!acceptedFiles.length) return

      this.releaseFileUpload ??= this.beginFileUpload?.()
      this.loading = true
      this.uploadAnnouncement = this.$t('forms.fileInput.uploadingFile')
      const selectedFiles = this.multiple ? acceptedFiles : acceptedFiles.slice(0, 1)
      const controller = new AbortController()
      this.uploadController = controller
      this.$nextTick(() => {
        if (document.activeElement === document.body) this.$refs.cancelUploadButton?.$el?.focus()
      })

      return Promise.allSettled(selectedFiles.map(file => this.uploadFileToServer(file, controller.signal)))
        .then(results => {
          const uploadedFiles = results.filter(result => result.status === 'fulfilled').map(result => result.value)
          if (!controller.signal.aborted && results.some(result => result.status === 'rejected')) {
            this.uploadError = this.$t('forms.fileInput.uploadFailed')
          }
          if (uploadedFiles.length) {
            if (!this.multiple) this.clearAll()
            this.files.push(...uploadedFiles)
          }
          const uploadedFile = uploadedFiles.at(-1)
          this.uploadController = null
          this.finishUpload(uploadedFile ? this.$t('forms.fileInput.fileAdded', { name: uploadedFile.file.name }) : '')
        })
    },
    cancelUpload() {
      this.uploadQueue = []
      this.uploadController?.abort()
    },
    openFileUpload() {
      if (this.disabled || this.uploadLocked || this.loading || !this.$refs['actual-input']) return
      this.$refs['actual-input'].click()
    },
    handleUploadZoneClick(event) {
      if (!event.target.closest('button, input, a')) this.openFileUpload()
    },
    manualFileUpload(e) {
      this.droppedFiles(e.target.files)
      e.target.value = ''
    },
    openWebcam() {
      if (!this.cameraUpload || this.uploadLocked) {
        return
      }
      this.isInWebcam = true
    },
    closeWebcam() {
      this.isInWebcam = false
      this.$nextTick(() => this.$refs['open-camera']?.$el?.focus())
    },
    resumeQueuedUploads() {
      while (!this.loading && this.uploadQueue.length) {
        this.droppedFiles(this.uploadQueue.shift(), true)
      }
      if (!this.loading) {
        this.releaseFileUpload?.()
        this.releaseFileUpload = null
      }
    },
    finishUpload(message) {
      this.loading = false
      this.uploadAnnouncement = message
      this.resumeQueuedUploads()
      this.$nextTick(() => {
        if (document.activeElement === document.body) this.$refs['choose-file']?.focus()
      })
    },
    cameraFileUpload(file) {
      this.isInWebcam = false
      if (!this.droppedFiles([file])) {
        this.$nextTick(() => this.$refs['choose-file']?.focus())
      }
    },
    uploadFileToServer(file, signal) {
      return abortableFileRequest(signal, () => storeFile(file, { signal }).then(response => {
        const basename = file.name.split('.').slice(0, -1).join('.')
        const url = `${basename}_${response.uuid}.${response.extension}`
        return this.moveToFormAssets && !signal.aborted ? formsApi.assets.upload({ type: 'files', url }, { signal }) : { url }
      })).then(({ url }) => ({ file, url, src: this.getFileSrc(file) }))
    },
    getFileFromUrl(url, name) {
      return withFormFileRequestTimeout(async signal => {
        const response = await fetch(url, { signal })
        if (!response.ok) throw new Error('Could not retrieve the file')
        const data = await response.blob()
        return new File([data], name, { type: data.type || 'image/jpeg' })
      })
    },
    getFileSrc(file) {
      if (file.type && file.type.split('/')[0] === 'image') {
        return URL.createObjectURL(file)
      }
      return null
    }
  }
}
</script>
