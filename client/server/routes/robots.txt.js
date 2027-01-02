import { withSiteUrl } from '#site-config/server'

export default defineEventHandler((event) => {
  assertMethod(event, 'GET', true)
  const sitemap = withSiteUrl(event, '/sitemap.xml', { withBase: true })
  setResponseHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return `User-agent: *\nDisallow:\n\nSitemap: ${sitemap}\n`
})
