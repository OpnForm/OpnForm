<template>
  <VForm v-if="form" size="sm">
    <div class="space-y-4">
      <div class="flex flex-col flex-wrap items-start justify-between gap-4 sm:flex-row sm:items-center">
        <div>
          <h3 class="text-lg font-medium text-neutral-900">
            Analytics
            <PlanTag
              class="ml-2"
              upgrade-modal-title="Upgrade to Unlock Analytics"
              upgrade-modal-description="Track form views and conversions with your preferred analytics platform. Integrate with Meta Pixel, Google Analytics, or Google Tag Manager."
            />
          </h3>
          <p class="mt-1 text-sm text-neutral-500">
            Add your analytics tracking code to measure form performance.
          </p>
        </div>
        <UButton
          label="Help"
          icon="i-heroicons-question-mark-circle"
          variant="outline"
          color="neutral"
          @click="crisp.openHelpdeskArticle('how-to-add-analytics-in-my-form-151nkc9')"
        />
      </div>

      <div class="flex flex-col lg:flex-row gap-8 mt-4 lg:items-start">
        <div class="flex-1 space-y-4 max-w-xs">
          <FlatSelectInput
            :model-value="form.analytics.provider"
            name="provider"
            label="Analytics Provider"
            :options="providerOptions"
            placeholder="Select Provider"
            :clearable="true"
            @update:model-value="setProvider"
          />
          <TextInput
            v-if="form.analytics.provider"
            v-model="form.analytics.tracking_id"
            name="tracking_id"
            class="mt-4"
            :label="trackingIdConfig.label"
            :placeholder="trackingIdConfig.placeholder"
            :help="trackingIdConfig.help"
          />
        </div>
      </div>
    </div>
  </VForm>
</template>

<script setup>
import PlanTag from "~/components/app/PlanTag.vue"
import { normalizeFormAnalytics } from "~/composables/forms/initForm.js"

const crisp = useCrisp()
const workingFormStore = useWorkingFormStore()
const { content: form } = storeToRefs(workingFormStore)

const providerOptions = [
  { name: 'Meta Pixel', value: 'meta_pixel' },
  { name: 'Google Analytics', value: 'google_analytics' },
  { name: 'Google Tag Manager', value: 'gtm' },
]

// Restores and imports can replace the working form while settings are open.
watchEffect(() => {
  if (!form.value) return
  const { analytics } = form.value
  if (analytics?.provider === undefined || analytics?.tracking_id === undefined
    || Array.isArray(analytics) || isReadonly(analytics) || Object.isFrozen(analytics)) {
    form.value.analytics = normalizeFormAnalytics(analytics)
  }
})

function setProvider(provider) {
  form.value.analytics.provider = provider
  if (!provider) form.value.analytics.tracking_id = null
}

const providerConfig = {
  meta_pixel: {
    label: 'Pixel ID',
    placeholder: '1234567890123456',
    help: 'Find your Pixel ID in Meta Events Manager'
  },
  google_analytics: {
    label: 'Measurement ID',
    placeholder: 'G-XXXXXXXXXX',
    help: 'Find your Measurement ID in Google Analytics'
  },
  gtm: {
    label: 'Container ID',
    placeholder: 'GTM-XXXXXXX',
    help: 'Find your Container ID in Google Tag Manager'
  }
}

const trackingIdConfig = computed(() => {
  const provider = form.value?.analytics?.provider
  return providerConfig[provider] || { label: 'Tracking ID', placeholder: '', help: '' }
})
</script>

