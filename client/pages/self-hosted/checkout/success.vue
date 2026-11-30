<template>
  <div class="min-h-screen flex items-center justify-center bg-neutral-50 px-4">
    <div class="max-w-lg w-full text-center space-y-6">
      <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-green-100">
        <Icon name="i-heroicons-check-circle" class="h-10 w-10 text-green-600" />
      </div>

      <h1 class="text-2xl font-bold text-neutral-900">{{ publicCopy('licensePaymentReceived') }}</h1>
      <p class="text-neutral-600">
        {{ publicCopy('licenseCheckEmail') }}
      </p>

      <div class="bg-white rounded-xl border border-neutral-200 p-6 text-left space-y-4">
        <h2 class="text-lg font-semibold text-neutral-900">{{ publicCopy('licenseActivationHeading') }}</h2>
        <ol class="space-y-3 text-sm text-neutral-700">
          <li v-for="(step, index) in activationSteps" :key="step" class="flex gap-3">
            <span class="flex-shrink-0 flex items-center justify-center h-6 w-6 rounded-full bg-blue-100 text-blue-700 font-semibold text-xs">{{ index + 1 }}</span>
            <span>{{ publicCopy(step) }}</span>
          </li>
        </ol>
      </div>

      <p class="text-sm text-neutral-500">
        {{ publicCopy('licenseCheckSpam') }}
      </p>
      <UButton
        icon="i-heroicons-chat-bubble-left-right"
        @click="crisp.openChat"
      >
        {{ publicCopy('licenseNeedHelp') }}
      </UButton>
    </div>
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const activationSteps = ['licenseCopyKey', 'licenseReturnToInstance', 'licenseOpenUserSettings', 'licenseActivateKey']

definePageMeta({
  layout: 'default',
  middleware: ['self-hosted'],
})

useOpnSeoMeta({
  title: publicCopy('licensePaymentReceived'),
})

const crisp = useCrisp()
</script>
