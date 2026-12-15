import { defaultPublicLocale, getPublicLocalePrefix, localizedPublicPath } from '~/lib/public-site-routes.js'

export default defineNuxtRouteMiddleware((to) => {
  const locale = getPublicLocalePrefix(to.path) ?? defaultPublicLocale
  const path = localizedPublicPath('/self-hosted-form-builder/license', locale)
  return navigateTo({ path, query: to.query, hash: to.hash }, { redirectCode: 301, replace: true })
})
