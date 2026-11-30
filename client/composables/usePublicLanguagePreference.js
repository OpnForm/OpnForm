const storageKey = 'opnform:public-language'

export function usePublicLanguagePreference() {
  const preferredLanguage = useState('public-language-preference', () => '')

  onMounted(() => {
    try {
      preferredLanguage.value = localStorage.getItem(storageKey) ?? preferredLanguage.value
    } catch {
      // Keep the in-memory choice when storage is unavailable.
    }
  })

  function rememberLanguage(code, event) {
    if (event && (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) return
    preferredLanguage.value = code
    try {
      localStorage.setItem(storageKey, code)
    } catch {
      // The preference still applies while navigating this session.
    }
  }

  return { preferredLanguage, rememberLanguage }
}
