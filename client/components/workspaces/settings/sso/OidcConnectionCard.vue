<template>
  <div class="group min-w-0 h-full rounded-xl border border-neutral-200 bg-white p-4 shadow-sm transition hover:shadow-md">
    <div class="flex items-center justify-between gap-2">
      <div>
        <p class="text-sm font-semibold text-neutral-900">{{ connection.name }}</p>
        <p class="text-xs uppercase tracking-wide text-neutral-400">{{ connection.slug }}</p>
      </div>
      <div class="flex items-center gap-2">
        <UButton
          v-if="canEdit"
          icon="i-heroicons-trash"
          color="error"
          variant="ghost"
          size="xs"
          square
          class="opacity-0 transition group-hover:opacity-100"
          @click="emit('delete', connection)"
        />
        <UButton
          v-if="canEdit"
          icon="i-heroicons-pencil"
          color="neutral"
          variant="ghost"
          size="xs"
          square
          @click="emit('edit', connection)"
        />
        <UBadge :color="connection.enabled ? 'success' : 'neutral'" variant="subtle" size="sm">
          {{ connection.enabled ? 'Enabled' : 'Disabled' }}
        </UBadge>
      </div>
    </div>

    <p class="mt-3 text-sm text-neutral-600">
      Issuer URL
      <span class="block font-medium text-neutral-900 truncate">{{ connection.issuer }}</span>
    </p>

    <p class="mt-2 text-sm text-neutral-600">
      Redirect URL
      <span class="block text-xs text-neutral-500 truncate">{{ connection.redirect_url }}</span>
    </p>

    <p class="mt-2 text-sm text-neutral-600">
      Email domain
      <span class="block break-all font-medium text-default">{{ connection.domain }}</span>
    </p>
    <div class="mt-2 flex flex-wrap items-center gap-2">
      <UBadge :color="connection.domain_verified_at ? 'success' : 'warning'" variant="subtle" size="sm">
        {{ connection.domain_verified_at ? 'Domain verified' : 'Domain verification required' }}
      </UBadge>
      <UButton
        v-if="canEdit && !connection.domain_verified_at && !challenge"
        label="Show TXT record"
        variant="link"
        size="xs"
        :loading="loadingRecord"
        @click="loadRecord"
      />
    </div>
    <div v-if="canEdit && !connection.domain_verified_at && challenge" class="mt-3 space-y-3 text-sm">
      <p class="text-muted">
        Add this TXT record at your DNS provider, then verify the domain to enable automatic sign-in routing, account creation and account linking.
      </p>
      <dl class="space-y-2">
        <div v-for="field in ['host', 'value']" :key="field">
          <dt class="mb-1 font-medium capitalize">{{ field }}</dt>
          <dd><CopyContent :content="challenge[field]" label="Copy" /></dd>
        </div>
      </dl>
      <UButton label="Verify domain" size="sm" :loading="verifying" @click="checkDomain" />
    </div>
  </div>
</template>

<script setup>
import CopyContent from '~/components/open/forms/components/CopyContent.vue'
import { useOidcConnections } from '~/composables/query/useOidcConnections'

const props = defineProps({
  workspaceId: { type: Number, required: true },
  connection: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
})

const connection = toRef(props, 'connection')
const canEdit = toRef(props, 'canEdit')

const emit = defineEmits(['edit', 'delete'])

const alert = useAlert()
const { domainVerification, verifyDomain } = useOidcConnections(toRef(props, 'workspaceId'))
const { mutateAsync: fetchRecord, isPending: loadingRecord, data: verification } = domainVerification()
const { mutateAsync: verify, isPending: verifying } = verifyDomain()
const challenge = computed(() => verification.value?.challenge)
const target = computed(() => ({ workspaceId: props.workspaceId, connectionId: connection.value.id }))

const loadRecord = () => {
  fetchRecord(target.value)
    .catch(error => alert.error(error.response?._data?.message ?? 'Could not load the TXT record.'))
}

const checkDomain = () => {
  verify(target.value)
    .then(() => alert.success('SSO domain verified.'))
    .catch(error => alert.error(error.response?._data?.message ?? 'Could not verify the SSO domain.'))
}
</script>

