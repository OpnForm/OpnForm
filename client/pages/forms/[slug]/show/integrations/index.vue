<template>
  <PageContainer spacing="lg">
    <DashboardEmptyState
      v-if="isReadonly"
      icon="i-heroicons-lock-closed"
      title="Integrations unavailable"
      description="You need permission to manage integrations for this form."
    />
    <PageSection
      v-else
      title="Integrations"
      description="Connect your form to third-party apps and services."
    >
      <DashboardLoadingBlock :loading="!isSuccess && !isError">
        <template #skeleton>
          <div class="space-y-4">
            <IntegrationCardSkeleton />
            <IntegrationCardSkeleton />
            <IntegrationCardSkeleton />
          </div>
        </template>

        <UAlert
          v-if="isError"
          color="error"
          variant="subtle"
          title="Could not load integrations"
          :description="isForbidden ? 'You need permission to manage integrations for this form.' : 'Please reload to try again.'"
        />
        <template v-else>
          <UAlert
            v-if="eventsIntegrationId && !eventsIntegration"
            color="warning"
            variant="subtle"
            title="Integration history unavailable"
            description="This integration is no longer available for this form."
            class="mb-4"
            :close="true"
            @update:open="closeIntegrationEvents"
          />
          <div
            v-if="formIntegrationsList.length"
            class="space-y-4"
          >
            <IntegrationCard
              v-for="row in formIntegrationsList"
              :key="row.id"
              :integration="row"
              :form="form"
              @show-events="openIntegrationEvents"
            />
          </div>
          <DashboardEmptyState
            v-else
            icon="i-heroicons-puzzle-piece-20-solid"
            title="No integrations yet"
            description="Get started by connecting your form to a third-party app below."
          />
        </template>
      </DashboardLoadingBlock>
    </PageSection>

    <PageSection
      v-if="isSuccess && !isReadonly"
      title="Add a new integration"
      description="Choose from the available integrations below to connect your form."
    >
      <div
        v-for="(section, sectionName) in sectionsList"
        :key="sectionName"
        class="mb-8"
      >
        <h3 class="text-neutral-500">
          {{ sectionName }}
        </h3>
        <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 mt-2">
          <IntegrationListOption
            v-for="(sectionItem, sectionItemKey) in section"
            :key="sectionItemKey"
            :integration="sectionItem"
            :workspace="form.workspace"
            @select="openIntegration"
          />
        </div>
      </div>
    </PageSection>

    <IntegrationEventsModal
      v-if="isSuccess && !isReadonly && eventsIntegration"
      :form="form"
      :form-integration-id="eventsIntegration.id"
      :show="true"
      @close="closeIntegrationEvents"
    />

    <IntegrationModal
      v-if="isSuccess && !isReadonly && selectedIntegrationKey && selectedIntegration"
      :form="form"
      :integration="selectedIntegration"
      :integration-key="selectedIntegrationKey"
      :show="showIntegrationModal"
      @close="closeIntegrationModal"
    />
  </PageContainer>
</template>

<script setup>
import { computed } from "vue"
import PageContainer from "~/components/dashboard/PageContainer.vue"
import PageSection from "~/components/dashboard/PageSection.vue"
import DashboardLoadingBlock from "~/components/dashboard/states/DashboardLoadingBlock.vue"
import DashboardEmptyState from "~/components/dashboard/states/DashboardEmptyState.vue"
import IntegrationModal from "~/components/open/integrations/components/IntegrationModal.vue"
import IntegrationEventsModal from "~/components/open/integrations/components/IntegrationEventsModal.vue"
import IntegrationCard from "~/components/open/integrations/components/IntegrationCard"
import IntegrationCardSkeleton from '~/components/open/integrations/components/IntegrationCardSkeleton.vue'
import IntegrationListOption from '~/components/open/integrations/components/IntegrationListOption.vue'

const props = defineProps({
  form: { type: Object, required: true },
})

definePageMeta({
  middleware: ["auth"],
})

useOpnSeoMeta({
  title: computed(() => props.form 
    ? `Form Integrations - ${props.form.title}`
    : "Form Integrations"
  ),
})

const alert = useAlert()
const route = useRoute()
const router = useRouter()
const { switchTo, workspaces } = useCurrentWorkspace()

const { list, availableIntegrations, integrationsBySection } = useFormIntegrations({
  workspaceTier: () => props.form.plan_tier,
})

// Reactive form ID for proper dependency tracking
const formId = computed(() => props.form?.id)
const isReadonly = computed(() => props.form.workspace?.is_readonly === true)

const { 
  data: formIntegrationsData, 
  isSuccess,
  isError,
  error,
} = list(formId, {
  enabled: () => import.meta.client && !!formId.value && !isReadonly.value,
})
const isForbidden = computed(() => error.value?.status === 403)

watch(
  [isSuccess, isReadonly, () => props.form.workspace_id, workspaces],
  ([canManage, targetIsReadonly, workspaceId, availableWorkspaces]) => {
    if (canManage && !targetIsReadonly && availableWorkspaces?.some(workspace => workspace.id === workspaceId)) {
      switchTo(workspaceId)
    }
  },
  { immediate: true },
)

// Get available integrations and sections from the composable
const integrations = availableIntegrations
const sectionsList = integrationsBySection

// Get form integrations list from the query data
const formIntegrationsList = computed(() => formIntegrationsData.value || [])

const eventsIntegrationId = computed(() => route.query.integration_events)
const eventsIntegration = computed(() => formIntegrationsList.value.find(
  (integration) => String(integration.id) === eventsIntegrationId.value,
))

function openIntegrationEvents(id) {
  return router.replace({ query: { ...route.query, integration_events: String(id) }, hash: route.hash })
}

function closeIntegrationEvents() {
  return router.replace({ query: { ...route.query, integration_events: undefined }, hash: route.hash })
}

const showIntegrationModal = ref(false)
const selectedIntegrationKey = ref(null)
const selectedIntegration = ref(null)

// Define openIntegration first (before the watch that uses it)
const openIntegration = (itemKey) => {
  if (!itemKey || !integrations.value.has(itemKey)) {
    return alert.error("Integration not found")
  }

  const integration = integrations.value.get(itemKey)

  if (integration.coming_soon) {
    return alert.warning("This integration is not available yet")
  }

  if (integration.is_external && integration.url) {
    window.open(integration.url, '_blank')
    return
  }

  selectedIntegrationKey.value = itemKey
  selectedIntegration.value = integrations.value.get(selectedIntegrationKey.value)
  showIntegrationModal.value = true
}

// Handle integration query parameter to auto-open modal
const handleIntegrationQueryParam = () => {
  const integrationParam = route.query.integration
  if (integrationParam && integrations.value.has(integrationParam)) {
    openIntegration(integrationParam)
    // Clear the query param after opening
    router.replace({ query: { ...route.query, integration: undefined }, hash: route.hash })
  }
}

// Watch for integrations to be loaded, then check query param
watch(
  [() => integrations.value.size, isSuccess, isReadonly, () => route.query.integration],
  ([size, canManage, targetIsReadonly]) => {
    if (size > 0 && canManage && !targetIsReadonly) {
      handleIntegrationQueryParam()
    }
  },
  { immediate: true }
)

const closeIntegrationModal = () => {
  showIntegrationModal.value = false
  nextTick(() => {
    selectedIntegrationKey.value = null
    selectedIntegration.value = null
  })
}
</script>
