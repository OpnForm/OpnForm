<template>
  <VTransition name="fade">
    <div
      v-if="form"
      id="form-editor"
      class="relative flex w-full flex-col grow max-h-screen"
      key="form"
    >
      <!-- Loading overlay -->
      <div
        v-if="form.busy || loading || waitingForImages"
        class="absolute inset-0 bg-white bg-opacity-70 z-50 flex items-center justify-center"
      >
        <loader class="h-6 w-6 text-blue-500" />
      </div>
      <div
        class="border-b bg-white md:hidden fixed inset-0 w-full z-50 flex flex-col items-center justify-center"
      >
        <Icon
          name="heroicons:exclamation-circle"
          class="w-10 h-10 text-blue-800"
        />
        <div class="p-5 text-blue-800 text-center">
          {{ isGuest
            ? publicCopy('guestEditorMobileNotice')
            : 'OpnForm is not optimized for mobile devices. Please open this page on a device with a larger screen.' }}
        </div>
        <div>
          <UButton
            color="neutral"
            variant="outline"
            size="lg"
            class="w-full"
            :to="isGuest ? publicPath({ name: 'index' }) : { name: 'home' }"
          >
            {{ isGuest ? publicCopy('publicBackHome') : 'Back to dashboard' }}
          </UButton>
        </div>
      </div>

      <FormEditorNavbar
        ref="formEditorNavbar"
        :back-button="backButton"
        :update-form-loading="form.busy || waitingForImages"
        :save-button-class="saveButtonClass"
        :is-edit="isEdit"
        :has-unsaved-changes="hasUnsavedChanges"
        @go-back="goBack"
        @save-form="saveForm"
      >
        <template #before-save>
          <slot name="before-save" />
        </template>
      </FormEditorNavbar>

      <div
        v-if="backgroundValidationIssueCount > 0"
        class="flex items-center justify-between gap-4 border-b border-amber-200 bg-amber-50 px-4 py-3 text-amber-900"
        data-testid="form-background-validation-banner"
      >
        <div class="flex min-w-0 items-center gap-2">
          <Icon
            name="i-heroicons-exclamation-triangle"
            class="size-5 shrink-0 text-amber-600"
          />
          <p class="text-sm">
            This form has {{ backgroundValidationIssueCount }} {{ backgroundValidationIssueCount === 1 ? 'issue' : 'issues' }} to fix before it can be saved again.
          </p>
        </div>
        <UButton
          color="warning"
          variant="soft"
          size="sm"
          @click="showValidationErrors"
        >
          Review issues
        </UButton>
      </div>

      <FormEditorErrorHandler>
        <div class="w-full flex grow min-h-0 overflow-hidden relative bg-white">
          <div 
            ref="elementRef"
            class="relative shrink-0 min-h-0 overflow-hidden border-r"
            :class="isResizable ? '' : 'w-full md:w-1/2 md:max-w-xs lg:w-2/5'"
            :style="isResizable ? dynamicStyles : {}"
          >
            <ResizeHandle
              :show="isResizable"
              direction="left"
              @start-resize="startResize"
              class="z-20"
            />
            
            <OverlayScrollbarsComponent defer class="h-full">
              <VForm
                size="sm"
                @submit.prevent=""
              >
                <div
                  v-show="activeTab === 'build'"
                >
                  <FormFieldsEditor />
                </div>
                <div
                  v-show="activeTab === 'design'"
                >
                  <FormCustomization />
                </div>
              </VForm>
            </OverlayScrollbarsComponent>
          </div>

          <FormEditorPreview />

          <FormEditorSidebar />
        </div>
      </FormEditorErrorHandler>

      <!-- Form Error Modal -->
      <FormErrorModal
        :show="showFormErrorModal"
        :error-summary="saveErrorSummary"
        @close="handleFormErrorModalClose"
        @after:leave="finishValidationRecovery"
        @edit-field="editInvalidField"
        @edit-computed-variable="editInvalidComputedVariable"
      />

    </div>
    <FormEditorSkeleton
      v-else
      key="skeleton"
      :back-button="backButton"
      @go-back="goBack"
    />
  </VTransition>
</template>

