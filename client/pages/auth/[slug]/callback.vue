<template>
  <div class="flex flex-grow mt-6 mb-10">
    <two-factor-verification-modal
      v-if="pendingAuthToken"
      :show="showTwoFactorModal"
      :pending-auth-token="pendingAuthToken"
      :public-site-locale="publicLocale"
      @verified="handleTwoFactorVerifiedAndRedirect"
      @cancel="handleTwoFactorCancel"
    />

    <div class="w-full md:w-2/3 md:mx-auto md:max-w-md px-4">
      <div
        v-if="loading || showTwoFactorModal"
        class="m-10"
      >
        <h3 class="my-6 text-center">
          {{ publicCopy(showTwoFactorModal ? 'oauthVerifyingCode' : isRetrying ? 'oidcCallbackReconnecting' : 'oidcCallbackCompleting') }}
        </h3>
        <Loader class="h-6 w-6 mx-auto m-10" />
      </div>
      <div
        v-else-if="error"
        class="m-6 flex flex-col items-center space-y-4"
      >
        <UAlert
          icon="i-lucide-alert-triangle"
          color="error"
          variant="subtle"
          class="w-full"
          :title="publicCopy('oidcCallbackFailed')"
          :description="error"
        />
        <UButton
          v-if="linkToken"
          color="primary"
          :label="publicCopy('oidcLinkAccount')"
          @click="goToLinkLogin"
        />
        <UButton
          :to="publicPath({ name: 'login' })"
          :label="publicCopy('oidcBackToSignIn')"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { oidcApi } from "~/api"
import { redirectToOidcProvider } from "~/lib/oidc/redirect"
import {
  getOidcRetryAfterSeconds,
  isOidcRateLimitedError,
  oidcRateLimitMessage,
} from "~/lib/oidc/rate-limit"
import {
  canAutomaticallyRetryOidcSignIn,
  clearOidcAutomaticRetry,
  consumeOidcStateVerifier,
  markOidcAutomaticRetry,
  storeOidcStateVerifier,
} from "~/lib/oidc/state-verifier"

definePageMeta({ layout: 'empty' })

const { publicCopy, publicLocale, publicPath, publicRequestOptions, restoreLocale } = usePublicAuthLocale()
const { withAppName } = useInstanceBranding()

const router = useRouter()
const consumeIntendedUrl = useIntendedUrl()
const route = useRoute()
const loading = ref(true)
const error = ref(null)
const linkToken = ref(null)
const callbackStarted = ref(false)
const isRetrying = ref(false)
const { startLink } = useOidcLinking()
const authFlow = useAuthFlow()
const { showTwoFactorModal, pendingAuthToken, handleTwoFactorVerified, handleTwoFactorCancel: handleTwoFactorCancelFromFlow, handleTwoFactorError } = authFlow

const authorizationCodeWasAlreadyUsed = (providerError) => {
  return providerError.includes('AADSTS54005') || providerError.includes('Authorization code was already redeemed')
}

const localizedRateLimit = (error) => {
  const seconds = getOidcRetryAfterSeconds(error)
  return publicLocale.value === 'en'
    ? oidcRateLimitMessage(seconds)
    : publicCopy('signInRetryDescription', { seconds })
}

const retryOidcSignIn = (slug) => {
  markOidcAutomaticRetry(slug)
  isRetrying.value = true

  return oidcApi.redirect(slug, publicRequestOptions())
    .then((response) => {
      if (!response.redirect_url) {
        return { started: false }
      }

      storeOidcStateVerifier(slug, response.state, response.state_verifier, publicLocale.value)
      redirectToOidcProvider(response.redirect_url)
      return { started: true }
    })
    .catch((error) => ({ started: false, error }))
}

