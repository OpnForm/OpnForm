<template>
  <div
    v-if="form"
    ref="formRoot"
    class="open-complete-form flex flex-col min-h-full"
    :inert="isRestoringDraft || undefined"
    :aria-busy="isRestoringDraft || undefined"
    :dir="form?.layout_rtl ? 'rtl' : 'ltr'"
    :style="formStyle"
  >
    <ClientOnly>
      <LazyOpenFormsComponentsSdkBridgeHost
        v-if="shouldLoadSdkBridge"
        :form="form"
        :form-manager="formManager"
        :dark-mode="darkMode"
        @ready="handleSdkBridgeReady"
      />
    </ClientOnly>
    <v-transition name="fade" mode="out-in">
      <div v-if="formManager.state.editLoadFailed" key="retry-edit" class="text-center p-6">
        <UButton
          data-test="retry-edit"
          icon="i-heroicons-arrow-path"
          :loading="formManager.state.isProcessing"
          @click="formManager.initialize({ submissionId, urlParams: getUrlParams() })"
        >
          {{ t('publicSite.publicUnexpectedError', 'Something went wrong. Please try again.') }}
        </UButton>
      </div>
      <div v-else-if="formRoot && formManager.state.paymentRecovery" key="payment-recovery" class="space-y-4 p-6 text-center">
        <Loader v-if="formManager.state.paymentRecovery === 'waiting'" class="mx-auto size-6" />
        <template v-else>
          <p role="status">
            {{ t('forms.payment.interrupted', 'Your payment was processed, but we could not confirm that your response was saved. Check before resubmitting to avoid a duplicate.') }}
          </p>
          <div class="flex flex-wrap justify-center gap-2">
            <UButton data-test="resume-payment" @click="formManager.resumePayment()">
              {{ t('forms.payment.resume', 'Continue without paying again') }}
            </UButton>
            <UButton variant="outline" data-test="new-response" @click="restart">
              {{ t('forms.payment.start_new', 'Start a new response with a new payment') }}
            </UButton>
          </div>
        </template>
      </div>
      <div v-else-if="isAutoSubmit" key="auto-submit" class="text-center p-6">
        <Loader class="h-6 w-6 text-blue-500 mx-auto" />
      </div>

      <component
        v-else-if="form && formManager && form"
        :key="'form'+form.presentation_style"
        :is="FormComponent"
        :form-manager="formManager"
        @submit="triggerSubmit"
        @invalid="focusValidationError"
        class="flex flex-col grow"
      >
        <template #password v-if="isPublicFormPage && form.is_password_protected" >
          <div class="w-full">
            <div class="form-group flex flex-wrap w-full max-w-sm mx-auto">
              <div class="relative w-full px-2">
                <text-input :form="passwordForm" name="password" native-type="password" :label="t('forms.password_label')" required :help="t('forms.password_protected')" @keydown.enter.prevent="passwordEntered" />
                <p role="status" class="sr-only">{{ passwordForm.errors.get('password') }}</p>
              </div>
            </div>
            <div class="flex flex-wrap justify-center w-full text-center">
              <open-form-button :form="form" class="my-4 px-8" @click="passwordEntered">
                {{ t('forms.submit') }}
              </open-form-button>
            </div>
          </div>
        </template>
        
        <template
          #alerts
          v-if="isPublicFormPage && (form.is_closed || form.visibility=='closed' || form.max_number_of_submissions_reached)"
        >
          <LazyUAlert
            v-if="form.is_closed || form.visibility=='closed'"
            icon="i-heroicons-lock-closed-20-solid"
            color="warning"
            variant="subtle"
            class="m-2 my-4"
          >
            <template #description>
              <div class="break-words whitespace-break-spaces" v-html="form.closed_text" />
            </template>
          </LazyUAlert>
          <LazyUAlert
            v-else
            icon="i-heroicons-lock-closed-20-solid"
            color="warning"
            variant="subtle"
            class="m-2 my-4"
          >
            <template #description>
              <div class="break-words whitespace-break-spaces" v-html="form.max_submissions_reached_text" />
            </template>
          </LazyUAlert>
        </template>

        <template #cleanings>
          <component
            :is="FormCleanings"
            v-if="shouldShowFormCleanings"
            :hideable="true"
            class="mb-4 mx-2"
            :form="form"
            :specify-form-owner="true"
            :use-cookie-dismissal="true"
          />
        </template>

        <!-- Submitted view provided to renderer -->
        <template #after-submit>
          <div
            v-if="form.submitted_text"
            ref="submissionConfirmation"
            tabindex="-1"
            role="group"
            :aria-label="t('forms.submission_confirmation')"
            :aria-describedby="submissionConfirmationId"
          >
            <TextBlock
              :id="submissionConfirmationId"
              class="form-description text-neutral-700 dark:text-neutral-300 whitespace-pre-wrap"
              :content="form.submitted_text"
              :mentions-allowed="true"
              :form="form"
              :form-data="submittedData"
            />
          </div>
          <div class="flex flex-col w-full gap-2 mt-4">
            <div class="flex gap-2 items-center">
              <open-form-button
                v-if="pdfDownloadEnabled"
                :form="form"
                icon="i-heroicons-document-arrow-down"
                native-type="button"
                @click="downloadPdf"
              >
                {{ form.pdf_download_button_text || t('forms.buttons.download_pdf', 'Download PDF') }}
              </open-form-button>
              <open-form-button
                v-if="form.re_fillable"
                :form="form"
                icon="i-lucide-rotate-ccw"
                @click="restart"
              >
                {{ form.re_fill_button_text || t('forms.buttons.re_fill') }}
              </open-form-button>
              <open-form-button
                v-if="form.editable_submissions && submissionId"
                :form="form"
                @click="editSubmission"
              >
                {{ form.editable_submissions_button_text }}
              </open-form-button>
            </div>
          </div>
        </template>
      </component>
    </v-transition>

    <template v-if="!isAutoSubmit">
      <component
        :is="FirstSubmissionModal"
        v-if="showFirstSubmissionModal"
        :show="true"
        :form="form"
        @close="showFirstSubmissionModal=false"
      />
    </template>
  </div>
