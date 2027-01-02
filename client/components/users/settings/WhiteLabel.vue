<template>
  <div class="space-y-5">
    <header>
      <h3 class="font-semibold text-lg text-highlighted">White label</h3>
      <p v-if="available" class="mt-1 text-sm text-muted">Customize the sign-in experience and system emails for all workspaces on this instance.</p>
    </header>

    <UAlert v-if="loadError" color="error" title="Could not load branding settings" :actions="[{ label: 'Retry', onClick: load }]" />
    <USkeleton v-else-if="!draft" class="h-48 w-full" />
    <template v-else>
      <UAlert
        v-if="!available"
        icon="i-heroicons-lock-closed"
        variant="soft"
        title="Brand your entire instance with Self-hosted Enterprise"
      >
        <template #description>
          Use your name and logo on the sign-in page and in system emails, add your own support link and hide OpnForm branding across workspaces.
          <span v-if="canManageLicense">Activate a license to apply your branding or restore saved settings.</span>
          <span v-else>Ask a workspace admin to activate a license.</span>
        </template>
        <template #actions>
          <UButton v-if="canManageLicense" label="Manage license" size="sm" @click="emit('license')" />
          <UButton
            label="See a branded example"
            :to="exampleUrl"
            target="_blank"
            rel="noopener noreferrer"
            trailing-icon="i-heroicons-arrow-up-right"
            color="neutral"
            variant="outline"
            size="sm"
          />
        </template>
      </UAlert>

      <form class="space-y-5" @submit.prevent="save">
        <fieldset :disabled="!available || saving" class="space-y-5 min-w-0">
          <div class="grid gap-4 sm:grid-cols-2">
            <UFormField label="Application name" name="name" :error="errors.name?.[0]" class="sm:col-span-2">
              <UInput v-model="draft.name" maxlength="80" placeholder="OpnForm" class="w-full" :disabled="!available" />
            </UFormField>
            <BrandingImageInput
              v-for="field in images"
              :key="field.key"
              v-model="draft[field.key]"
              :label="field.label"
              :name="field.key"
              :help="field.help"
              :disabled="!available || saving"
              :error="errors[field.key]?.[0]"
              @update:model-value="delete errors[field.key]"
              @invalid="errors[field.key] = [$event]"
            />
          </div>
          <div class="space-y-3 border-t border-default pt-4">
            <h4 class="text-sm font-semibold">Application</h4>
            <USwitch v-for="option in switches" :key="option.key" v-model="draft[option.key]" :label="option.label" :disabled="!available" />
            <UFormField label="Support URL" name="support_url" :error="errors.support_url?.[0]">
              <UInput v-model="draft.support_url" type="url" placeholder="https://support.example.com" class="w-full" :disabled="!available" />
            </UFormField>
          </div>
          <div class="space-y-3 border-t border-default pt-4">
            <h4 class="text-sm font-semibold">System emails</h4>
            <USwitch v-model="draft.brand_emails" label="Use the application name and logo in system emails" :disabled="!available" />
            <USwitch v-model="draft.hide_email_promotions" label="Hide the Discord invitation in form creation emails" :disabled="!available" />
          </div>
        </fieldset>
        <div v-if="available" class="sticky -bottom-6 flex items-center justify-between gap-2 border-t border-default bg-default py-4">
          <UButton label="Reset to defaults" color="neutral" variant="ghost" :disabled="saving" @click="reset" />
          <UButton label="Save changes" type="submit" :loading="saving" :disabled="!dirty" />
        </div>
      </form>
    </template>
  </div>
</template>

<script setup>
import { brandingApi } from '~/api'
import { uploadBrandingImage } from '~/lib/branding-images.js'
import { getSelfHostedPublicRedirect } from '~/lib/self-hosted-public.js'
import BrandingImageInput from './BrandingImageInput.vue'

defineProps({ canManageLicense: Boolean })
const emit = defineEmits(['license'])
const exampleUrl = `${getSelfHostedPublicRedirect('/enterprise')}#white-label`
const { invalidateFlags } = useFeatureFlags()
const alert = useAlert()
const available = ref(false)
const draft = ref(null)
const saved = ref(null)
const errors = ref({})
const loadError = ref(false)
const saving = ref(false)
const dirty = computed(() => draft.value && Object.keys(draft.value).some(key => draft.value[key] !== saved.value[key]))
const images = [
  { key: 'logo_url', label: 'Logo', help: 'Used in light and dark mode.' },
  { key: 'favicon_url', label: 'Favicon', help: 'Also used as the app icon. 512 × 512 recommended.' },
]
const switches = [
  { key: 'hide_attribution', label: 'Hide “Powered by OpnForm”' },
  { key: 'hide_docs', label: 'Hide documentation links' },
  { key: 'hide_templates', label: 'Hide Templates links for signed-out visitors' },
  { key: 'hide_community', label: 'Hide GitHub, roadmap and community links' },
  { key: 'hide_promotions', label: 'Hide the promotional panel on the welcome page' },
]

function applySettings(result) {
  available.value = result.available
  saved.value = result.settings
  draft.value = { ...result.settings }
}

function load() {
  loadError.value = false
  brandingApi.get().then(applySettings).catch(() => { loadError.value = true })
}

function reset() {
  errors.value = {}
  for (const key of Object.keys(draft.value)) {
    draft.value[key] = typeof saved.value[key] === 'boolean' ? false : null
  }
}

function save() {
  if (!available.value || saving.value || !dirty.value) return
  saving.value = true
  errors.value = {}
  const uploads = images.filter(({ key }) => draft.value[key] instanceof File).map(({ key }) =>
    uploadBrandingImage(draft.value[key], key).then((url) => {
      draft.value[key] = url
    }).catch((error) => {
      errors.value[key] = [error.data?.errors?.file?.[0] || error.data?.errors?.url?.[0] || 'Could not upload this image.']
    }),
  )
  Promise.all(uploads).then(() => {
    if (Object.keys(errors.value).length) return
    return brandingApi.update(draft.value).then((result) => {
      applySettings(result)
      return invalidateFlags().then(() => alert.success('Branding saved.')).catch(() => {
        alert.warning('Branding saved. Reload the page to see the changes.')
      })
    })
  }).catch((error) => {
    errors.value = error.data?.errors || {}
    alert.error(error.data?.message || 'Could not save branding settings.')
  }).finally(() => { saving.value = false })
}

onMounted(load)
</script>