<script setup>
import FormEditorNavbar from './FormEditorNavbar.vue'
import FormEditorSkeleton from './FormEditorSkeleton.vue'
import FormEditorSidebar from "./form-components/FormEditorSidebar.vue"
import FormErrorModal from "./form-components/FormErrorModal.vue"
import FormFieldsEditor from './FormFieldsEditor.vue'
import FormCustomization from "./form-components/FormCustomization.vue"
import FormEditorPreview from "./form-components/FormEditorPreview.vue"
import { captureException } from "@sentry/core"
import FormEditorErrorHandler from '~/components/open/forms/components/FormEditorErrorHandler.vue'
import { setFormDefaults, ensureSettingsObject } from '~/composables/forms/initForm.js'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { formsApi } from "~/api"
import { useResizable } from '~/composables/components/useResizable'
import ResizeHandle from '~/components/global/ResizeHandle.vue'
import { pendingImageSizes } from '~/lib/forms/image-block-size'
import { normalizeFormSaveErrors } from '~/lib/forms/form-save-errors'

const { publicCopy, publicPath } = usePublicSite()

// Define props
const props = defineProps({
  hasUnsavedChanges: {
    type: Boolean,
    default: null,
  },
  isEdit: {
    required: false,
    type: Boolean,
    default: false,
  },
  isGuest: {
    required: false,
    type: Boolean,
    default: false,
  },
  backButton: {
    required: false,
    type: Boolean,
    default: true,
  },
  saveButtonClass: {
    required: false,
    type: String,
    default: "",
  },
  loading: {
    required: false,
    type: Boolean,
    default: false,
  },
  saveHandler: {
    required: false,
    type: Function,
    default: null,
  }
})

// Define emits
const emit = defineEmits(['mounted', 'on-save', 'openRegister', 'go-back', 'save-form'])

// Reactive data
const showFormErrorModal = ref(false)
const validationRecovery = ref(null)
const validationErrorResponse = ref(null)
const hasBackgroundValidationErrors = ref(false)
const backgroundValidatedFormId = ref(null)
const createdFormSlug = ref(null)
const { queuePrompt: queueGithubStarPrompt } = useGithubStarPrompt()
const formEditorNavbar = ref(null)
const route = useRoute()
const { emitFormSaved, emitNavigateBack } = useEditorEmbedBridge()

provide('openComputedVariableCreator', () => {
  formEditorNavbar.value?.openComputedVariableCreator()
})

// Sidebar resizing using composable
const { 
  elementRef, 
  isResizable, 
  dynamicStyles, 
  startResize
} = useResizable({
  storageKey: 'formEditorSidebarWidth',
  defaultWidth: 315,
  direction: 'left',
  maxWidth: () => Math.min(600, window.innerWidth * 0.6)
})

// Check if the editor is visible on smaller screens then send an email
const breakpoints = useBreakpoints(breakpointsTailwind)
const isVisible = ref(breakpoints.smaller("md"))
watch(isVisible, (newValue) => {
  if (newValue && form?.value && form?.value?.id) {
    formsApi.mobileEditorEmail(form.value.id)
  }
})

// Composables
const { content: form } = storeToRefs(useWorkingFormStore())

const saveErrorSummary = computed(() => {
  return normalizeFormSaveErrors(
    validationErrorResponse.value,
    form.value?.properties || [],
    form.value?.computed_variables || [],
  )
})
const backgroundValidationIssueCount = computed(() => {
  return hasBackgroundValidationErrors.value ? saveErrorSummary.value.issueCount : 0
})

watch(
  () => form.value,
  (f) => {
    if (!f || typeof f.data !== 'function') {
      return
    }
    ensureSettingsObject(f)
  },
  { flush: 'sync', immediate: true },
)

const { current: workspace, workspaces } = useCurrentWorkspace()

// Initialize TanStack Query mutations for forms
const { create: createFormMutationFactory, update: updateFormMutationFactory } = useForms()
const createMutation = createFormMutationFactory()

// Create update mutation with reactive form ID
const formId = computed(() => form.value?.id)
const updateMutation = updateFormMutationFactory(formId)

const workingFormStore = useWorkingFormStore()
// Clear stale selection before the sidebar mounts with the new form's fields.
if (!props.isEdit) workingFormStore.closeAllSidebars()

watch(
  () => formId.value
    ? workspaces.value?.find(({ id }) => id === form.value?.workspace_id)
    : workspace.value,
  (value) => { workingFormStore.editorWorkspace = value ?? null },
  { immediate: true },
)
onUnmounted(() => { workingFormStore.editorWorkspace = null })
const crisp = useCrisp()
const amplitude = useAmplitude()

// Keyboard shortcut to open add field sidebar
defineShortcuts({
  meta_b: {
    handler: () => {
      workingFormStore.openAddFieldSidebar()
    }
  },
  ctrl_b: {
    handler: () => {
      workingFormStore.openAddFieldSidebar()
    }
  }
})

