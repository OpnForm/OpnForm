<template>
  <div>
    <forgot-password-modal
      :show="showForgotModal"
      @close="showForgotModal = false"
    />

    <two-factor-verification-modal
      v-if="pendingAuthToken"
      :show="showTwoFactorModal"
      :pending-auth-token="pendingAuthToken"
      @verified="handleTwoFactorVerifiedAndRedirect"
      @cancel="cancelTwoFactor"
    />

    <v-form
      method="POST"
      :form="form"
      @submit.prevent="login"
    >
      <!-- Email -->
      <text-input
        name="email"
        :label="publicCopy('email')"
        required
        :placeholder="publicCopy('yourEmailAddress')"
        @blur="checkOidcOptions"
      />

      <UAlert
        v-if="isLinkingExistingAccount"
        class="mt-3"
        icon="i-lucide-link"
        color="primary"
        variant="subtle"
        :title="publicCopy('linkYourExistingAccount')"
        :description="withAppName(publicCopy('signInOnceWithYourExistingOpnform'))"
      />

      <UAlert
        v-if="isOidcSignIn && isOidcRateLimited"
        class="mt-3"
        icon="i-lucide-clock-3"
        color="warning"
        variant="subtle"
        :title="publicCopy('pleaseWaitBeforeTryingAgain')"
        :description="publicCopy('signInRetryDescription', { seconds: oidcRetryAfterSeconds })"
      />

      <!-- Password - hidden if OIDC available and not forced to show -->
      <VTransition name="fadeHeight">
      <text-input
        v-if="showPasswordField"
        ref="passwordInputRef"
        native-type="password"
        :placeholder="publicCopy('yourPassword')"
        name="password"
        :label="publicCopy('password')"
        required
        @input-filled="login"
      />
      </VTransition>  

      <!-- Remember Me & Forgot Password - only show when password field is visible -->
      <div v-if="showPasswordField" class="relative mt-1.5 flex flex-wrap items-center justify-between gap-x-3">
        <CheckboxInput
          class="w-auto!"
          name="remember"
          size="small"
          :label="publicCopy('rememberMe')"
        />

        <div class="ml-auto text-right">
          <a
            href="#"
            class="inline-flex min-h-11 items-center text-sm text-neutral-600 hover:text-neutral-700 hover:underline sm:min-h-0"
            @click.prevent="showForgotModal = true"
          >
            {{ publicCopy('forgotYourPassword') }}
          </a>
        </div>
      </div>

      <!-- Submit Button -->
      <UButton
        class="mt-2 text-center max-sm:min-h-11"
        block
        size="lg"
        :loading="form.busy"
        :disabled="form.busy || (isOidcSignIn && isOidcRateLimited)"
        type="submit"
        :label="submitButtonLabel"
        :ui="{ label: 'whitespace-normal wrap-anywhere' }"
      />

      <UButton
        v-if="useFeatureFlag('services.google.auth') && !useFeatureFlag('self_hosted')"
        native-type="button"
        color="neutral"
        variant="outline"
        size="lg"
        class="space-x-4 mt-4 flex items-center max-sm:min-h-11"
        block
        :disabled="form.busy"
        :loading="false"
        @click.prevent="signInwithGoogle"
        icon="devicon:google"
        :label="publicCopy('signInWithGoogle')"
      />
      <p
        v-if="!useFeatureFlag('self_hosted')"
        class="text-neutral-500 text-sm text-center mt-4"
      >
        {{ publicCopy('donTHaveAnAccount') }}
        <a
          v-if="isQuick"
          href="#"
          class="font-semibold ml-1"
          @click.prevent="$emit('openRegister')"
        >{{ publicCopy('signUp') }}</a>
        <NuxtLink
          v-else
          :to="publicPath({ name: 'register' })"
          class="font-semibold ml-1"
        >
          {{ publicCopy('signUp') }}
        </NuxtLink>
      </p>
    </v-form>

    <!-- Google One Tap -->
    <ClientOnly>
      <GoogleOneTap
        context="signin"
        @two-factor-required="takeOverTwoFactor"
      />
    </ClientOnly>
  </div>
</template>

<script setup>
import ForgotPasswordModal from "../ForgotPasswordModal.vue"
import GoogleOneTap from "~/components/vendor/GoogleOneTap.vue"
import { WindowMessageTypes } from "~/composables/useWindowMessage"
import {
  getOidcRetryAfterSeconds,
  isOidcRateLimitedError,
} from "~/lib/oidc/rate-limit"
import { clearOidcAutomaticRetry, storeOidcStateVerifier } from "~/lib/oidc/state-verifier"

