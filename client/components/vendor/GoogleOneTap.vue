<template>
  <div>
    <two-factor-verification-modal
      v-if="ownsTwoFactorModal && pendingAuthToken"
      :show="showTwoFactorModal"
      :pending-auth-token="pendingAuthToken"
      @verified="handleTwoFactorVerifiedAndRedirect"
      @cancel="handleTwoFactorCancel"
    />
    
    <div 
      v-if="shouldShowOneTap"
      id="g_id_onload"
      :data-client_id="googleClientId"
      :data-context="context"
      :data-cancel_on_tap_outside="false"
      data-use_fedcm_for_prompt="false"
    />
  </div>
</template>

<script setup>
import { getOAuthInviteErrorMessage } from '~/lib/oauth-invite-error'

const { context = 'signin' } = defineProps({
  context: {
    type: String,
    default: 'signin'
  }
})

const emit = defineEmits(['twoFactorRequired'])

// On the sign-in page the login form shows the page's one 2FA modal: One Tap hands it the
// challenge, with the step to take once it is verified. On the sign-up page One Tap shows its own.
const ownsTwoFactorModal = computed(() => context !== 'signin')

// Use a global state to track script loading status
const scriptLoaded = useState('google-one-tap-script-loaded', () => false)

const { data: user } = useAuth().user()
const { isAuthenticated } = useIsAuthenticated()
const { publicCopy, publicLocale, publicRequestOptions } = usePublicSite()
const { widgetCallback } = useOAuth()
const widgetCallbackMutation = widgetCallback()
const oneTapInitialized = ref(false)
let disposed = false
let credentialVersion = 0
const googleClientId = computed(() => useFeatureFlag('services.google.client_id'))
const authFlow = useAuthFlow(publicCopy)
const { showTwoFactorModal, pendingAuthToken, handleTwoFactorVerified, handleTwoFactorCancel: handleTwoFactorCancelFromFlow, handleTwoFactorError } = authFlow
const router = useRouter()
const consumeIntendedUrl = useIntendedUrl()

// Only show One Tap if Google auth is enabled and user is not authenticated
const shouldShowOneTap = computed(() => {
  return !user.value && !isAuthenticated.value &&
         useFeatureFlag('services.google.auth') && 
         !useFeatureFlag('self_hosted') &&
         googleClientId.value &&
         scriptLoaded.value
})

const loadGoogleScript = () => {
  if (!googleClientId.value || scriptLoaded.value) {
    if (scriptLoaded.value) {
      initializeOneTap()
    }
    return
  }

  // Use a global promise to ensure the script is only loaded once
  if (!window._googleOneTapLoadPromise) {
    window._googleOneTapLoadPromise = new Promise((resolve, reject) => {
      // Double-check if script was added by another instance
      const existingScript = document.getElementById('google-one-tap-script')
      if (existingScript && window.google?.accounts?.id) {
        return resolve()
      }

      const script = document.createElement('script')
      script.src = 'https://accounts.google.com/gsi/client'
      script.id = 'google-one-tap-script'
      script.async = true
      script.defer = true
      document.head.appendChild(script)
      
      script.onload = () => resolve()
      script.onerror = () => reject(new Error('Failed to load Google One Tap script'))
    })
  }
  
  window._googleOneTapLoadPromise.then(() => {
    if (window.google?.accounts?.id) {
      scriptLoaded.value = true
      initializeOneTap()
    } else {
      console.error('Google One Tap script loaded but API not available.')
    }
  }).catch((error) => {
    console.error(error)
  })
}

const initializeOneTap = () => {
  if (disposed || !window.google?.accounts?.id || !shouldShowOneTap.value || oneTapInitialized.value) return

  oneTapInitialized.value = true

  try {
    window.google.accounts.id.initialize({
      client_id: googleClientId.value,
      callback: handleCredentialResponse,
      cancel_on_tap_outside: false,
      use_fedcm_for_prompt: false, // Temporarily disabled for testing
      auto_select: false,
      ux_mode: 'popup'
    })

    // Show the One Tap prompt - FedCM compliant (no status checking)
    window.google.accounts.id.prompt()
  } catch (error) {
    console.error('Google One Tap initialization failed:', error)
    
    // Reset the flag so we can try again later
    oneTapInitialized.value = false
  }
}

const handleTwoFactorCancel = () => {
  // User cancelled 2FA, close the modal
  handleTwoFactorCancelFromFlow()
  // No redirect needed as they're still on the same page
}

