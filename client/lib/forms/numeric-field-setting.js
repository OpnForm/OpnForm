export const numericFieldSetting = (value, fallback) => {
  const numeric = typeof value === 'string' && /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())
    ? Number(value)
    : value
  return Number.isFinite(numeric) ? numeric : fallback
}

export const normalizeSliderValue = (field, value) => {
  const min = numericFieldSetting(field.slider_min_value, 0)
  const max = numericFieldSetting(field.slider_max_value, 50)
  const step = numericFieldSetting(field.slider_step_value, 5)
  const clamped = Math.max(min, Math.min(max, value))
  if (step <= 0) return clamped

  const lastStep = Math.floor((max - min) / step + 1e-8)
  const nearestStep = Math.round((clamped - min) / step)
  return min + Math.max(0, Math.min(lastStep, nearestStep)) * step
}
