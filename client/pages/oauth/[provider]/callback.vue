<template>
  <div class="flex flex-grow mt-6 mb-10">
    <two-factor-verification-modal
      v-if="pendingAuthToken"
      :show="showTwoFactorModal"
      :pending-auth-token="pendingAuthToken"
      :public-site-locale="oauthLocale"
      @verified="handleTwoFactorVerifiedAndRedirect"
      @cancel="handleTwoFactorCancel"
    />

    <div class="w-full md:w-2/3 md:mx-auto md:max-w-md px-4">
      <div
        v-if="loading || showTwoFactorModal"
        class="m-10"
      >
        <h3 class="my-6 text-center">
          {{ publicCopy(showTwoFactorModal ? 'oauthVerifyingCode' : 'oauthPleaseWait') }}
        </h3>
        <Loader class="h-6 w-6 mx-auto m-10" />
      </div>
      <div
        v-else
        class="m-6 flex flex-col items-center space-y-4"
      >
        <p class="text-center" role="alert">
          {{ publicCopy(failureKey || 'signInFailedPleaseTryAgain') }}
        </p>
        <UButton
          v-if="failureKey"
          :label="publicCopy('oauthReturnToRetry')"
          @click="returnToRetry"
        />
        <UButton
          v-else
          :to="publicPath({ name: 'login' })"
          :label="publicCopy('backToLogIn')"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { WindowMessageTypes } from "~/composables/useWindowMessage"
import { authApi } from "~/api"
import { getOAuthInviteErrorMessage } from "~/lib/oauth-invite-error"
import { consumeOAuthState } from "~/lib/oauthState"

definePageMeta({ layout: 'empty' })

const { authLocale: oauthLocale, publicCopy, publicPath, publicRequestOptions, restoreLocale } = usePublicAuthLocale()

const router = useRouter()
const consumeIntendedUrl = useIntendedUrl()
const route = useRoute()
const loading = ref(true)
const failureKey = ref(null)
const returnPath = ref(null)
const authFlow = useAuthFlow(publicCopy)
const { showTwoFactorModal, pendingAuthToken, handleTwoFactorVerified, handleTwoFactorCancel: handleTwoFactorCancelFromFlow, handleTwoFactorError } = authFlow

const loginMessage = useWindowMessage(WindowMessageTypes.LOGIN_COMPLETE)
const providerMessage = useWindowMessage(WindowMessageTypes.OAUTH_PROVIDER_CONNECTED)

// Release the opener as soon as the refusal is known, including when the
// user dismisses the tab instead of clicking the return button.
watch(failureKey, (failure) => {
  if (failure && window.opener && !window.opener.closed) {
    window.opener.postMessage(WindowMessageTypes.OAUTH_PROVIDER_CANCELLED, window.location.origin)
  }
})

function returnToRetry() {
  // Return to the original invitation or integration without replaying the callback.
  if (!returnPath.value && window.opener && !window.opener.closed) {
    window.close()
    return
  }
  router.replace(returnPath.value || publicPath({ name: 'login' }))
}