const { publicCopy, publicPath, publicLocale, publicRequestOptions } = usePublicSite()
const { withAppName } = useInstanceBranding()

// Props
const props = defineProps({
  isQuick: {
    type: Boolean,
    required: false,
    default: false,
  },
})

// Emits
defineEmits(['openRegister'])

// Composables
const oAuth = useOAuth({ publicCopy, publicRequestOptions })
const router = useRouter()
const consumeIntendedUrl = useIntendedUrl()
const { login: loginMutationFactory } = useAuth()
const authFlow = useAuthFlow()
const { showTwoFactorModal, pendingAuthToken, handleTwoFactorVerified, handleTwoFactorCancel, handleTwoFactorError } = authFlow
const { linkToken, completeLinkIfNeeded } = useOidcLinking({ publicCopy, publicLocale, publicRequestOptions })

// Feature flags
const oidcAvailable = computed(() => useFeatureFlag('oidc.available', false))
const oidcForced = computed(() => useFeatureFlag('oidc.forced', false))

// Reactive data
const form = useForm({
  email: "",
  password: "",
  remember: false,
})

const loginMutation = loginMutationFactory({
  requestOptions: publicRequestOptions,
})
const showForgotModal = ref(false)
const isLinkingExistingAccount = computed(() => Boolean(linkToken.value))
const showPasswordField = ref(!oidcAvailable.value || isLinkingExistingAccount.value)
const passwordInputRef = ref(null)
const oidcRetryAfterSeconds = ref(0)
let oidcRateLimitTimer = null

const isOidcSignIn = computed(() => oidcAvailable.value && !showPasswordField.value)
const isOidcRateLimited = computed(() => oidcRetryAfterSeconds.value > 0)
const submitButtonLabel = computed(() => {
  if (isOidcSignIn.value && isOidcRateLimited.value) {
    return publicCopy('signInRetryIn', { seconds: oidcRetryAfterSeconds.value })
  }

  return isOidcSignIn.value ? publicCopy('continue') : publicCopy('logInToContinue')
})

const clearOidcRateLimitTimer = () => {
  if (oidcRateLimitTimer) {
    clearInterval(oidcRateLimitTimer)
    oidcRateLimitTimer = null
  }
}

const startOidcRateLimitTimer = (error) => {
  oidcRetryAfterSeconds.value = getOidcRetryAfterSeconds(error)
  clearOidcRateLimitTimer()

  oidcRateLimitTimer = setInterval(() => {
    oidcRetryAfterSeconds.value -= 1

    if (oidcRetryAfterSeconds.value <= 0) {
      oidcRetryAfterSeconds.value = 0
      clearOidcRateLimitTimer()
    }
  }, 1000)
}

const handleOidcRateLimitError = (error) => {
  if (!isOidcRateLimitedError(error)) return false

  startOidcRateLimitTimer(error)
  return true
}

// Watch for password field visibility to focus it
watch(showPasswordField, async (newValue) => {
  if (newValue) {
    await nextTick()
    // Find the password input element by name/id
    const passwordInput = document.querySelector('input[name="password"][type="password"]')
    if (passwordInput) {
      passwordInput.focus()
    }
  }
})

watch(linkToken, (newToken) => {
  if (newToken) {
    showPasswordField.value = true
  }
})

// Lifecycle
onMounted(() => {
  // Use the window message composable
  const windowMessage = useWindowMessage(WindowMessageTypes.LOGIN_COMPLETE)
  
  // Listen for login complete messages
  windowMessage.listen(() => {
    redirect()
  })
})

onBeforeUnmount(() => {
  clearOidcRateLimitTimer()
})

