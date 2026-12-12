// Only for public, read-only installation configuration inside the Nitro cache.
export function fetchInstallationConfig(path) {
  const config = useRuntimeConfig()
  const options = {
    baseURL: config.privateApiBase || config.public.apiBase,
    retry: 0,
    headers: {
      accept: 'application/json',
      ...(config.apiSecret && { 'x-api-secret': config.apiSecret })
    }
  }

  return $fetch(path, options).catch((error) => {
    // A replacement API process may not be listening yet. Never replay an
    // HTTP response (including 429 and 5xx) or retry through a different host.
    if (!config.privateApiBase || error.response || error.cause?.cause?.code !== 'ECONNREFUSED') {
      throw error
    }

    return new Promise(resolve => setTimeout(resolve, 3000))
      .then(() => $fetch(path, { ...options, signal: AbortSignal.timeout(1250) }))
  })
}
