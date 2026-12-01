import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import FileInput from '../../components/forms/heavy/FileInput.vue'
import { storeFile } from '../../lib/file-uploads.js'

vi.mock('../../lib/file-uploads.js', async importOriginal => ({
  ...await importOriginal<typeof import('../../lib/file-uploads.js')>(),
  storeFile: vi.fn(),
}))
vi.mock('../../components/forms/heavy/components/CameraUpload.vue', () => ({ default: { template: '<div />' } }))

function createWrapper(props = {}) {
  return mount(FileInput, {
    props: { name: 'attachment', modelValue: [], accept: 'pdf', ...props },
    global: {
      mocks: { $t: (key, params) => params?.types ? `Allowed only: ${params.types}` : key },
      stubs: {
        InputWrapper: { template: '<div><slot /></div>' },
        UploadedFile: true,
        UButton: true,
        ClientOnly: { template: '<div><slot /></div>' },
      },
    },
  })
}

function fileList(files) {
  return { length: files.length, item: index => files[index] }
}

function expectRejectedFile(wrapper) {
  const alert = wrapper.get('[role="alert"]')
  expect(alert.text()).toBe('Allowed only: pdf')
  const picker = wrapper.get('button[type="button"]')
  expect(picker.attributes('aria-describedby')?.split(' ')).toContain(alert.attributes('id'))
  expect(picker.attributes('aria-invalid')).toBe('true')
}

