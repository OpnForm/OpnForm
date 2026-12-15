import { readFile } from 'node:fs/promises'

export default defineEventHandler(async (event) => {
  setResponseHeader(event, 'Cache-Control', 'no-store')
  return { revision: await readFile('/app-revision', 'utf8') }
})