const handleCallback = async () => {
  if (callbackStarted.value) return

  callbackStarted.value = true
  const slug = route.params.slug
  
  try {
    // Build query params object from route
    const queryParams = {}
    Object.keys(route.query).forEach(key => {
      if (route.query[key]) {
        queryParams[key] = route.query[key]
      }
    })
    const state = Array.isArray(route.query.state) ? route.query.state[0] : route.query.state
    const flow = consumeOidcStateVerifier(slug, state)
    await restoreLocale(flow?.locale)
    
    // Call the OIDC callback endpoint to process authorization code
    let response
    try {
      response = await oidcApi.callback(slug, queryParams, flow?.verifier, publicRequestOptions())
    } catch (error) {
      // Handle 422 responses that indicate 2FA is required (not validation errors)
      const twoFactorResponse = handleTwoFactorError(error)
      if (twoFactorResponse) {
        response = twoFactorResponse
      } else {
        throw error
      }
    }
    
    // Handle authentication success (handles both 2FA and non-2FA cases)
    // handleAuthSuccess will check for requires_2fa and show modal if needed
    await authFlow.handleAuthSuccess(response, 'oidc', response.new_user)
    clearOidcAutomaticRetry(slug)
    
    // If 2FA modal is shown, don't redirect yet (handled in handleTwoFactorVerifiedAndRedirect)
    if (showTwoFactorModal.value) {
      loading.value = false
      return
    }
    
    // No 2FA required, proceed with redirect
    // Response should contain token and user when 2FA is not required
    if (!response.token || !response.user) {
      throw new Error("Unexpected response format from OIDC callback")
    }
    
    finishSignIn(response.new_user)
  } catch (err) {
    console.error("[OIDC Callback] Authentication error:", err)
    
    const errorResponse = err.response?._data || {}
    const errorMessage = errorResponse.message || err.message || "Authentication failed"
    const providerError = [errorResponse.message, errorResponse.error_description, err.message]
      .filter(Boolean)
      .join(' ')
    error.value = publicCopy('oidcCallbackHelp')
    
    // Handle specific error cases
    if (errorResponse.error === 'oidc_account_link_required' && errorResponse.link_token) {
      error.value = publicCopy('oidcLinkRequired')
      linkToken.value = errorResponse.link_token
    } else if (errorResponse.error === 'oidc_domain_verification_required') {
      error.value = publicCopy('oidcDomainVerificationRequired')
    } else if (isOidcRateLimitedError(err)) {
      error.value = localizedRateLimit(err)
    } else if (authorizationCodeWasAlreadyUsed(providerError)) {
      if (canAutomaticallyRetryOidcSignIn(slug)) {
        return retryOidcSignIn(slug)
          .then(({ started, error: retryError }) => {
            if (started) return

            isRetrying.value = false
            error.value = isOidcRateLimitedError(retryError)
              ? localizedRateLimit(retryError)
              : publicCopy('oidcReconnectFailed')
            loading.value = false
          })
      }

      error.value = publicCopy('oidcReconnectFailed')
    } else if (publicLocale.value === 'en' && errorMessage.includes('more than 2 users')) {
      error.value = 'This self-hosted instance is limited to 2 users without an Enterprise license. Ask the instance admin to activate a license or remove another user.'
    } else if (errorMessage.includes('account with this email already exists')) {
      error.value = publicCopy('oidcAccountRequiresAdmin')
    } else if (errorMessage.includes('blocked')) {
      error.value = publicCopy('oidcAccountBlocked')
    }
    
    loading.value = false
  }
}

const handleTwoFactorCancel = () => {
  handleTwoFactorCancelFromFlow()
  router.push(publicPath({ name: 'login' }))
}

const goToLinkLogin = () => {
  startLink(linkToken.value, publicLocale.value)
}

const handleTwoFactorVerifiedAndRedirect = async (tokenData) => {
  await handleTwoFactorVerified(tokenData)
  finishSignIn(tokenData.new_user)
}

const finishSignIn = (newUser) => {
  router.push(consumeIntendedUrl() || { name: newUser ? 'forms-create' : 'home' })
  useAlert(publicCopy).success(newUser ? withAppName(publicCopy('welcomeToOpnform')) : publicCopy('successfullyLoggedIn'))
}

onMounted(() => {
  // Set a timeout to ensure we don't get stuck in loading state
  const timeoutId = setTimeout(() => {
    if (loading.value) {
      loading.value = false
      error.value = publicCopy('oidcCallbackTimedOut')
    }
  }, 10000) // 10 second timeout
  
  handleCallback().finally(() => {
    clearTimeout(timeoutId)
  })
})
</script>