// Computed properties
const activeTab = computed(() => workingFormStore.activeTab)

// Methods
const goBack = () => {
  const toRoute = props.isEdit ? 'forms-slug-show-submissions' : 'home'
  emitNavigateBack(route.name, toRoute)

  if (props.isEdit) {
    useRouter().push({ name: toRoute, params: { slug: form.value.slug } })
  } else {
    useRouter().push({ name: toRoute })
  }
}

const displayFormModificationAlert = (responseData) => {
  const alert = useAlert()
  if (
    responseData.form &&
    responseData.form.cleanings &&
    Object.keys(responseData.form.cleanings).length > 0
  ) {
    alert.warning(responseData.message, 10000, { form: responseData.form })
  } else if (responseData.message) {
    alert.success(responseData.message, 10000, { form: responseData.form })
  }
}

const showValidationErrors = () => {
  formEditorNavbar.value?.closeSettings()
  showFormErrorModal.value = true
}

const validateLoadedForm = () => {
  if (!props.isEdit || !form.value?.id || typeof form.value.data !== 'function') {
    return
  }

  const validatedFormId = form.value.id
  const definition = setFormDefaults(form.value.data())
  validationErrorResponse.value = null
  hasBackgroundValidationErrors.value = false
  backgroundValidatedFormId.value = validatedFormId
  formsApi.validateDefinition(validatedFormId, definition)
    .then(() => {
      if (form.value?.id !== validatedFormId) {
        return
      }

      hasBackgroundValidationErrors.value = false
    })
    .catch((error) => {
      if (form.value?.id !== validatedFormId) {
        return
      }

      const errorStatus = error?.response?.status || error?.status
      if (errorStatus === 422) {
        validationErrorResponse.value = error.data
        hasBackgroundValidationErrors.value = true
        return
      }

      captureException(error)
    })
}

watch(
  () => form.value?.id,
  (id) => {
    if (!props.isEdit || !id || backgroundValidatedFormId.value === id) {
      return
    }

    nextTick(validateLoadedForm)
  },
  { immediate: true },
)

const handleFormErrorModalClose = () => {
  showFormErrorModal.value = false
  validationRecovery.value = () => {
    document.querySelector('[data-testid="save-form-button"]')?.focus()
  }
}

function finishValidationRecovery() {
  const recover = validationRecovery.value
  validationRecovery.value = null
  recover?.()
}

const editInvalidField = ({ fieldId, fieldIndex, targetTab }) => {
  const properties = form.value?.properties || []
  const indexedField = Number.isInteger(fieldIndex) ? properties[fieldIndex] : null
  const indexedFieldMatches = indexedField && (!fieldId || indexedField.id === fieldId)
  const currentFieldIndex = indexedFieldMatches
    ? fieldIndex
    : properties.findIndex(property => property?.id === fieldId)
  const targetIndex = currentFieldIndex >= 0 ? currentFieldIndex : fieldIndex

  if (!Number.isInteger(targetIndex) || !properties[targetIndex]) {
    handleFormErrorModalClose()
    return
  }

  showFormErrorModal.value = false
  validationRecovery.value = () => {
    workingFormStore.activeTab = 'build'
    workingFormStore.openSettingsForField(targetIndex, true, targetTab)

    nextTick(() => {
      document.getElementById('form-field-settings')?.focus()
      document.getElementById(`block-${properties[targetIndex].id}`)?.scrollIntoView({
        block: 'center',
        behavior: 'auto',
      })
    })
  }
}

const editInvalidComputedVariable = ({ variableId, variableIndex }) => {
  const computedVariables = form.value?.computed_variables || []
  const indexedVariable = computedVariables[variableIndex]
  const targetVariable = indexedVariable || computedVariables.find(variable => variable?.id === variableId)

  if (!targetVariable) {
    handleFormErrorModalClose()
    return
  }

  showFormErrorModal.value = false
  validationRecovery.value = () => {
    formEditorNavbar.value?.openComputedVariable({
      variableId: targetVariable.id,
      variableIndex: computedVariables.indexOf(targetVariable),
    })
  }
}

const waitingForImages = ref(false)
const editorScope = getCurrentScope()
const saveForm = async () => {
  if (waitingForImages.value) return
  const editing = form.value
  const pending = pendingImageSizes(editing.properties ?? [])
  if (pending) {
    waitingForImages.value = true
    await pending
    waitingForImages.value = false
    if (!editorScope.active || editing !== form.value) return
  }

  // Apply defaults to the form
  const defaultedData = setFormDefaults(form.value.data())
  form.value.fill(defaultedData)
  proceedWithSave()
}

