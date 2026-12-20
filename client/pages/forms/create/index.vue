<template>
  <div class="flex flex-wrap flex-col flex-grow">
    <div
      key="2"
      class="w-full flex flex-grow flex-col"
    >
      <create-form-base-modal
        :show="showInitialFormModal"
        :default-import-source="defaultImportSource"
        @form-generated="formGenerated"
        @form-imported="formImported"
        @close="showInitialFormModal = false"
      />

      <div
        v-if="!initialized"
        class="mx-auto my-auto max-w-md px-4 text-center text-sm text-neutral-500"
        :role="workspacesLoading ? 'status' : 'alert'"
      >
        <template v-if="workspacesLoading">Loading your workspace…</template>
        <template v-else-if="workspacesError">Your workspaces could not be loaded. Reload the page to try again.</template>
        <template v-else>Select or create a workspace to create a form.</template>
        <NuxtLink v-if="!workspacesLoading" to="/home" class="mt-3 block text-primary underline">
          Back to workspaces
        </NuxtLink>
      </div>

      <VTransition name="fade">
        <FormEditor
          v-if="initialized && form"
          ref="editor"
          class="w-full flex flex-grow"
          :error="error"
          @on-save="formInitialHash = null"
        />
      </VTransition>
    </div>
  </div>
</template>

<script setup>
import { watch } from "vue"
import { storeToRefs } from "pinia"
import { useWorkingFormStore } from "~/stores/working_form"
import { useNewFormCustomCode } from "~/composables/forms/useNewFormCustomCode.js"
import { initForm } from "~/composables/forms/initForm.js"
import FormEditor from "~/components/open/forms/components/FormEditor.vue"
import CreateFormBaseModal from "../../../components/pages/forms/create/CreateFormBaseModal.vue"
import { resolveCreateFormState } from "~/lib/forms/resolve-create-form-state.js"
import { hash } from "~/lib/utils.js"
import { onBeforeRouteLeave } from "vue-router"

definePageMeta({
  middleware: "auth",
  layout: 'empty'
})

useOpnSeoMeta({
  title: "Create a new Form",
})

onBeforeRouteLeave((to, from, next) => {
  if (isDirty()) {
      if (window.confirm('Changes you made may not be saved. Are you sure want to leave?')) {
        window.onbeforeunload = null
        next()
      } else {
        next(false)
      }
    }
  next()
})

const route = useRoute()
const workingFormStore = useWorkingFormStore()

let template = null
if (route.query.template) {
  const { data, suspense } = useTemplates().detail(route.query.template)
  await suspense()
  template = data.value
}

const { current: workspace, isLoading: workspacesLoading, isError: workspacesError } = useCurrentWorkspace()
const { hasFeature } = usePlanFeatures()
const filterCustomCode = useNewFormCustomCode(workspace)
const { content: form } = storeToRefs(workingFormStore)

// Pre-load forms list for the current workspace (replaces formStore.loadAll)
const workspaceId = computed(() => workspace.value?.id)
useFormsList(workspaceId, {
  enabled: computed(() => !!workspaceId.value)
})

// State
const initialized = ref(false)
const loading = ref(false)
const error = ref("")
const showInitialFormModal = ref(false)
const formInitialHash = ref(null)
const supportedImportSources = ['typeform', 'tally', 'fillout', 'google_forms']
const defaultImportSource = computed(() => {
  const source = route.query.import
  return supportedImportSources.includes(source) ? source : null
})

onMounted(() => {
  if (import.meta.client) {
    window.onbeforeunload = () => {
      if (isDirty()) {
        return false
      }
    }
  }

  watch(workspace, (targetWorkspace) => {
    if (!targetWorkspace || initialized.value) return

    const baseForm = initForm({ workspace_id: targetWorkspace.id, no_branding: hasFeature('branding.removal') }, true)
    let importedFormData = null
    try {
      importedFormData = localStorage.getItem('importedFormData')
    } catch (error) {
      if (!(error instanceof DOMException)) throw error
    }
    const initialState = resolveCreateFormState(baseForm.data(), {
      importedFormData,
      templateStructure: template?.structure,
    })

    setFormAsClean(initialState.formData)
    if (importedFormData) {
      try {
        localStorage.removeItem('importedFormData')
      } catch (error) {
        if (!(error instanceof DOMException)) throw error
      }
    }
    initialized.value = true
    showInitialFormModal.value = initialState.showInitialModal
  }, { immediate: true })
})

// Methods
const setFormAsClean = (formData) => {
  form.value = useForm(filterCustomCode(formData))
  formInitialHash.value = hash(JSON.stringify(form.value.data()))
}

const formGenerated = (newForm) => {
  setFormAsClean({ ...form.value.data(), ...newForm })
}

const formImported = (importedForm) => {
  setFormAsClean({ ...form.value.data(), ...importedForm })
}

const isDirty = () => {
  return (
    !loading.value &&
    formInitialHash.value &&
    formInitialHash.value !== hash(JSON.stringify(form.value.data()))
  )
}
</script>
