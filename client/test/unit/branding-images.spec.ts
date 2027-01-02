import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { formsApi } from '~/api'
import { uploadBrandingImage } from '../../lib/branding-images.js'
import { storeFile } from '~/lib/file-uploads.js'

vi.mock('~/api', () => ({ formsApi: { assets: { upload: vi.fn() } } }))
vi.mock('~/lib/file-uploads.js', () => ({ storeFile: vi.fn() }))

describe('branding images', () => {
  const file = new File(['image'], 'example.jpg', { type: 'image/jpeg' })
  const decode = vi.fn()
  beforeEach(() => {
    decode.mockResolvedValue(undefined)
    vi.stubGlobal('Image', class {
      naturalWidth = 800
      naturalHeight = 400
      decode = decode
    })
    vi.mocked(storeFile).mockImplementation(async image => ({ uuid: 'id', extension: image.name.split('.').pop() }))
    vi.mocked(formsApi.assets.upload).mockResolvedValue({ url: 'https://acme.test/asset' })
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
  })

  it('keeps the original logo for both themes', async () => {
    expect(await uploadBrandingImage(file, 'logo_url')).toBe('https://acme.test/asset')
    expect(storeFile).toHaveBeenCalledWith(file)
    expect(formsApi.assets.upload).toHaveBeenCalledWith({ url: 'logo_id.jpg' })
  })

  it('fits a non-square favicon into one 512px PNG without stretching', async () => {
    const drawImage = vi.fn()
    const canvas = {
      width: 0, height: 0,
      getContext: () => ({ drawImage }),
      toBlob: callback => callback(new Blob(['png'])),
    }
    vi.stubGlobal('document', { createElement: () => canvas })
    await uploadBrandingImage(file, 'favicon_url')
    expect(canvas).toMatchObject({ width: 512, height: 512 })
    expect(drawImage).toHaveBeenCalledWith(expect.anything(), 0, 128, 512, 256)
    expect(storeFile).toHaveBeenCalledWith(expect.objectContaining({ type: 'image/png' }))
    expect(formsApi.assets.upload).toHaveBeenCalledWith({ url: 'favicon_id.png' })
  })

  it('rejects undecodable images before uploading', async () => {
    decode.mockRejectedValueOnce(new Error('Invalid image'))
    await expect(uploadBrandingImage(file, 'logo_url')).rejects.toThrow('Invalid image')
    expect(storeFile).not.toHaveBeenCalled()
  })
})