const handleTwoFactorVerifiedAndRedirect = async (tokenData, challengeToken) => {
  if (challengeToken !== pendingAuthToken.value) return
  await handleTwoFactorVerified(tokenData)
  finishSignIn(tokenData.new_user)
}

const finishSignIn = (newUser) => {
  router.push(consumeIntendedUrl() || { name: newUser ? 'forms-create' : 'home' })
  if (newUser) {
    useAlert().success(publicCopy('oauthGoogleAccountCreated'))
    useAlert().success(publicCopy('timeToCreateYourFirstForm'))
  } else {
    useAlert().success(publicCopy('successfullyLoggedIn'))
  }
}

const handleAuthenticationResponse = async (response) => {
  try {
    // Handle authentication flow (user was not logged in)
    // handleAuthSuccess will check for requires_2fa and show modal if needed
    await authFlow.handleAuthSuccess(response, 'google_one_tap', response.new_user)
    
    // If 2FA modal is shown, don't redirect yet (handled in handleTwoFactorVerifiedAndRedirect)
    if (showTwoFactorModal.value) {
      const challengeToken = response.pending_auth_token
      if (!ownsTwoFactorModal.value && response.requires_2fa && challengeToken && challengeToken === pendingAuthToken.value) {
        emit('twoFactorRequired', {
          challengeToken,
          onVerified: (tokenData) => finishSignIn(tokenData.new_user),
        })
      }
      return
    }
    
    // Only proceed with redirect if we have a token (2FA not required)
    if (!response.token) {
      return
    }
    
    finishSignIn(response.new_user)
  } catch (error) {
    console.error('Google One Tap auth flow error:', error)
    useAlert().error(publicCopy('signInFailedPleaseTryAgain'))
  }
}

// A new challenge or session supersedes the widget request, even before the profile loads.
watch([pendingAuthToken, isAuthenticated], () => { credentialVersion++ }, { flush: 'sync' })

const handleCredentialResponse = (response) => {
  if (disposed || pendingAuthToken.value || user.value || isAuthenticated.value) return
  if (!response.credential) {
    console.error('Google One Tap: No credential in response')
    useAlert().error(publicCopy('signInFailedPleaseTryAgain'))
    return
  }

  // Get invite token from URL params if present
  const route = useRoute()
  const inviteToken = route.query.invite_token

  // Prepare request data with UTM data
  const { $utm } = useNuxtApp()
  const requestData = { 
    credential: response.credential,
    intent: 'auth',
    utm_data: $utm.value
  }

  // Add invite token if present
  if (inviteToken) {
    requestData.invite_token = inviteToken
  }

  const version = ++credentialVersion
  const isCurrent = () => !disposed && !user.value && version === credentialVersion

  // Send JWT to backend widget callback
  widgetCallbackMutation.mutateAsync({
    service: 'google_one_tap',
    data: requestData,
    requestOptions: publicRequestOptions(),
  }).then((response) => {
    if (!isCurrent()) return
    if (response.token || (response.requires_2fa && response.pending_auth_token)) {
      // Authentication flow - user was not logged in
      // handleAuthSuccess will check for requires_2fa and show modal if needed
      handleAuthenticationResponse(response)
    } else {
      useAlert().error(publicCopy('signInFailedPleaseTryAgain'))
    }
  }).catch((error) => {
    if (!isCurrent()) return
    // Handle 422 responses that indicate 2FA is required (not validation errors)
    const twoFactorResponse = handleTwoFactorError(error)
    if (twoFactorResponse) {
      handleAuthenticationResponse(twoFactorResponse)
    } else {
      console.error('Google One Tap authentication error:', error)
      useAlert().error(getOAuthInviteErrorMessage(error)
        || (publicLocale.value === 'en' && error.response?._data?.message)
        || publicCopy('signInFailedPleaseTryAgain'))
    }
  })
}

// Initialize when component is mounted
onMounted(() => {
  if (import.meta.client) {
    loadGoogleScript()
  }
})

// Watch for changes in shouldShowOneTap to re-initialize
watch(shouldShowOneTap, (newVal) => {
  if (newVal && scriptLoaded.value) {
    nextTick(() => {
      initializeOneTap()
    })
  }
})

// Watch for user changes to reset One Tap
watch(user, (newUser) => {
  if (newUser) {
    // User logged in, reset One Tap flag
    oneTapInitialized.value = false
  }
})

// Cleanup on unmount
onBeforeUnmount(() => {
  disposed = true
  if (window.google?.accounts?.id) {
    window.google.accounts.id.cancel()
  }
  oneTapInitialized.value = false
})
</script>
