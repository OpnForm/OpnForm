import { getSelfHostedPublicRedirect } from '~/lib/self-hosted-public.js'
import { hasPublicSiteTranslation, getPublicLocalePrefix, unlocalizedPublicPath } from '~/lib/public-site-routes.js'

export default defineNuxtRouteMiddleware((to) => {
  if (!useFeatureFlag('self_hosted') || useFeatureFlag('setup_required', false)) return

  const config = useRuntimeConfig().public
  const redirect = getSelfHostedPublicRedirect(to.path, {
    privacyPolicyUrl: config.selfHostedPrivacyPolicyUrl,
    termsUrl: config.selfHostedTermsUrl,
    rootRedirectUrl: config.rootRedirectUrl,
  })

  if (redirect) {
    return navigateTo(redirect, { external: redirect !== '/', redirectCode: 302 })
  }
  const prefix = getPublicLocalePrefix(to.path)
  if (prefix && hasPublicSiteTranslation(to.path, prefix)) {
    return navigateTo({ path: unlocalizedPublicPath(to.path), query: to.query, hash: to.hash })
  }
})
