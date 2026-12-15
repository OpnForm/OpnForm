import opnformConfig from '~/opnform.config.js'
const pageIds = {
  terms: '246420da-2834-480c-a040-47b0c5a00929',
  privacy: '9c97349c-eda7-455a-ab9b-341d1ff70f79',
}

const loadLegalDocument = defineCachedFunction(async (key) => {
  const pageId = pageIds[key]
  const records = await $fetch(`${opnformConfig.notion.worker}/page/${pageId.replaceAll('-', '')}`, { timeout: 5000 })
  const root = records?.[pageId]?.value
  if (!(root?.value ?? root)?.content?.length) throw createError({ statusCode: 502, statusMessage: 'Legal document unavailable' })
  return { records }
}, { name: 'public-legal-document', maxAge: 300, swr: false })

export default defineEventHandler((event) => {
  const key = getRouterParam(event, 'key')
  if (!Object.hasOwn(pageIds, key)) throw createError({ statusCode: 404 })
  setHeader(event, 'Cache-Control', 'no-store')
  return loadLegalDocument(key)
})
