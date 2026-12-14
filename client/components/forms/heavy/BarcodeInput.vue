<template>
  <input-wrapper v-bind="inputWrapperProps" :group-label-id="groupLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>

    <div
      v-if="isScanning"
      class="relative w-full"
    >
      <ClientOnly>
      <CameraUpload
        :is-barcode-mode="true"
        :decoders="decoders"
        @stop-webcam="stopScanning"
        @barcode-detected="handleBarcodeDetected"
      />
      </ClientOnly>
    </div>

    <div
      v-else-if="scannedValue"
      class="flex items-center justify-between border border-neutral-300 dark:border-neutral-600 w-full bg-white text-neutral-700 dark:bg-notion-dark-light dark:text-neutral-300 rounded-lg px-4 py-2"
    >
      <div class="flex-1 break-all">
        {{ scannedValue }}
      </div>
      <button
        v-if="!disabled"
        ref="scannerTrigger"
        type="button"
        :aria-label="$t('forms.barcodeInput.clearCode')"
        class="pt-1 text-neutral-400 hover:text-neutral-600"
        @click="clearValue"
      >
        <Icon
          name="i-heroicons-x-mark-20-solid"
          class="h-5 w-5"
        />
      </button>
    </div>
          
    <button
      v-else
      ref="scannerTrigger"
      type="button"
      :disabled="disabled"
      :style="inputStyle"
      class="cursor-pointer"
      :class="ui.container({ class: props.ui?.slots?.container })"
      :aria-label="[label || accessibleLabel, $t('forms.barcodeInput.clickToOpenCamera')].filter(Boolean).join(' — ')"
      :aria-describedby="descriptionIds"
      :aria-invalid="hasError || undefined"
      @click="startScanning"
    >
      <Icon
        name="i-material-symbols-barcode-scanner-rounded"
        class="w-6 h-6 text-neutral-500"
      />
      <span class="mt-2 text-sm text-neutral-600 dark:text-neutral-300 font-medium select-none">
        {{ $t('forms.barcodeInput.clickToOpenCamera') }}
      </span>
    </button>
    
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </input-wrapper>
</template>

<script>
import { useId } from 'vue'
import { inputProps, useFormInput } from '../useFormInput.js'
import CameraUpload from './components/CameraUpload.vue'
import { fileInputTheme } from '~/lib/forms/themes/file-input.theme.js'

export default {
  name: 'BarcodeInput',
  components: { CameraUpload },

  props: {
    ...inputProps,
    decoders: {
      type: Array,
      default: () => []
    },
  },

  setup(props, context) {
    const formInput = useFormInput(props, context, {
      variants: fileInputTheme
    })
    return {
      ...formInput,
      groupLabelId: useId(),
      props
    }
  },

  data: () => ({
    isScanning: false,
    scannedValue: null
  }),

  watch: {
    scannedValue: {
      handler(value) {
        this.compVal = value
      },
      immediate: true
    }
  },

  methods: {
    startScanning() {
      if (this.disabled) return
      this.isScanning = true
    },

    stopScanning() {
      this.isScanning = false
      this.$nextTick(() => this.$refs.scannerTrigger?.focus())
    },

    handleBarcodeDetected(code) {
      this.scannedValue = code
      this.stopScanning()
    },

    clearValue() {
      this.scannedValue = null
      this.$nextTick(() => this.$refs.scannerTrigger?.focus())
    }
  }
}
</script>

<style scoped>
video {
  /* Ensure the video displays properly */
  max-width: 100%;
  height: auto;
}
</style> 
