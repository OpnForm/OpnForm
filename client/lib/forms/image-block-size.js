// Keep in-flight loads out of the serialised form. Only newly selected images
// need measuring, and only the editor that still owns the block should wait.
const measurements = new WeakMap()

export function measureImageBlock(field, url) {
  delete field.image_block_size
  measurements.delete(field)
  if (!url) return

  const image = new Image()
  const ready = new Promise((resolve) => {
    image.onload = image.onerror = () => {
      if (measurements.get(field) === ready) {
        measurements.delete(field)
        if (field.image_block === url && image.naturalWidth && image.naturalHeight) {
          field.image_block_size = { width: image.naturalWidth, height: image.naturalHeight }
        }
      }
      resolve()
    }
  })
  measurements.set(field, ready)
  image.src = url
}

export function pendingImageSizes(fields) {
  if (!Array.isArray(fields)) return null
  const pending = fields.map(field => measurements.get(field)).filter(Boolean)
  if (!pending.length) return null

  // A slow or unreachable external image must not prevent saving the form.
  let timer
  const timeout = new Promise(resolve => { timer = setTimeout(resolve, 2000) })
  return Promise.race([Promise.all(pending), timeout]).finally(() => clearTimeout(timer))
}
