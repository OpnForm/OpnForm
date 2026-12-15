import { defaultPublicLocale, getPublicLocale, getPublicLocalePrefix, hasPublicSiteTranslation } from '~/lib/public-site-routes'

export function usePublicSite(localeOverride) {
  const route = useRoute()
  const router = useRouter()
  const localePath = useLocalePath()
  const { t, te } = useI18n()
  const flags = useState('featureFlags', () => ({}))
  const routeLocale = computed(() => flags.value.self_hosted ? null : getPublicLocalePrefix(route.path))
  const override = computed(() => flags.value.self_hosted ? null : getPublicLocale(toValue(localeOverride)))
  const publicLocale = computed(() => override.value?.code ?? routeLocale.value ?? defaultPublicLocale)
  const publicLanguage = computed(() => getPublicLocale(publicLocale.value).language)
  const publicFormatLocale = computed(() => getPublicLocale(publicLocale.value).format)
  const usdFormatter = computed(() => new Intl.NumberFormat(publicFormatLocale.value, {
    style: 'currency',
    currency: 'USD',
    maximumFractionDigits: 0,
  }))
  const formatPublicUsd = amount => usdFormatter.value.format(amount)

  function publicPath(target) {
    const path = localePath(target, publicLocale.value)
    const prefix = getPublicLocalePrefix(path)
    if (!path || (prefix && !hasPublicSiteTranslation(path, prefix))) {
      return localePath(target, defaultPublicLocale) || router.resolve(target).fullPath
    }
    return path
  }

  function publicFormImportPath(source, authenticated) {
    const requiresLogin = !authenticated && source === 'google_forms'
    return publicPath({
      name: authenticated || requiresLogin ? 'forms-create' : 'forms-create-guest',
      query: {
        import: source,
        ...(requiresLogin && publicLocale.value !== defaultPublicLocale && { login_locale: publicLocale.value }),
      },
    })
  }

  function publicCopy(key, values = {}) {
    const message = `publicSite.${key}`
    const locale = te(message, publicLocale.value) ? publicLocale.value : defaultPublicLocale
    return t(message, values, { locale })
  }

  const hasPublicCopy = key => te(`publicSite.${key}`, publicLocale.value)

  const publicRequestOptions = () => {
    if (override.value || (typeof route.path === 'string' && hasPublicSiteTranslation(route.path, publicLocale.value))) {
      return { headers: { 'Accept-Language': publicLanguage.value } }
    }
  }

  return { publicLocale, publicLanguage, publicFormatLocale, formatPublicUsd, publicPath, publicFormImportPath, publicCopy, hasPublicCopy, publicRequestOptions }
}
