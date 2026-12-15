import { defaultPublicLocale, getPublicLocale, getPublicLocalePrefix, localizedPublicPath } from '~/lib/public-site-routes'

export default defineNuxtRouteMiddleware((to) => {
  const { isAuthenticated } = useIsAuthenticated()

  if (!isAuthenticated.value) {
    const importLocale = to.path === '/forms/create' && to.query.import === 'google_forms' && !useFeatureFlag('self_hosted')
      ? getPublicLocale(to.query.login_locale)?.code
      : undefined
    useCookie("intended_url").value = importLocale
      ? useRouter().resolve({ path: to.path, query: { ...to.query, login_locale: undefined }, hash: to.hash }).fullPath
      : to.fullPath
    const locale = importLocale ?? getPublicLocalePrefix(to.path) ?? defaultPublicLocale
    return navigateTo(localizedPublicPath('/login', locale))
  }
})
