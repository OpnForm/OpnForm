<template>
  <UModal
    :open="isOpen"
    :ui="{ content: 'sm:max-w-md' }"
    :dismissible="true"
    @close="handleCancel"
  >
    <template #header>
      <h2 class="text-lg font-semibold">{{ publicCopy('twoFactorAuthentication') }}</h2>
    </template>

    <template #body>
      <div class="space-y-4">
        <p class="text-sm text-neutral-600">
          {{ publicCopy('enterThe6DigitCodeFromYour') }}
        </p>

        <div class="flex justify-center">
          <UPinInput
            v-model="code"
            :length="6"
            type="number"
            otp
            autofocus
            size="lg"
            :highlight="!!error"
            @complete="handleComplete"
            @update:model-value="handleCodeChange"
          />
        </div>

        <div v-if="error && hasAttemptedVerification" class="mt-4">
          <UAlert
            color="error"
            variant="subtle"
            :description="error"
          />
        </div>

        <div class="mt-4 text-center">
          <UButton
            variant="link"
            size="sm"
            @click="showRecoveryCode = !showRecoveryCode"
          >
            {{ publicCopy('useRecoveryCodeInstead') }}
          </UButton>
        </div>

        <VTransition name="fadeHeight">
          <div v-if="showRecoveryCode" class="mt-4">
            <TextInput
              v-model="recoveryCode"
              :label="publicCopy('recoveryCode')"
              :placeholder="publicCopy('enterRecoveryCode')"
              @keyup.enter="verifyRecoveryCode"
            />
            <UButton
              class="mt-2"
              block
              :loading="verifying"
              @click="verifyRecoveryCode"
            >
              {{ publicCopy('verifyRecoveryCode') }}
            </UButton>
          </div>
        </VTransition>
      </div>
    </template>

    <template #footer>
      <div class="flex justify-end gap-2">
        <UButton
          color="neutral"
          variant="outline"
          @click="handleCancel"
        >
          {{ publicCopy('cancel') }}
        </UButton>
      </div>
    </template>
  </UModal>
</template>

<script setup>
import { authApi } from '~/api/auth'

const props = defineProps({
  show: { type: Boolean, required: true },
  pendingAuthToken: { type: String, default: null },
  publicSiteLocale: { type: String, default: null },
})
const { publicCopy, publicRequestOptions } = usePublicSite(() => props.publicSiteLocale)

const emit = defineEmits(['verified', 'cancel'])

const isOpen = computed(() => props.show && !!props.pendingAuthToken)

const code = ref([])
const recoveryCode = ref('')
const showRecoveryCode = ref(false)
const verifying = ref(false)
let verificationVersion = 0
const error = ref(null)
const hasAttemptedVerification = ref(false) // Track if we've actually tried to verify

// Opening the modal or replacing its challenge starts a fresh verification.
watch([() => props.show, () => props.pendingAuthToken], ([isShowing]) => {
  verificationVersion++
  if (isShowing) {
    error.value = null
    code.value = []
    recoveryCode.value = ''
    showRecoveryCode.value = false
    verifying.value = false
    hasAttemptedVerification.value = false
  }
}, { immediate: true })


const handleCodeChange = (value) => {
  // Clear error when user starts typing a new code (only if we've attempted verification before)
  if (error.value && hasAttemptedVerification.value && value && value.length < 6) {
    error.value = null
  }
}

const handleComplete = async (value) => {
  // Only verify if we have exactly 6 digits, we're not already verifying, and value is valid
  if (value && Array.isArray(value) && value.length === 6 && !verifying.value) {
    const codeString = value.join('')
    // Ensure all digits are valid numbers
    if (codeString.length === 6 && /^\d{6}$/.test(codeString)) {
      await verifyCode(codeString)
    }
  }
}

const verifyCode = async (codeValue, isRecovery = false) => {
  // Validate code format before making API call
  if (verifying.value || !codeValue || (isRecovery ? !/^[a-zA-Z0-9]{8}$/.test(codeValue) : !/^\d{6}$/.test(codeValue))) {
    return
  }

  const challengeToken = props.pendingAuthToken
  if (!challengeToken) {
    error.value = publicCopy('twoFactorSessionExpired')
    return
  }

  verifying.value = true
  error.value = null
  hasAttemptedVerification.value = true

  const attemptVersion = verificationVersion
  const isCurrentAttempt = () => attemptVersion === verificationVersion
    && challengeToken === props.pendingAuthToken
  try {
    const response = await authApi.twoFactor.verify({
      pending_auth_token: challengeToken,
      code: codeValue,
    }, publicRequestOptions())

    if (isCurrentAttempt() && isOpen.value) emit('verified', response, challengeToken)
  } catch (err) {
    if (!isCurrentAttempt()) return
    // TanStack Query errors have different structure - check for response or data
    if (err.response) {
      error.value = err.response?._data?.message || err.response?._data?.errors?.code?.[0] || publicCopy('twoFactorInvalidCode')
    } else if (err.data) {
      error.value = err.data?.message || err.data?.errors?.code?.[0] || publicCopy('twoFactorInvalidCode')
    } else {
      // Network error or other issue
      console.error(publicCopy('2faVerificationError'), err)
      error.value = publicCopy('twoFactorConnectionError')
    }
    code.value = []
  } finally {
    if (isCurrentAttempt()) verifying.value = false
  }
}

const verifyRecoveryCode = async () => {
  if (!recoveryCode.value) return
  await verifyCode(recoveryCode.value.trim(), true)
}

const handleCancel = () => {
  verificationVersion++
  verifying.value = false
  code.value = []
  recoveryCode.value = ''
  showRecoveryCode.value = false
  error.value = null
  emit('cancel')
}
</script>

