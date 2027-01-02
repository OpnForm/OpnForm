import { formsApi } from '~/api'
import { storeFile } from '~/lib/file-uploads.js'

function appIcon(image) {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 512
  const scale = 512 / Math.max(image.naturalWidth, image.naturalHeight)
  const width = image.naturalWidth * scale
  const height = image.naturalHeight * scale
  canvas.getContext('2d').drawImage(image, (512 - width) / 2, (512 - height) / 2, width, height)
  return new Promise((resolve, reject) => {
    canvas.toBlob(blob => blob ? resolve(new File([blob], 'favicon.png', { type: 'image/png' })) : reject(new Error('Invalid image')))
  })
}

export function uploadBrandingImage(file, key) {
  const image = new Image()
  image.src = URL.createObjectURL(file)
  const favicon = key === 'favicon_url'
  return image.decode()
    .then(() => favicon ? appIcon(image) : file)
    .finally(() => URL.revokeObjectURL(image.src))
    .then(asset => storeFile(asset))
    .then(({ uuid, extension }) => formsApi.assets.upload({ url: `${favicon ? 'favicon' : 'logo'}_${uuid}.${extension}` }))
    .then(result => result.url)
}