// Methods
const checkOidcOptions = async () => {
  if (isLinkingExistingAccount.value || !oidcAvailable.value || !form.email || form.busy || isOidcRateLimited.value) {
    return
  }

  form.post('/auth/oidc/options', { ...publicRequestOptions(), body: { email: form.email } })
    .then(async (response) => {
      if (response.action === 'redirect') {
        // Get the redirect URL from the backend
        try {
          clearOidcAutomaticRetry(response.slug)
          const redirectResponse = await form.post(`/auth/${response.slug}/redirect`, publicRequestOptions())
          
          if (redirectResponse.redirect_url) {
            storeOidcStateVerifier(response.slug, redirectResponse.state, redirectResponse.state_verifier, publicLocale.value)
            // Redirect to OIDC provider
            window.location.href = redirectResponse.redirect_url
            return
          } else if (redirectResponse.error) {
            // Handle error from redirect endpoint
            useAlert().error(publicLocale.value !== 'en' ? publicCopy('oidcConnectionUnavailable') : redirectResponse.error)
            if (!oidcForced.value) showPasswordField.value = true
            return
          }
        } catch (error) {
          if (handleOidcRateLimitError(error)) return

          // Handle network or server errors
          const errorMessage = error.response?._data?.error || error.response?._data?.message || 'Failed to initiate OIDC authentication'
          useAlert().error(publicLocale.value !== 'en' ? publicCopy('oidcConnectionUnavailable') : errorMessage)
          if (!oidcForced.value) showPasswordField.value = true
          return
        }
      } else if (response.action === 'blocked') {
        // OIDC is forced but no connection found
        showPasswordField.value = false
        form.password = ''
        useAlert().error(publicCopy('oidcAuthenticationIsRequiredPleaseContactYour'))
        return
      } else if (response.action === 'fallback' || !oidcForced.value) {
        // The last verified domain may have changed since the login flags were cached.
        showPasswordField.value = true
      }
    })
    .catch((error) => {
      if (handleOidcRateLimitError(error)) return

      // Form automatically handles 422 validation errors (invalid email, etc.)
      // Only show password field as fallback for non-validation errors
      if (error.response?.status !== 422 && !oidcForced.value) {
        showPasswordField.value = true
      }
    })
}

const login = () => {
  // If OIDC is available and password field is hidden, check OIDC options first
  if (oidcAvailable.value && !showPasswordField.value && form.email) {
    checkOidcOptions()
    return
  }

  // Normal password login
  if (!form.password && showPasswordField.value) {
    useAlert().error(publicCopy('passwordIsRequired'))
    return
  }

  if (linkToken.value) {
    form.oidc_link_token = linkToken.value
  } else {
    delete form.oidc_link_token
  }

  form.mutate(loginMutation).then(() => {
    // If 2FA modal is shown, don't redirect yet (handled in handleTwoFactorVerified)
    if (!showTwoFactorModal.value) {
      completeLinkIfNeeded().then((shouldRedirect) => {
        if (shouldRedirect) {
          redirect()
        }
      })
    }
  }).catch((error) => {
    // Check if this is a 2FA requirement (422 with requires_2fa flag)
    const twoFactorData = handleTwoFactorError(error)
    if (twoFactorData) {
      // This is a 2FA requirement, already handled in onError, just return
      return
    }
    
    // Handle other errors
    console.log(error)
    if (error.response?._data?.message == "You must change your credentials when in self host mode") {
      redirect()
    }
  })
}

const redirect = () => {
  if (props.isQuick) {
    // Use window message instead of event
    const afterLoginMessage = useWindowMessage(WindowMessageTypes.AFTER_LOGIN)
    afterLoginMessage.send(window)
    return
  }

  router.push(consumeIntendedUrl() || { name: 'home' })
}

const showOAuthError = (error) => {
  if (error.response?.status === 422 && error.response?.data?.message) {
    useAlert().error(error.response.data.message)
  } else {
    useAlert().error(publicCopy('signInFailedPleaseTryAgain'))
  }
}

const signInwithGoogle = () => {
  try {
    oAuth.guestConnect('google', true)
  } catch (error) {
    showOAuthError(error)
  }
}

// This form's 2FA modal is the only one on the sign-in page. Google One Tap hands over its
// challenge with its own next step (its redirect), which runs once the code is verified.
let handedOverChallenge = null

const takeOverTwoFactor = (challenge) => {
  if (challenge.challengeToken === pendingAuthToken.value) {
    handedOverChallenge = challenge
  }
}

const cancelTwoFactor = () => {
  handedOverChallenge = null
  handleTwoFactorCancel()
}

const handleTwoFactorVerifiedAndRedirect = (tokenData, challengeToken) => {
  if (challengeToken !== pendingAuthToken.value) return

  const nextStep = handedOverChallenge?.challengeToken === challengeToken
    ? handedOverChallenge.onVerified
    : null
  handedOverChallenge = null
  return handleTwoFactorVerified(tokenData).then(() => {
    if (nextStep) {
      return nextStep(tokenData)
    }
    return completeLinkIfNeeded().then((shouldRedirect) => {
      if (shouldRedirect) {
        redirect()
      }
    })
  })
}
</script>