describe('FileInput allowed file types', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(storeFile).mockResolvedValue({ uuid: 'upload-id', extension: 'pdf' })
  })

  it('opens the picker from the size hint and opens only once from the native button', async () => {
    const wrapper = createWrapper()
    await flushPromises()
    const open = vi.spyOn(wrapper.get('input[type="file"]').element, 'click')

    const sizeHint = wrapper.findAll('p').find(paragraph => paragraph.text() === 'forms.fileInput.sizeLimit')!
    await sizeHint.trigger('click')
    expect(open).toHaveBeenCalledTimes(1)
    await wrapper.get('button[type="button"]').trigger('click')
    expect(open).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })

  it.each(['drop', 'picker'])('rejects a PNG from the %s before uploading', async (source) => {
    const wrapper = createWrapper()
    await flushPromises()
    const files = fileList([new File(['image'], 'image.png', { type: 'image/png' })])

    if (source === 'drop') {
      await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files } })
    } else {
      Object.defineProperty(wrapper.get('input').element, 'files', { value: files })
      await wrapper.get('input').trigger('change')
    }

    expect(storeFile).not.toHaveBeenCalled()
    expectRejectedFile(wrapper)
    expect(wrapper.vm.files).toEqual([])
    expect(wrapper.vm.loading).toBe(false)
  })

  it('uploads an allowed dropped file with uppercase extension and empty MIME type', async () => {
    const wrapper = createWrapper({ accept: ' PDF , , .jpg ' })
    await flushPromises()
    const file = new File(['document'], 'document.PDF')
    expect(wrapper.get('input').attributes('accept')).toBe('.pdf,.jpg')

    await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files: fileList([file]) } })
    await flushPromises()

    expect(storeFile).toHaveBeenCalledWith(file, { signal: expect.any(AbortSignal) })
    expect(wrapper.vm.files).toHaveLength(1)
    expect(wrapper.get('[role="alert"]').text()).toBe('')
  })

  it('keeps a newly uploaded file when the initial value is null', async () => {
    const wrapper = createWrapper({ modelValue: null })
    await flushPromises()
    const download = vi.spyOn(wrapper.vm, 'getFileFromUrl').mockResolvedValue(new File(['wrong'], 'downloaded.pdf'))
    const file = new File(['document'], 'document.pdf')
    await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files: fileList([file]) } })
    await flushPromises()

    // A temporary upload key is not a downloadable URL. Keep the local File.
    expect(download).not.toHaveBeenCalled()
    expect(wrapper.vm.files[0].file).toBe(file)
    expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([['document_upload-id.pdf']])
  })

  it('keeps accepted files when a mixed batch contains a rejected file', async () => {
    const wrapper = createWrapper()
    await flushPromises()
    const pdf = new File(['document'], 'document.pdf')
    const png = new File(['image'], 'image.png')
    await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files: fileList([pdf, png]) } })
    await flushPromises()

    expect(storeFile).toHaveBeenCalledTimes(1)
    expect(wrapper.vm.files[0].file.name).toBe('document.pdf')
    expectRejectedFile(wrapper)

    await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files: fileList([pdf]) } })
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('')
    expect(wrapper.get('button[type="button"]').attributes('aria-invalid')).toBeUndefined()
  })

  it('preserves an existing attachment when its replacement cannot be uploaded', async () => {
    const wrapper = createWrapper({ multiple: false })
    await flushPromises()
    const initial = new File(['original'], 'original.pdf')
    await wrapper.get('button').trigger('drop', { dataTransfer: { files: fileList([initial]) } })
    await flushPromises()

    vi.mocked(storeFile).mockRejectedValueOnce(new Error('Upload failed'))
    await wrapper.get('button').trigger('drop', {
      dataTransfer: { files: fileList([new File(['replacement'], 'replacement.pdf')]) },
    })
    await flushPromises()

    expect(wrapper.vm.files[0].file).toBe(initial)
    expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([['original_upload-id.pdf']])
    expect(wrapper.get('[role="alert"]').text()).toBe('forms.fileInput.uploadFailed')
    expect(wrapper.vm.loading).toBe(false)
  })

  it('uploads a second drop made while an earlier upload is pending', async () => {
    const release = vi.fn()
    const begin = vi.fn(() => release)
    const wrapper = createWrapper({ beginFileUpload: begin })
    await flushPromises()
    let resolveFirst
    let resolveSecond
    vi.mocked(storeFile).mockImplementationOnce(() => new Promise(resolve => { resolveFirst = resolve }))
    vi.mocked(storeFile).mockImplementationOnce(() => new Promise(resolve => { resolveSecond = resolve }))
    const first = new File(['first'], 'first.pdf')
    const second = new File(['second'], 'second.pdf')
    const dropZone = wrapper.get('input[type="file"]').element.parentElement
    for (const file of [first, second]) {
      const event = new Event('drop', { bubbles: true, cancelable: true })
      Object.defineProperty(event, 'dataTransfer', { value: { files: fileList([file]) } })
      dropZone.dispatchEvent(event)
      await flushPromises()
    }
    expect(storeFile).toHaveBeenCalledTimes(1)
    expect(begin).toHaveBeenCalledTimes(1)
    resolveFirst({ uuid: 'first-id', extension: 'pdf' })
    await flushPromises()
    expect(storeFile).toHaveBeenLastCalledWith(second, { signal: expect.any(AbortSignal) })
    expect(release).not.toHaveBeenCalled()
    resolveSecond({ uuid: 'upload-id', extension: 'pdf' })
    await flushPromises()
    expect(release).toHaveBeenCalledTimes(1)
    expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([['first_first-id.pdf', 'second_upload-id.pdf']])
  })

  it('keeps a saved attachment and exposes the picker if its preview is unavailable', async () => {
    const url = 'https://example.test/expired.pdf?signature=fixture'
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 403 })))
    try {
      const wrapper = createWrapper({ modelValue: [url] })
      await flushPromises()
      expect(wrapper.vm.loading).toBe(false)
      expect(wrapper.vm.files).toEqual([{ url, file: { name: 'expired.pdf' } }])
      expect(wrapper.get('button').exists()).toBe(true)
    } finally {
      vi.unstubAllGlobals()
    }
  })

  it('does not restore a saved attachment after the field is reset', async () => {
    let finishPreview: (response: Response) => void
    vi.stubGlobal('fetch', vi.fn(() => new Promise(resolve => { finishPreview = resolve })))
    const wrapper = createWrapper({ modelValue: ['https://example.test/saved.pdf'] })
    try {
      await wrapper.setProps({ modelValue: [] })
      finishPreview!(new Response(null, { status: 403 }))
      await flushPromises()
      expect(wrapper.vm.files).toEqual([])
      expect(wrapper.emitted('update:modelValue')).toBeUndefined()
    } finally {
      wrapper.unmount()
      vi.unstubAllGlobals()
    }
  })

  it('drains queued uploads when a saved attachment preview stalls', async () => {
    vi.useFakeTimers()
    const url = 'https://example.test/saved.pdf'
    const fetchPreview = vi.fn((_url: string, _options: RequestInit) => new Promise(() => {}))
    vi.stubGlobal('fetch', fetchPreview)
    const release = vi.fn()
    const wrapper = createWrapper({ modelValue: [url], beginFileUpload: () => release })
    try {
      const dropZone = wrapper.get('input[type="file"]').element.parentElement!
      const file = new File(['queued'], 'queued.pdf')
      const event = new Event('drop', { bubbles: true, cancelable: true })
      Object.defineProperty(event, 'dataTransfer', { value: { files: fileList([file]) } })
      dropZone.dispatchEvent(event)
      expect(storeFile).not.toHaveBeenCalled()
      expect(release).not.toHaveBeenCalled()

      await vi.advanceTimersByTimeAsync(30 * 1000)

      expect(fetchPreview.mock.calls[0][1].signal?.aborted).toBe(true)
      expect(release).toHaveBeenCalledTimes(1)
      expect(wrapper.emitted('update:modelValue').at(-1)).toEqual([[url, 'queued_upload-id.pdf']])
    } finally {
      wrapper.unmount()
      vi.unstubAllGlobals()
      vi.useRealTimers()
    }
  })

  it('allows all extensions when restrictions are blank', async () => {
    const wrapper = createWrapper({ accept: ' , ' })
    await flushPromises()
    const file = new File(['data'], 'README')
    await wrapper.get('button[type="button"]').trigger('drop', { dataTransfer: { files: fileList([file]) } })
    expect(storeFile).toHaveBeenCalledWith(file, { signal: expect.any(AbortSignal) })
    expect(wrapper.get('[role="alert"]').text()).toBe('')
  })

  it('rejects camera files using the same restrictions', async () => {
    const wrapper = createWrapper({ cameraUpload: true })
    await flushPromises()
    wrapper.vm.cameraFileUpload(new File(['image'], 'camera.png'))
    await flushPromises()
    expect(storeFile).not.toHaveBeenCalled()
    expectRejectedFile(wrapper)
  })
})
