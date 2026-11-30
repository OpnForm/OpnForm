export function normalizeNotionRecordMap(recordMap) {
  if (!recordMap || typeof recordMap !== 'object') return recordMap

  return Object.fromEntries(
    Object.entries(recordMap).map(([id, record]) => {
      if (record?.value?.value) {
        return [id, { ...record, value: record.value.value, role: record.value.role ?? record.role }]
      }
      return [id, record]
    }),
  )
}
