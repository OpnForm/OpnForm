export default defineEventHandler(async (event) => {
  const flags = await $fetch('/api/feature-flags')
  const brand = flags.self_hosted && flags.branding
  const src = brand?.favicon_url
  if (!src) throw createError({ statusCode: 404 })

  setHeader(event, 'content-type', 'application/manifest+json')
  setHeader(event, 'cache-control', 'no-store')
  return {
    id: '/',
    name: brand.name || 'OpnForm',
    short_name: brand.name || 'OpnForm',
    start_url: '/',
    display: 'standalone',
    icons: [{ src, sizes: '512x512', type: 'image/png' }],
  }
})
