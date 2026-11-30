const loadTemplateUrls = defineCachedFunction(() => {
  const config = useRuntimeConfig()
  return $fetch('/sitemap-urls', {
    baseURL: config.privateApiBase || config.public.apiBase,
    timeout: 5000,
  })
}, { name: 'sitemap-template-urls', maxAge: 7200, swr: true })

export default defineEventHandler(() => loadTemplateUrls())
