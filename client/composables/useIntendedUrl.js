export function useIntendedUrl() {
  const cookie = useCookie('intended_url')

  return function consumeIntendedUrl() {
    const target = cookie.value
    if (target) cookie.value = null
    return typeof target === 'string' && /^\/(?![/\\])[^\\\r\n]*$/.test(target) ? target : null
  }
}