const handleCallback = async () => {
  const provider = route.params.provider
  const { state, code, error: providerError } = route.query
  
  try {
    const flow = consumeOAuthState(provider, state)
    if (!flow) {
      if (provider === 'google') {
        failureKey.value = 'oauthAttemptExpired'
        loading.value = false
        return
      }
      throw new Error("OAuth was not initiated in this browser or has expired")
    }
    await restoreLocale(flow.locale)
    returnPath.value = flow.returnPath
    // Let the API consume the state even when Google returns no usable code.
    const payloadData = { state }
    if (provider === 'google' && providerError !== undefined) {
      payloadData.error = providerError === 'access_denied' ? 'access_denied' : 'unknown'
    } else if (provider !== 'google' || (typeof code === 'string' && code.trim())) {
      payloadData.code = code
    }
    
    // Call the OAuth callback endpoint directly to get the raw response
    let response
    try {
      response = await authApi.oauth.callback(provider, payloadData, publicRequestOptions())
    } catch (error) {
      if (provider === 'google') {
        const reason = error.response?._data?.error
        if (error.response?.status === 419) failureKey.value = 'oauthAttemptExpired'
        else if (reason === 'oauth_access_denied') failureKey.value = 'oauthGoogleDenied'
        else if (reason === 'oauth_incomplete') failureKey.value = 'oauthGoogleIncomplete'
        if (failureKey.value) {
          loading.value = false
          return
        }
      }

      // Handle 422 responses that indicate 2FA is required (not validation errors)
      const twoFactorResponse = handleTwoFactorError(error)
      if (twoFactorResponse) {
        response = twoFactorResponse
      } else {
        throw error
      }
    }
    
    // Check if this is an authentication response (has token or requires_2fa) or integration response (has provider)
    if (response.token || (response.requires_2fa && response.pending_auth_token)) {
      // Authentication flow - user was not logged in
      // handleAuthSuccess will check for requires_2fa and show modal if needed
      await authFlow.handleAuthSuccess(response, provider, response.new_user)
      
      // If 2FA modal is shown, don't redirect yet (handled in handleTwoFactorVerifiedAndRedirect)
      if (showTwoFactorModal.value) {
        loading.value = false
        return
      }
      
      // Only proceed with redirect if we have a token (2FA not required)
      // If requires_2fa is true, we already returned above
      if (response.token && !response.new_user) {
        // Handle existing user login
        if (window.opener) {
          try {
            await Promise.all([
              loginMessage.send(window.opener, {
                waitForAcknowledgment: true,
                timeout: 500
              }),
              providerMessage.send(window.opener, {
                useMessageChannel: false,
                waitForAcknowledgment: false
              })
            ])
            
            window.close()
            loading.value = false
          } catch {
            loading.value = false
          }
        } else {
          router.push(consumeIntendedUrl() || { name: 'home' })
        }
      } else {
        // Handle new user registration
        router.push(consumeIntendedUrl() || { name: 'forms-create' })
        useAlert(publicCopy).success(publicCopy('oauthGoogleAccountCreated'))
      }
    } else if (response.provider) {
      // Integration flow - user was already logged in, provider was connected
      if (window.opener) {
        try {
          await providerMessage.send(window.opener, {
            useMessageChannel: false,
            waitForAcknowledgment: false
          })
          
          if (response.autoClose) {
            window.close()
          } else {
            useAlert().success(`${response.provider.name} account connected successfully!`)
            loading.value = false
          }
        } catch {
          if (!response.autoClose) {
            useAlert().success(`${response.provider.name} account connected successfully!`)
            loading.value = false
          }
        }
      } else {
        // No opener (tab or cross-context) → rely on useWindowMessage (BC under the hood)
        await providerMessage.send(null, { waitForAcknowledgment: false })
        if (response.autoClose) {
          window.close()
        } else {
          useAlert().success(`${response.provider.name} account connected successfully!`)
          router.push({ name: "home" })
        }
      }
    } else {
      throw new Error("Unexpected response format from OAuth callback")
    }
  } catch (error) {
    console.error("[OAuth Callback] Social login error:", error)
    useAlert(publicCopy).error(getOAuthInviteErrorMessage(error)
      || ((!oauthLocale.value || oauthLocale.value === 'en') && error.response?._data?.message)
      || publicCopy('signInFailedPleaseTryAgain'))
    loading.value = false
  }
}

const handleTwoFactorCancel = () => {
  handleTwoFactorCancelFromFlow()
  router.push(publicPath({ name: 'login' }))
}

const handleTwoFactorVerifiedAndRedirect = async (tokenData) => {
  await handleTwoFactorVerified(tokenData)
  
  // Handle redirect based on user status
  if (tokenData.new_user) {
    router.push(consumeIntendedUrl() || { name: 'forms-create' })
    useAlert(publicCopy).success(publicCopy('oauthGoogleAccountCreated'))
  } else {
    if (window.opener) {
      try {
        await Promise.all([
          loginMessage.send(window.opener, {
            waitForAcknowledgment: true,
            timeout: 500
          }),
          providerMessage.send(window.opener, {
            useMessageChannel: false,
            waitForAcknowledgment: false
          })
        ])
        
        window.close()
      } catch {
        router.push(consumeIntendedUrl() || { name: 'home' })
      }
    } else {
      router.push(consumeIntendedUrl() || { name: 'home' })
    }
  }
}

onMounted(() => {
  // Set a timeout to ensure we don't get stuck in loading state
  const timeoutId = setTimeout(() => {
    if (loading.value) {
      loading.value = false
      console.error("Social login timed out")
    }
  }, 10000) // 10 second timeout
  
  handleCallback().finally(() => {
    clearTimeout(timeoutId)
  })
})
</script>
