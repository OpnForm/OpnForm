export const numericFieldSetting = (value, fallback) => {
  const numeric = typeof value === 'string' && /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())
    ? Number(value)
    : value
  return Number.isFinite(numeric) ? numeric : fallback
}
