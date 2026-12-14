export function usePublicAuthLocale() {
  const authLocale = ref(null)
  const { loadLocaleMessages } = useI18n()
  const site = usePublicSite(authLocale)
  useHead({ htmlAttrs: { lang: site.publicLanguage } })

  const restoreLocale = async (locale) => {
    if (!locale) return

    await loadLocaleMessages(locale)
      .then(() => { authLocale.value = locale })
      .catch(() => {})
  }

  return { ...site, authLocale, restoreLocale }
}
