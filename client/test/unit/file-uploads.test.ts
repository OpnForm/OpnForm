import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { abortableFileRequest, storeFile, withFormFileRequestTimeout } from '../../lib/file-uploads.js'
import { uploadsApi } from '~/api'

vi.mock('~/api', () => ({
  uploadsApi: {
    getSignedStorageUrl: vi.fn(),
    uploadFile: vi.fn(),
  },
}))

describe('storeFile', () => {
  beforeEach(() => {
    globalThis.useFeatureFlag = vi.fn(() => false)
    globalThis.useFetch = vi.fn(() => Promise.resolve({ error: { value: null } }))
  })

  afterEach(() => {
    vi.clearAllMocks()
    delete globalThis.useFeatureFlag
    delete globalThis.useFetch
  })

  it('forwards signed storage headers to the S3 PUT request', async () => {
    const file = {
      name: 'logo.svg',
      type: 'image/svg+xml',
    }

    uploadsApi.getSignedStorageUrl.mockResolvedValue({
      uuid: '7d438d35-6d81-4317-9bd4-e9c6780b210c',
      url: 'https://nbg1.your-objectstorage.com/mybucket/tmp/file?X-Amz-SignedHeaders=host%3Bx-amz-acl',
      headers: {
        Host: ['nbg1.your-objectstorage.com'],
        host: ['nbg1.your-objectstorage.com'],
        'x-amz-acl': ['private'],
        'Content-Type': 'image/svg+xml',
      },
    })

    await storeFile(file)

    expect(globalThis.useFetch).toHaveBeenCalledWith(
      'https://nbg1.your-objectstorage.com/mybucket/tmp/file?X-Amz-SignedHeaders=host%3Bx-amz-acl',
      expect.objectContaining({
        method: 'PUT',
        body: file,
        headers: expect.objectContaining({
          'x-amz-acl': 'private',
          'Content-Type': 'image/svg+xml',
        }),
      }),
    )

    const uploadOptions = globalThis.useFetch.mock.calls[0][1]
    expect(uploadOptions.headers).not.toHaveProperty('Host')
    expect(uploadOptions.headers).not.toHaveProperty('host')
  })
  it('rejects a failed signed PUT instead of returning file metadata', async () => {
    const error = new Error('Storage rejected the upload')
    uploadsApi.getSignedStorageUrl.mockResolvedValue({ uuid: 'failed', url: 'https://storage.example.test/tmp/file', headers: {} })
    globalThis.useFetch.mockResolvedValue({ error: { value: error } })
    await expect(storeFile({ name: 'file.txt', type: 'text/plain' })).rejects.toBe(error)
  })

  it('forwards cancellation to both stages of a signed upload', async () => {
    const { signal } = new AbortController()
    uploadsApi.getSignedStorageUrl.mockResolvedValue({ uuid: 'fixture', url: 'https://storage.example.test/tmp/file' })

    await storeFile({ name: 'file.txt', type: 'text/plain' }, { signal })

    expect(uploadsApi.getSignedStorageUrl).toHaveBeenCalledWith(expect.any(Object), { signal })
    expect(globalThis.useFetch).toHaveBeenCalledWith(expect.any(String), expect.objectContaining({ signal }))
  })

  it('forwards cancellation to a local upload', async () => {
    const { signal } = new AbortController()
    globalThis.useFeatureFlag.mockReturnValue(true)
    uploadsApi.uploadFile.mockResolvedValue({ uuid: 'fixture' })

    await storeFile(new File(['data'], 'file.txt'), { signal })

    expect(uploadsApi.uploadFile).toHaveBeenCalledWith(expect.any(FormData), { signal })
  })

  it('aborts and rejects a stalled file preview', async () => {
    vi.useFakeTimers()
    try {
      const upload = vi.fn((_signal: AbortSignal) => new Promise(() => {}))
      const result = withFormFileRequestTimeout(upload)
      const rejected = expect(result).rejects.toMatchObject({ name: 'AbortError' })

      await vi.advanceTimersByTimeAsync(30 * 1000)

      await rejected
      expect(upload.mock.calls[0][0].aborted).toBe(true)
    } finally {
      vi.useRealTimers()
    }
  })

  it('does not time out an active transfer and rejects immediately when it is cancelled', async () => {
    vi.useFakeTimers()
    try {
      const controller = new AbortController()
      const settled = vi.fn()
      const result = abortableFileRequest(controller.signal, () => new Promise(() => {}))
      result.then(settled, settled)

      await vi.advanceTimersByTimeAsync(10 * 60 * 1000)
      expect(settled).not.toHaveBeenCalled()

      controller.abort()
      await expect(result).rejects.toMatchObject({ name: 'AbortError' })
    } finally {
      vi.useRealTimers()
    }
  })
})
