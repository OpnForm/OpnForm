<template>
  <UModal
    v-model:open="isModalOpen"
    :ui="{ content: 'sm:max-w-4xl', body: 'p-0!' }"
  >
    <template #header>
      <div class="flex flex-col gap-3 w-full min-w-0 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
        <h2 class="font-semibold shrink-0">
          View Submission
        </h2>

        <div v-if="submission" class="flex flex-wrap items-center gap-2 justify-between sm:justify-end min-w-0">
          <div class="flex items-center gap-1 relative z-20 shrink-0">
            <TrackClick
              name="edit_record_click"
              :properties="{ form_id: form.id, submission_id: submission.id }"
            >
              <UButton
                color="neutral"
                variant="outline"
                size="sm"
                icon="heroicons:pencil-square"
                aria-label="Edit"
                @click="showEditSubmissionModal = true"
              >
                <span class="hidden sm:inline">Edit</span>
              </UButton>
            </TrackClick>
            <UButton
              v-if="hasPdfTemplates"
              color="neutral"
              variant="outline"
              size="sm"
              icon="i-heroicons-arrow-down-tray-20-solid"
              aria-label="Download PDF"
              @click="downloadPdf"
            >
              <span class="hidden sm:inline">Download PDF</span>
            </UButton>
            <UDropdownMenu
              :items="getMenuItems"
              :content="{ side: 'bottom', align: 'end' }"
              arrow
            >
              <UButton
                color="neutral"
                variant="outline"
                icon="i-heroicons-ellipsis-horizontal"
                size="sm"
                aria-label="More actions"
              />
            </UDropdownMenu>
          </div>

          <UPagination
            v-model:page="currentPage"
            :items-per-page="1"
            :total="data.length"
            size="sm"
            :sibling-count="0"
            class="shrink-0"
            :ui="{
              wrapper: 'w-auto',
              list: 'gap-0',
              ellipsis: 'hidden',
              first: 'hidden',
              last: 'hidden'
            }"
          >
            <template #item="{ page, pageCount }">
              <span class="text-sm font-medium px-2 whitespace-nowrap">{{ page }} of {{ pageCount }}</span>
            </template>
          </UPagination>
        </div>
      </div>
    </template>

    <template #body>
      <OpenForm
        v-if="form && submission"
        :key="formRevision"
        :form-manager="formManager"
        @submit="isModalOpen = false"
      >
        <template #submit-btn="{ loading }">
          <UButton
            class="mt-2"
            color="neutral"
            variant="outline"
            @click.prevent="isModalOpen = false"
            label="Close"
          />
        </template>
      </OpenForm>
    </template>
  </UModal>
  
  <DownloadPdf
    v-if="submission"
    ref="downloadPdfRef"
    :form="form"
    :submission-id="submission.submission_id"
  />

  <SubmissionHistory
    v-if="submission"
    :key="submission.id"
    :show="showSubmissionHistoryModal"
    :form="form" 
    :submission-id="submission.id"
    @restored="onSubmissionRestored"
    @close="showSubmissionHistoryModal = false"
  />

  <EditSubmissionModal
    v-if="submission"
    :show="showEditSubmissionModal"
    :form="form"
    :submission="submission"
    @updated="onSubmissionUpdated"
    @close="showEditSubmissionModal = false"
  />
</template>

<script setup>
import DownloadPdf from "./DownloadPdf.vue"
import SubmissionHistory from "./SubmissionHistory.vue"
import EditSubmissionModal from "./EditSubmissionModal.vue"
import OpenForm from "../forms/OpenForm.vue"
import { FormMode } from "~/lib/forms/FormModeStrategy.js"
import { useFormManager } from '~/lib/forms/composables/useFormManager'

// Provide form size context for OpenForm (same pattern as OpenCompleteForm)
provide('formSize', ref('sm'))

