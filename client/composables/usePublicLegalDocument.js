import { normalizeNotionRecordMap } from '~/lib/notion-record-map'

export async function usePublicLegalDocument(key) {
  useResponseHeader('Cache-Control').value = 'no-store'
  const { data, pending: loading } = await useFetch(`/api/legal-documents/${key}`)

  return {
    blocks: computed(() => normalizeNotionRecordMap(data.value?.records)),
    loading,
  }
}