</template>

<script setup>
import { useFormManager } from '~/lib/forms/composables/useFormManager'
import { FormMode } from "~/lib/forms/FormModeStrategy.js"
import OpenFormButton from './OpenFormButton.vue'
import VTransition from '~/components/global/transitions/VTransition.vue'
import { useForm } from '~/composables/useForm'
import { useAlert } from '~/composables/useAlert'
import { useI18n } from 'vue-i18n'
import { defaultPublicLocale, getPublicLocalePrefix } from '~/lib/public-site-routes'
import { useIsIframe } from '~/composables/useIsIframe'
import Loader from '~/components/global/Loader.vue'
import { tailwindcssPaletteGenerator } from '~/lib/colors.js'
import { useRouter } from 'vue-router'
import { clearFormatterCache } from '~/components/forms/components/FormSubmissionFormatter.js'
import { clearLoadedMentionCache } from '~/lib/forms/mention-parser-loader.js'

const OpenForm = defineAsyncComponent(() => import('./OpenForm.vue'))
const OpenFormFocused = defineAsyncComponent(() => import('./OpenFormFocused.vue'))
const FormCleanings = defineAsyncComponent(() => import('../../pages/forms/show/FormCleanings.vue'))
const FirstSubmissionModal = defineAsyncComponent(() => import('~/components/open/forms/components/FirstSubmissionModal.vue'))