const proceedWithSave = () => {
  if (props.saveHandler) {
    props.saveHandler(form.value.data())
    return
  }

  if (props.isGuest) {
    saveFormGuest()
  } else if (props.isEdit) {
    saveFormEdit()
  } else {
    saveFormCreate()
  }
}

const saveFormEdit = () => {
  if (form.value.busy || !form.value.id) return

  validationErrorResponse.value = null
  hasBackgroundValidationErrors.value = false

  form.value.mutate(updateMutation).then((response) => {
    const updatedForm = response.form
    emit("on-save")
    emitFormSaved(updatedForm, { isNew: false })

    // Stay in the editor, so that one can save and go on editing. Only a form whose address
    // changed goes to its share page, as the address of this page has the old one.
    if (updatedForm.slug !== route.params.slug) {
      useRouter().push({
        name: "forms-slug-show-share",
        params: { slug: updatedForm.slug },
      })
    } else {
      formEditorNavbar.value?.closeSettings()
    }

    try{
    // Analytics / alerts
    amplitude.logEvent("form_saved", {
      form_id: updatedForm.id,
      form_slug: updatedForm.slug,
    })
    displayFormModificationAlert(response)
    } catch (error) {
      console.error("Analytics error", error)
    }
  }).catch((error) => {
    console.error("Error saving form", error)
    
    // Check for 401 errors - these are handled by the HTTP interceptor
    const errorStatus = error?.response?.status || error?.status
    if (errorStatus === 401) {
      // Token expiry is handled by the HTTP interceptor (opens QuickRegister modal)
      // Don't show an additional error message
      return
    }
    
    if (errorStatus === 422) {
      validationErrorResponse.value = error.data
      hasBackgroundValidationErrors.value = true
      showValidationErrors()
    } else {
      console.error(error)
      useAlert().error(
        "An error occurred while saving the form, please try again.",
      )
      captureException(error)
    }
  })
}

const saveFormCreate = () => {
  if (form.value.busy) return

  if (!workspace.value?.id) {
    useAlert().error("Your workspace is still loading, please try again.")
    return
  }

  // Attach workspace ID before sending
  form.value.workspace_id = workspace.value.id
  validationErrorResponse.value = null
  hasBackgroundValidationErrors.value = false

  form.value.mutate(createMutation).then((response) => {
    const newForm = response.form
    emit("on-save")
    createdFormSlug.value = newForm.slug
    emitFormSaved(newForm, { isNew: true })

    try{
      // Analytics / alerts
      amplitude.logEvent("form_created", {
        form_id: newForm.id,
        form_slug: newForm.slug,
      })
      crisp.pushEvent("form_created", {
        form_id: newForm.id,
        form_slug: newForm.slug,
      })
    } catch (error) {
      console.error("Analytics error", error)
    }
    displayFormModificationAlert(response)
    queueGithubStarPrompt(response)

    useRouter().push({
      name: "forms-slug-show-share",
      params: {
        slug: createdFormSlug.value,
      },
    })
  }).catch((error) => {
    console.error("Error saving form", error)
    
    // Check for 401 errors - these are handled by the HTTP interceptor
    const errorStatus = error?.response?.status || error?.status
    if (errorStatus === 401) {
      // Token expiry is handled by the HTTP interceptor (opens QuickRegister modal)
      // Don't show an additional error message
      return
    }
    
    if (errorStatus === 422) {
      validationErrorResponse.value = error.data
      hasBackgroundValidationErrors.value = true
      showValidationErrors()
    } else {
      useAlert().error(
        "An error occurred while saving the form, please try again.",
      )
      captureException(error)
    }
  })
}

const saveFormGuest = () => {
  emit("openRegister")
}

defineExpose({
  saveFormCreate,
  showValidationErrors
})

// Lifecycle hooks
onMounted(() => {
  emit("mounted")
  workingFormStore.activeTab = 'build'
  amplitude.logEvent('form_editor_viewed')

  if (!props.isEdit) {
    nextTick(() => {
      workingFormStore.openAddFieldSidebar()
    })
  }
})

</script>

<style lang="scss">
.v-step {
  color: white;

  .v-step__header,
  .v-step__content {
    color: white;

    div {
      color: white;
    }
  }
}
</style>
