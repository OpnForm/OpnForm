import { oidcApi } from "~/api"
import { defaultPublicLocale, getPublicLocale, localizedPublicPath } from '~/lib/public-site-routes'

export const useOidcLinking = ({ publicCopy, publicLocale, publicRequestOptions } = {}) => {
  const router = useRouter()
  const route = useRoute()
  const alert = useAlert()

  const linkToken = computed(() => {
    const token = route.query.oidc_link_token
    if (Array.isArray(token)) {
      return token[0]
    }
    return token || null
  })

  const startLink = (token, locale) => {
    if (!token) {
      return
    }

    router.push({
      path: localizedPublicPath('/login', getPublicLocale(locale)?.code ?? defaultPublicLocale),
      query: { oidc_link_token: token },
    })
  }

  const clearLinkToken = () => {
    if (!linkToken.value) {
      return
    }

    const nextQuery = { ...route.query }
    delete nextQuery.oidc_link_token
    router.replace({ query: nextQuery })
  }

  const completeLinkIfNeeded = () => {
    if (!linkToken.value) {
      return Promise.resolve(true)
    }

    return oidcApi.link(linkToken.value, publicRequestOptions?.())
      .then(() => {
        alert.success(publicCopy?.('oidcLinkSucceeded') ?? 'Your SSO account has been linked.')
        return true
      })
      .catch((error) => {
        const apiMessage = publicLocale?.value && publicLocale.value !== 'en' ? null : error.response?._data?.message
        const messageKey = error.response?._data?.error === 'oidc_domain_verification_required'
          ? 'oidcDomainVerificationRequired'
          : 'oidcLinkFailed'
        const errorMessage = apiMessage || publicCopy?.(messageKey) || 'Failed to link your SSO account.'
        alert.error(errorMessage)
        return false
      })
      .finally(() => {
        clearLinkToken()
      })
  }

  return {
    linkToken,
    startLink,
    clearLinkToken,
    completeLinkIfNeeded,
  }
}