const props = defineProps({
  form: { type: Object, required: true },
  mode: {
    type: String,
    default: FormMode.LIVE,
    validator: (value) => Object.values(FormMode).includes(value)
  },
  darkMode: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['submitted', 'password-entered', 'restarted'])

const { t, locale, localeCodes, loadLocaleMessages } = useI18n()
const route = useRoute()
const router = useRouter()
const nuxtApp = useNuxtApp()
const alert = useAlert()
const workingFormStore = shallowRef(null)
const passwordForm = useForm({ password: null })
const formRoot = ref(null)
// Removed unused hidePasswordDisabledMsg (was always false and unused)
// submission_id is a public UUID identifier
const submissionId = ref(route.query.submission_id || null)
const pdfDownloadUrl = ref(null)
// Match SSR markup while keeping browser-only draft restoration non-interactive.
const isRestoringDraft = ref(!!props.form.auto_save && !submissionId.value)
const submittedData = ref(null)
const submissionConfirmation = ref(null)
const submissionConfirmationId = useId()
const showFirstSubmissionModal = ref(false)

watch(submissionConfirmation, (element) => {
  if (props.mode === FormMode.LIVE) element?.focus()
}, { flush: 'post' })

const getUrlParams = () => {
  const params = new URLSearchParams()
  Object.entries(route.query).forEach(([key, value]) => {
    const values = Array.isArray(value) ? value : [value]
    values.forEach(value => params.append(key, value ?? ''))
  })
  return params
}

// Check for auto_submit parameter during setup
const isAutoSubmit = ref(getUrlParams().get('auto_submit') === 'true')


// Create a reactive reference directly from the prop
const darkModeRef = toRef(props, 'darkMode')
// Create a reactive reference for the mode prop
const modeRef = toRef(props, 'mode')

// Provide theme context for components outside OpenForm (password input, TextBlock)
provide('formTheme', computed(() => props.form.theme || 'default'))
provide('formSize', computed(() => props.form.size || 'md'))  
provide('formBorderRadius', computed(() => props.form.border_radius || 'small'))
provide('formPresentationStyle', computed(() => props.form.presentation_style || 'classic'))

let activeForm = true
let formManager = null
let initialization
let restoreDraftAfterHydration = false
let draftRestoration = Promise.resolve()
const sdkBridge = shallowRef(null)
let resolveSdkBridgeReady
const sdkBridgeReady = new Promise((resolve) => {
  resolveSdkBridgeReady = resolve
})

// Exposed before the first await: a parent's template ref gets this component as soon as its setup
// starts, so what is exposed after an await never reaches it (the editor preview's Re-start).
defineExpose({
  restart,
  get formManager() {
    return formManager
  },
})

if (props.form) {
  formManager = useFormManager(props.form, props.mode, {
    darkMode: darkModeRef,
    mode: modeRef,
    onRestart: setSubmissionMetadata,
    onRecoveredSubmission: setSubmissionMetadata,
  })

  // Hydrate the server's answers first. Browser-only drafts must update mounted
  // controls, rather than hydrating a different value into the server's markup.
  restoreDraftAfterHydration = import.meta.client && nuxtApp.isHydrating &&
    !submissionId.value && formManager.pendingSubmission.enabled.value
  if (restoreDraftAfterHydration) {
    formManager.pendingSubmission.pauseAutosave()
    draftRestoration = new Promise((resolve) => {
      const removeHook = nuxtApp.hooks.hookOnce('app:suspense:resolve', () => {
        formManager.restorePendingSubmission()
        formManager.startBackgroundSync()
        restoreDraftAfterHydration = false
        isRestoringDraft.value = false
        resolve()
      })
      onBeforeUnmount(removeHook)
    })
  }

  // Await initialization so SSR includes form structure and fields
  initialization = formManager.initialize({
    submissionId: submissionId.value,
    urlParams: getUrlParams(),
    skipPendingSubmission: restoreDraftAfterHydration,
    deferBackgroundSync: restoreDraftAfterHydration,
  })
  await initialization

  if (import.meta.client && !restoreDraftAfterHydration) isRestoringDraft.value = false

}

// Watch for changes to the form prop and update formManager
watch(() => props.form, async (newForm, previousForm) => {
  // Only update if the form has changed and formManager is initialized
  if (formManager && newForm) {
    if (newForm.id !== previousForm?.id || newForm.slug !== previousForm?.slug) {
      setSubmissionMetadata(route.query.submission_id || null)
    }
    // Update form manager with the new config
    await formManager.updateConfig(newForm, {
      submissionId: submissionId.value,
      urlParams: getUrlParams(),
    })
    if (previousForm?.is_password_protected && !newForm.is_password_protected && props.form === newForm) {
      await recoverActiveCheckout()
    }
  }
})

// Keep the builder's structureService in sync whenever admin preview is on and the adapter changes
watch([
  () => formManager?.strategy?.value?.admin?.showAdminControls,
  () => formManager?.structure?.value
], ([showAdminControls, struct]) => {
  if (!showAdminControls || !struct) return

  import('~/stores/working_form').then(({ useWorkingFormStore }) => {
    workingFormStore.value ||= nuxtApp.runWithContext(() => useWorkingFormStore())
    workingFormStore.value.setStructureService(struct)
  })
}, { immediate: true })

// Add a watcher to update formManager's darkMode whenever darkModeRef changes
watch(darkModeRef, (newDarkMode) => {
  if (formManager) {
    formManager.setDarkMode(newDarkMode)
  }
})

function currentSession() {
  const submittedForm = props.form
  const sessionId = formManager.state.sessionId
  return () => activeForm && props.form === submittedForm && formManager.state.sessionId === sessionId
}

watch(() => formManager?.state.sessionId, () => {
  isAutoSubmit.value = false
})

// If auto_submit is true, trigger submit after component is mounted
const handleSubmissionSuccess = (result) => {
  submittedData.value = result.recovered ? null : formManager.form.data()
  pdfDownloadUrl.value = result.pdf_download_url || null

  if (result.submission_id) {
    submissionId.value = result.submission_id
  }

  callSdkBridge('onSubmitSuccess', {
    data: submittedData.value ?? {},
    submissionId: result.submission_id,
    completionTime: result.completion_time,
  })

  if (isFormOwner.value && !useIsIframe() && result.is_first_submission) {
    showFirstSubmissionModal.value = true
  }

  emit('submitted', true)
  if (import.meta.client) window.scrollTo({ top: 0, behavior: 'smooth' })
}

async function recoverActiveCheckout() {
  if (!activeForm || props.mode !== FormMode.LIVE || !isPublicFormPage.value
    || props.form.is_password_protected || submissionId.value) return false

  const isActive = currentSession()
  const result = await formManager.recoverPendingSubmission?.()
  if (!result || !isActive()) return false

  isAutoSubmit.value = false
  handleSubmissionSuccess(result)
  return true
}

onMounted(async () => {
  await draftRestoration
  if (formManager && await recoverActiveCheckout()) return
  if (formManager?.state.paymentRecovery || formManager?.state.isSubmitted) isAutoSubmit.value = false
  if (isAutoSubmit.value && formManager && !formManager.state.editLoadFailed) {
    const isActive = currentSession()
    // Using nextTick to ensure form is fully rendered and initialized
    nextTick(async () => {
      await draftRestoration
      const bridge = shouldLoadSdkBridge.value ? await sdkBridgeReady : null
      await bridge?.waitForHandshake?.()
      if (isActive()) triggerSubmit()
    })
  }
})

const isPublicFormPage = computed(() => {
  return route.name === 'forms-slug'
})

const shouldLoadSdkBridge = computed(() => {
  if (!isPublicFormPage.value) return false
  const workspaceCustomCode = props.form?.workspace?.settings?.custom_code
  return useIsIframe() || !!workspaceCustomCode || !!props.form?.custom_code
})

const handleSdkBridgeReady = (bridge) => {
  sdkBridge.value = bridge
  resolveSdkBridgeReady(bridge)
}

const callSdkBridge = (method, ...args) => {
  if (!shouldLoadSdkBridge.value) return Promise.resolve()
  if (sdkBridge.value) {
    sdkBridge.value[method]?.(...args)
    return Promise.resolve()
  }
  const isActive = currentSession()
  return sdkBridgeReady.then((bridge) => {
    if (isActive()) bridge?.[method]?.(...args)
  })
}

const getFontUrl = computed(() => {
  if(!props.form?.font_family) return null
  const family = props.form.font_family.replace(/ /g, '+')
  return `https://fonts.googleapis.com/css?family=${family}:wght@400,500,700,800,900&display=swap`
})

const isFormOwner = computed(() => {
  return props.form?.viewer_is_form_creator === true
})

const isProcessing = computed(() => formManager?.state.isProcessing ?? false)
const showFormCleanings = computed(() => formManager?.strategy.value.display.showFormCleanings ?? false)
const shouldShowFormCleanings = computed(() => (
  showFormCleanings.value &&
  isFormOwner.value &&
  Object.keys(props.form?.cleanings || {}).length > 0
))
const showFontLink = computed(() => formManager?.strategy.value.display.showFontLink ?? false)

const formStyle = computed(() => {
  const shouldUseContainerHeight = [FormMode.PREVIEW, FormMode.TEST, FormMode.TEMPLATE].includes(props.mode)

  const baseStyle = {
    '--font-family': props.form.font_family,
    'direction': props.form?.layout_rtl ? 'rtl' : 'ltr',
    '--form-color': props.form.color,
    '--color-form': props.form.color,
    '--form-focused-step-height': shouldUseContainerHeight ? '100%' : '100svh'
  }

  // Generate color palette variants
  if (props.form.color) {
    const colorPalette = tailwindcssPaletteGenerator(props.form.color).primary
    Object.entries(colorPalette).forEach(([shade, colorValue]) => {
      baseStyle[`--color-form-${shade}`] = colorValue
    })
  }

  return baseStyle
})

const FormComponent = computed(() => {
  return props.form?.presentation_style === 'focused' ? OpenFormFocused : OpenForm
})

// Conditionally add font link to the page head (SSR-friendly)
useHead({
  link: computed(() =>
    (showFontLink.value && props.form?.font_family && getFontUrl.value) ? [
      {
        key: `form-font-${props.form.font_family}`,
        rel: 'stylesheet',
        href: getFontUrl.value,
        crossorigin: 'anonymous',
        referrerpolicy: 'no-referrer'
      }
    ] : []
  )
})

const formLocale = computed(() => localeCodes.value.includes(props.form?.language) ? props.form.language : defaultPublicLocale)

async function applyFormLocale(language) {
  // Preview and respondent locales come from the form. Nuxt's setLocale
  // also navigates, so load the messages and update the composer directly.
  await Promise.all([loadLocaleMessages(language), nuxtApp.$loadUiLocale?.(language)])
  if (activeForm && formLocale.value === language) locale.value = language
}

await applyFormLocale(formLocale.value)
watch(formLocale, applyFormLocale)

onBeforeUnmount(() => {
  activeForm = false
  locale.value = getPublicLocalePrefix(router.currentRoute.value.path) ?? defaultPublicLocale
  // Clear caches for this form to prevent memory leaks
  clearFormatterCache(props.form?.slug)
  clearLoadedMentionCache()
})

const focusValidationError = (isActive = currentSession()) => {
  if (import.meta.server || props.mode !== FormMode.LIVE) return

  nextTick(() => {
    if (!isActive()) return
    const pageIndex = formManager?.state.currentPage
    const currentStep = formRoot.value?.querySelector(`[data-open-form-step="${pageIndex}"]`)
    const firstError = currentStep?.querySelector('.has-error')
    if (!firstError) return
    const field = firstError.closest('[data-testid^="open-form-field-"]') || firstError.parentElement
    const controls = 'input:not([type="hidden"]), textarea, select, button, [contenteditable="true"], [tabindex="0"]'
    const visibleControls = Array.from(field.querySelectorAll(controls)).filter(
      element => !element.disabled && element.getClientRects().length > 0
        && !element.closest('[inert], [hidden], [aria-hidden="true"]')
    )
    const focusTarget = visibleControls.find(element => element.matches('[aria-invalid="true"]'))
      || visibleControls.find(element => firstError.id && element.getAttribute('aria-describedby')?.split(/\s+/).includes(firstError.id))
      || visibleControls.find(element => element.tabIndex >= 0)
    focusTarget?.focus({ preventScroll: true })
    field.scrollIntoView({ block: 'center' })
  })
}

const triggerSubmit = () => {
  if (!activeForm || !formManager || formManager.state.paymentRecovery || isProcessing.value || formManager.hasPendingFileUploads?.value) return

  const isActive = currentSession()
  if (restoreDraftAfterHydration) {
    return draftRestoration.then(() => {
      if (isActive()) triggerSubmit()
    })
  }

  // Emit SDK submitStart event
  callSdkBridge('onSubmitStart')

  formManager.submit({
    submissionId: submissionId.value
  }).then(result => {
      if (!isActive()) return
      if (result) {
        handleSubmissionSuccess(result)
      } else {
        console.warn('Form submission failed via composable, but no error thrown?')
        alert.error(t('forms.submission_error'))
      }
    })
    .catch(error => {
      if (!isActive()) return
      console.error(error)

      // Emit SDK submit error event
      const errors = error.data?.errors || error.data || { general: error.message }
      callSdkBridge('onSubmitError', errors)
      
      if (error.response && error.response.status === 422 && error.data) {
        alert.formValidationError(error.data)
      } else if (error.message) {
        alert.error(error.message)
      }
      focusValidationError(isActive)
    }).finally(() => {
      if (isActive()) isAutoSubmit.value = false
    })
}

function setSubmissionMetadata(id = null, pdfUrl = null, answers = null) {
  submittedData.value = answers
  submissionId.value = id
  pdfDownloadUrl.value = pdfUrl
  showFirstSubmissionModal.value = false
}

async function restart() {
  if (!formManager) return
  await initialization
  const urlParams = getUrlParams()
  
  // Determine if we should clear the form completely for a fresh start
  const shouldClearUrl = props.form.editable_submissions
  
  if (shouldClearUrl) {
    // Remove submission_id parameter and navigate to clean URL
    urlParams.delete('submission_id')
    const newQueryString = urlParams.toString()
    const newPath = newQueryString ? `${route.path}?${newQueryString}` : route.path
    await router.replace(newPath)
  }
  
  // Single restart call with conditional options
  const restarting = await formManager.restart({
    urlParams: shouldClearUrl ? new URLSearchParams() : urlParams,
    submissionId: null,
    skipUrlParams: shouldClearUrl
  })
  
  if (restarting === false) return

  // Emit SDK reset event
  callSdkBridge('onReset')
  
  emit('restarted', true)
}

// The completed submission response supplies a signed URL for this respondent.
const pdfDownloadEnabled = computed(() => (
  !!props.form.pdf_download_enabled && !!pdfDownloadUrl.value
))

const downloadPdf = () => {
  if (!pdfDownloadEnabled.value) return

  // Keep navigation synchronous with the click to avoid popup blocking.
  window.open(pdfDownloadUrl.value, '_blank', 'noopener,noreferrer')
}

const editSubmission = () => {
  const editUrl = props.form.share_url + '?submission_id=' + submissionId.value
  window.parent.location.href = editUrl
}

const addPasswordError = (msg) => {
  passwordForm.errors.set('password', msg)
  nextTick(() => formRoot.value?.querySelector('input[name="password"]')?.focus())
}

// Inject password error from parent
const passwordError = inject('passwordError', ref(null))

// Watch for password error from parent and display it
watch(passwordError, (errorMsg) => {
  if (errorMsg) {
    addPasswordError(errorMsg)
  }
}, { immediate: true })

const passwordEntered = () => {
  if (passwordForm.password) {
    emit('password-entered', passwordForm.password)
  } else {
    addPasswordError(t('forms.password_required'))
  }
}

</script>

<style lang="scss">
.open-complete-form {
  * {
    font-family: var(--font-family, Inter, sans-serif) !important;
  }

}
</style>
