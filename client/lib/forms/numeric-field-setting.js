export const numericFieldSetting = (value, fallback) => {
  const numeric = typeof value === 'string' && /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())
    ? Number(value)
    : value
  return Number.isFinite(numeric) ? numeric : fallback
}

export const sliderFieldSettings = (field) => {
  const min = numericFieldSetting(field.slider_min_value, 0)
  const max = Math.max(min, numericFieldSetting(field.slider_max_value, 50))
  const step = numericFieldSetting(field.slider_step_value, 5)
  return { min, max, step: step > 0 ? step : 1 }
}

export const normalizeSliderValue = (field, value) => {
  const { min, max, step } = sliderFieldSettings(field)
  const clamped = Math.max(min, Math.min(max, value))
  const lastStep = Math.floor((max - min) / step + 1e-8)
  const nearestStep = Math.round((clamped - min) / step)
  return min + Math.min(lastStep, nearestStep) * step
}
