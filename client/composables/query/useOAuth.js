import { useEventListener } from '@vueuse/core'
import { useQueryClient, useQuery, useMutation } from '@tanstack/vue-query'
import { oauthApi } from '~/api/oauth'
import { getOAuthInviteErrorMessage } from '~/lib/oauth-invite-error'
import { rememberOAuthState } from '~/lib/oauthState'
import { defaultPublicLocale, getPublicLocalePrefix } from '~/lib/public-site-routes'
import { WindowMessageTypes, useWindowMessage } from '~/composables/useWindowMessage'

export function useOAuth({ publicCopy, publicRequestOptions, onPopupCancel } = {}) {
  const queryClient = useQueryClient()
  const alert = useAlert()

  // Constants
  const googleDrivePermissionFileScope = 'https://www.googleapis.com/auth/drive.file'
  const googleFormsPermissionScope = 'https://www.googleapis.com/auth/forms.body.readonly'
  
  // Service definitions
  const services = computed(() => {
    return [
      {
        name: 'google',
        title: 'Google',
        icon: 'mdi:google',
        enabled: useFeatureFlag('services.google.auth', false),
        auth_type: 'redirect'
      },
      {
        name: 'stripe',
        title: 'Stripe',
        icon: 'cib:stripe',
        enabled: useFeatureFlag('billing.stripe_publishable_key', false),
        auth_type: 'redirect'
      },
      {
        name: 'telegram',
        title: 'Telegram',
        icon: 'mdi:telegram',
        enabled: useFeatureFlag('services.telegram.bot_id', false),
        auth_type: 'widget',
        widget_file: 'TelegramWidget'
      }
    ]
  })

  // Utility to get service configuration
  const getService = (service) => {
    return services.value.find((item) => item.name === service)
  }

  // Enhanced error handling for OAuth operations
  const handleOAuthError = (error) => {
    const message = error.response?.data?.message || error.data?.message
    alert.error(message ?? "An error occurred while connecting an account")
  }

  // Cancellation is specific to the popup opened by this instance. Never
  // broadcast it as a successful connection to other tabs or integrations.
  let activePopup = null
  if (onPopupCancel) {
    useEventListener('message', (event) => {
      if (!activePopup || event.source !== activePopup || event.origin !== window.location.origin) return
      if (event.data !== WindowMessageTypes.OAUTH_PROVIDER_CANCELLED) return
      activePopup = null
      onPopupCancel()
    })
  }

  // Popup utilities
  const popupFeatures = 'width=600,height=700,left=100,top=100,resizable=yes,scrollbars=yes'

  const preOpenPopupIfNeeded = (shouldOpenInNewTab, service, copy) => {
    if (!shouldOpenInNewTab) return null
    const popupWindow = window.open('', 'oauth_popup_' + service, popupFeatures)
    if (!popupWindow) {
      alert.error(copy?.('oauthPopupBlocked') ?? 'Popup was blocked. Please allow popups and try again.')
      return null
    }
    try { popupWindow.document.title = copy?.('oauthConnecting') ?? 'Connecting…' } catch { /* ignore */ }
    return popupWindow
  }

  const navigatePopupOrFallback = (popupWindow, targetUrl, service, copy) => {
    if (popupWindow && !popupWindow.closed) {
      try { popupWindow.location.replace(targetUrl) } catch { popupWindow.location.href = targetUrl }
      return popupWindow
    }
    const fallbackPopup = window.open(targetUrl, 'oauth_popup_' + service, popupFeatures)
    if (!fallbackPopup) {
      alert.error(copy?.('oauthPopupBlocked') ?? 'Popup was blocked. Please allow popups and try again.')
      return null
    }
    return fallbackPopup
  }

  const safelyClosePopup = (popupWindow) => {
    if (popupWindow && !popupWindow.closed) {
      try { popupWindow.close() } catch { /* ignore */ }
    }
  }

  // Queries
  const providers = (options = {}) => {
    const { requestOptions = {}, ...queryOptions } = options

    return useQuery({
      queryKey: ['oauth', 'providers'],
      queryFn: () => oauthApi.list(requestOptions),
      onSuccess: (data) => {
        data?.forEach(provider => {
          queryClient.setQueryData(['oauth', 'providers', provider.id], provider)
        })
      },
      ...queryOptions
    })
  }

  const provider = (providerId, options = {}) => {
    return useQuery({
      queryKey: ['oauth', 'providers', providerId],
      queryFn: () => {
        // Since there's no individual get endpoint, we get from the cached list
        const cachedProviders = queryClient.getQueryData(['oauth', 'providers'])
        return cachedProviders?.find(p => p.id === providerId) || null
      },
      enabled: !!providerId,
      ...options
    })
  }

  // Enhanced connect method with redirect/newtab/autoClose support
  const connect = (service, redirect = false, newtab = false, autoClose = false, additionalData = {}) => {
    const serviceConfig = getService(service)
    
    if (serviceConfig && serviceConfig.auth_type && serviceConfig.auth_type !== 'redirect') {
      return Promise.resolve()
    }

    const intention = redirect ? new URL(window.location.href).pathname : undefined
    // If opening in new tab, open synchronously to avoid popup blockers
    const popupWindow = preOpenPopupIfNeeded(newtab, service)
    
    return oauthApi.connect(service, {
      ...(intention && { intention }),
      autoClose: autoClose,
      intent: additionalData.intent ?? 'integration'
    })
      .then((data) => {
        rememberOAuthState(service, data.state, { returnPath: service === 'google' ? intention : undefined })
        if (newtab) {
          activePopup = navigatePopupOrFallback(popupWindow, data.url, service)
          if (!activePopup) onPopupCancel?.()
        } else {
          window.location.href = data.url
        }
      })
      .catch((error) => {
        // If we opened a window but failed to get URL, close the placeholder to avoid dangling blank window
        safelyClosePopup(popupWindow)
        if (newtab) onPopupCancel?.()
        handleOAuthError(error)
      })
  }

  // Guest connect method
  const guestConnect = (service, redirect = false, additionalData = {}) => {
    const intention = new URL(window.location.href).pathname
    const { $utm } = useNuxtApp()
    const locale = getPublicLocalePrefix(intention) ?? defaultPublicLocale

    // Open synchronously to avoid popup blockers
    const popupWindow = preOpenPopupIfNeeded(true, service, publicCopy)

    return oauthApi.redirect(service, {
      ...redirect ? { intention } : {},
      ...additionalData,
      utm_data: $utm.value
    }, publicRequestOptions?.())
      .then((data) => {
        rememberOAuthState(service, data.state, { locale })
        navigatePopupOrFallback(popupWindow, data.url, service, publicCopy)
      })
      .catch((error) => {
        safelyClosePopup(popupWindow)
        const inviteMessage = getOAuthInviteErrorMessage(error)
        if (inviteMessage) {
          alert.error(inviteMessage)
        } else if (locale !== defaultPublicLocale && publicCopy) {
          alert.error(publicCopy('signInFailedPleaseTryAgain'))
        } else {
          handleOAuthError(error)
        }
      })
  }

  // Mutation for connect (programmatic)
  const connectMutation = (options = {}) => {
    return useMutation({
      mutationFn: ({ service, data }) => oauthApi.connect(service, data),
      onSuccess: (newProvider) => {
      // Add to providers list
      queryClient.setQueryData(['oauth', 'providers'], (old) => {
        if (!old) return [newProvider]
        if (!Array.isArray(old)) return [newProvider]
        // Update if exists, add if new
        const existingIndex = old.findIndex(p => p.service === newProvider.service)
        if (existingIndex >= 0) {
          const updated = [...old]
          updated[existingIndex] = newProvider
          return updated
        }
        return [...old, newProvider]
      })
      // Cache individual provider
      queryClient.setQueryData(['oauth', 'providers', newProvider.id], newProvider)
      },
      ...options
    })
  }

  const callback = (options = {}) => {
    return useMutation({
      mutationFn: ({ service, data }) => oauthApi.callback(service, data),
      onSuccess: (updatedProvider) => {
      // Update provider in cache
      queryClient.setQueryData(['oauth', 'providers', updatedProvider.id], updatedProvider)
      
      // Update providers list
      queryClient.setQueryData(['oauth', 'providers'], (old) => {
        if (!old) return [updatedProvider]
        if (!Array.isArray(old)) return old
        return old.map(provider =>
          provider.id === updatedProvider.id ? { ...provider, ...updatedProvider } : provider
        )
      })
      },
      ...options
    })
  }

  const widgetCallback = (options = {}) => {
    return useMutation({
      mutationFn: ({ service, data, requestOptions }) => oauthApi.widgetCallback(service, data, requestOptions),
      onSuccess: (response) => {
       if (response.provider) {
          const updatedProvider = response.provider
          // Update provider in cache
          queryClient.setQueryData(['oauth', 'providers', updatedProvider.id], updatedProvider)
          
          // Update providers list
          queryClient.setQueryData(['oauth', 'providers'], (old) => {
            if (!old) return [updatedProvider]
            if (!Array.isArray(old)) return old
            const existingIndex = old.findIndex(provider => provider.id === updatedProvider.id)
            if (existingIndex >= 0) {
              // Update existing
              const updated = [...old]
              updated[existingIndex] = { ...old[existingIndex], ...updatedProvider }
              return updated
            }
            // Add as new if not found
            return [...old, updatedProvider]
          })
        }
      },
      ...options
    })
  }

  const remove = (options = {}) => {
    return useMutation({
      mutationFn: (providerId) => oauthApi.delete(providerId),
      onSuccess: (_, deletedProviderId) => {
      // Remove from individual cache
      queryClient.removeQueries({ queryKey: ['oauth', 'providers', deletedProviderId] } )
      
      // Remove from providers list
      queryClient.setQueryData(['oauth', 'providers'], (old) => {
        if (!Array.isArray(old)) return old
        return old.filter(provider => provider.id !== deletedProviderId)
      })
      },
      ...options
    })
  }

  const redirect = (options = {}) => {
    return useMutation({
      mutationFn: ({ provider, data }) => oauthApi.redirect(provider, data),
      // This mutation typically redirects to OAuth provider, so no cache update needed
      ...options
    })
  }

  // Window message integration for cache invalidation
  onMounted(() => {
    // Listen for OAuth provider connections to invalidate cache
    const windowMessage = useWindowMessage(WindowMessageTypes.OAUTH_PROVIDER_CONNECTED)
    
    windowMessage.listen((_event) => {
      activePopup = null
      // Invalidate providers cache when OAuth connection completes
      invalidateProviders()
    }, {
      useMessageChannel: false,
      acknowledge: false
    })
  })

  // Utility functions
  const invalidateProviders = () => {
    queryClient.invalidateQueries({ queryKey: ['oauth', 'providers'] })
  }

  const invalidateProvider = (providerId) => {
    queryClient.invalidateQueries({ queryKey: ['oauth', 'providers', providerId] })
  }

  const getProviderByService = (service) => {
    const providers = queryClient.getQueryData(['oauth', 'providers'])
    return providers?.find(p => p.service === service) || null
  }

  // Fetch providers method (wrapper for the query)
  const fetchOAuthProviders = () => {
    return queryClient.fetchQuery({
      queryKey: ['oauth', 'providers'],
      queryFn: () => oauthApi.list()
    })
  }

  return {
    // Constants
    googleDrivePermissionFileScope,
    googleFormsPermissionScope,
    
    // Service definitions
    services,
    getService,
    
    // Queries
    providers,
    provider,
    
    // Enhanced connect methods
    connect,
    guestConnect,
    fetchOAuthProviders,
    
    // Mutations
    connectMutation,
    callback,
    widgetCallback,
    remove,
    redirect,
    
    // Utilities
    invalidateProviders,
    invalidateProvider,
    getProviderByService
  }
}