const props = defineProps({
  submissionId: {
    type: Number,
    required: true,
  },
  data: {
    type: Array,
    default: () => [],
  },
  show: { type: Boolean, required: true },
  form: { type: Object, required: true },
  hasPdfTemplates: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(["close", "restored", "updated"])
const route = useRoute()
const router = useRouter()
const alert = useAlert()
const { copy } = useClipboard()
const downloadPdfRef = ref(null)

// Use form submissions composable for delete
const { deleteSubmission } = useFormSubmissions()
const deleteSubmissionMutation = deleteSubmission()

// Get menu items for submission dropdown
const getMenuItems = computed(() => {
  return [
    [
      {
        label: 'Copy link',
        icon: 'i-heroicons-clipboard-document-check-20-solid',
        onClick: copyLink
      },
      {
        label: 'Submission History',
        icon: 'i-heroicons-clock',
        onClick: () => {
          showSubmissionHistoryModal.value = true
        }
      }
    ],
    [
      {
        label: 'Delete submission',
        icon: 'i-heroicons-trash',
        onClick: () => onDeleteClick(),
        class: 'text-red-800 hover:bg-red-50 hover:text-red-600 group',
        iconClass: 'text-red-900 group-hover:text-red-800'
      }
    ]
  ]
})

// Modal state
const isModalOpen = computed({
  get() {
    return props.show
  },
  set(value) {
    if (!value) {
      emit("close")
      updateUrlWithSubmission(null)
    }
  }
})

const showEditSubmissionModal = ref(false)
const showSubmissionHistoryModal = ref(false)
// The results can be reordered or refreshed while the modal stays open.
const selectedId = ref(props.submissionId)
const selectedIndex = computed(() => props.data.findIndex(row => Number(row.id) === Number(selectedId.value)))
const selectedRow = computed(() => props.data[selectedIndex.value])
// View and edit must use the same snapshot, even before a list refetch completes.
const submission = shallowRef(null)
const currentPage = computed({
  get: () => selectedIndex.value + 1,
  set(page) {
    const row = props.data[page - 1]
    if (row) selectedId.value = row.id
  }
})

// Set up form manager with proper mode
let formManager = null
const setupFormManager = () => {
  if (!props.form) return null
  
  formManager = useFormManager(props.form, FormMode.READ_ONLY)
  
  return formManager
}

// Initialize form manager
formManager = setupFormManager()

const formRevision = ref(0)
const loadSubmission = (data) => {
  submission.value = data
  if (!data) return
  formManager.initialize({
    skipPendingSubmission: true,
    skipUrlParams: true,
    storedSubmission: true,
    defaultData: data
  })
  // Reset the inputs' local previews on navigation and history restoration.
  formRevision.value++
}

const updateUrlWithSubmission = (submissionId) => {
  const query = { ...route.query }
  if(submissionId) {
    query.view = submissionId
  } else {
    delete query.view
  }
  router.replace({ query })
}

watch([() => props.show, () => props.submissionId], ([show, id]) => {
  if (show) selectedId.value = id
})

watch([() => props.show, selectedRow], ([show, current], [, previous]) => {
  if (!show) return
  loadSubmission(current)
  if (!current) {
    // Never switch an open editor to a different response after a deletion.
    if (previous) isModalOpen.value = false
    return
  }
  updateUrlWithSubmission(current.id)
}, { immediate: true })

const onSubmissionUpdated = (data) => {
  if (!data || data.id !== submission.value?.id) return
  loadSubmission(data)
  emit('updated', data)
}

const onSubmissionRestored = (restoredData) => {
  onSubmissionUpdated(restoredData)
  emit('restored', restoredData)
}

const copyLink = () => {
  copy(window.location.href)
  alert.success("Copied!")
}

const downloadPdf = () => {
  if (downloadPdfRef.value) {
    downloadPdfRef.value.handleDownload()
  } else {
    alert.error("Something went wrong!")
  }
}

const onDeleteClick = () => {
  alert.confirm("Do you really want to delete this submission?", deleteRecord)
}

const deleteRecord = () => {
  const currentSubmissionId = submission.value?.id
  if (!currentSubmissionId) {
    alert.error("Something went wrong!")
    return
  }

  deleteSubmissionMutation.mutateAsync({ 
    formId: props.form.id, 
    submissionId: currentSubmissionId
  }).then((data) => {
    if (data.type === "success") {
      alert.success(data.message)
      isModalOpen.value = false
    } else {
      alert.error("Something went wrong!")
    }
  }).catch((error) => {
    alert.error(error.data?.message || "Something went wrong!")
  })
}

</script>
