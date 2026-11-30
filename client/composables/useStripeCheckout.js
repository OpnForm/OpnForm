import { billingApi } from '~/api'

export function useStripeCheckout() {
  const router = useRouter()
  const { publicCopy, publicLanguage, publicLocale, publicPath, publicRequestOptions } = usePublicSite()
  const route = useRoute()
  const { isAuthenticated } = useIsAuthenticated()
  const { userIsSubscribed } = useBillingUpsell()
  const { invalidateUser } = useAuth()
  const { invalidateAll: invalidateWorkspaces } = useWorkspaces()

  const loadingPlan = ref(null)

  const isLoading = computed(() => loadingPlan.value !== null)

  const isPlanLoading = (plan) => loadingPlan.value === plan

  const startCheckout = async (plan, options = {}) => {
    const {
      yearly = true,
      currency = 'usd',
      closeModal = null,
      redirectToRegister = true,
      trialDuration = route.query.trial_duration ?? null,
      bypassBeforeUnload = true,
    } = options

    if (!plan) {
      throw new Error('Missing plan for checkout')
    }

    if (!isAuthenticated.value) {
      if (typeof closeModal === 'function') {
        closeModal()
      }

      if (redirectToRegister) {
        await router.push(publicPath({ name: 'register' }))
      }
      return null
    }

    if (userIsSubscribed.value) {
      return changePlan(plan, { yearly, closeModal })
    }

    loadingPlan.value = plan
    const previousBeforeUnload = import.meta.client ? window.onbeforeunload : null

    try {
      const requestOptions = publicRequestOptions()
      const params = { currency, ...(requestOptions && { return_locale: publicLanguage.value }) }
      if (trialDuration) {
        params.trial_duration = trialDuration
        useAmplitude().logEvent('extended_trial_used', { duration: trialDuration })
      }

      const subscription = yearly ? 'yearly' : 'monthly'
      const { checkout_url } = await billingApi.getCheckoutUrl(
        plan,
        subscription,
        'with-trial',
        { ...requestOptions, params },
      )

      if (!checkout_url) {
        throw new Error('No checkout URL returned')
      }

      if (import.meta.client && bypassBeforeUnload) {
        window.onbeforeunload = null
      }

      window.location.href = checkout_url
      return checkout_url
    } catch (error) {
      if (import.meta.client && bypassBeforeUnload) {
        window.onbeforeunload = previousBeforeUnload
      }

      loadingPlan.value = null
      const message = publicLocale.value === 'en' && error.response?._data?.message
      useAlert().error(message || publicCopy('billingCheckoutFailed'))
      throw error
    }
  }

  const changePlan = async (plan, { yearly = true, closeModal = null } = {}) => {
    loadingPlan.value = plan

    try {
      const { message } = await billingApi.changePlan({
        plan,
        interval: yearly ? 'yearly' : 'monthly',
      }, publicRequestOptions())

      useAlert().success((publicLocale.value === 'en' && message) || publicCopy('billingPlanChanged'))
      invalidateUser()
      invalidateWorkspaces()

      if (typeof closeModal === 'function') {
        closeModal()
      }
    } catch (error) {
      const message = publicLocale.value === 'en' && error.response?._data?.message
      useAlert().error(message || publicCopy('billingPlanChangeFailed'))
      throw error
    } finally {
      loadingPlan.value = null
    }
  }

  return {
    loadingPlan: readonly(loadingPlan),
    isLoading,
    isPlanLoading,
    startCheckout,
  }
}
