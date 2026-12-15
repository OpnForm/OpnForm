import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import OpenFile from '~/components/open/tables/components/OpenFile.vue'

const getDocument = vi.hoisted(() => vi.fn())
vi.mock('pdfjs-dist', () => ({ GlobalWorkerOptions: {}, getDocument }))
vi.mock('pdfjs-dist/build/pdf.worker.min.mjs?url', () => ({ default: '/pdf.worker.mjs' }))

afterEach(() => {
  vi.restoreAllMocks()
  getDocument.mockReset()
})

const url = '/forms/demo/submissions/file/report.pdf?signature=example&expires=2000000000'

function mountPreview() {
  return mount(OpenFile, {
    props: { value: [{ file_name: 'report.pdf', file_url: url }] },
    global: {
      stubs: {
        UBadge: true,
        UButton: true,
        Icon: true,
        Loader: true,
        UModal: {
          props: ['open'],
          emits: ['update:open'],
          template: '<div v-if="open"><button class="close" @click="$emit(\'update:open\', false)" /><slot name="body" /></div>',
        },
      },
    },
  })
}

describe('PDF submission preview', () => {
  it('passes the signed URL to PDF.js and releases the loading task on close', async () => {
    const canvasContext = {} as CanvasRenderingContext2D
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(canvasContext)
    const viewport = { width: 10, height: 10 }
    const render = vi.fn(() => ({ promise: Promise.resolve() }))
    const cleanup = vi.fn()
    const getPage = vi.fn().mockResolvedValue({ getViewport: () => viewport, render, cleanup })
    const task = { destroy: vi.fn().mockResolvedValue(undefined), promise: Promise.resolve({ numPages: 1, getPage }) }
    getDocument.mockReturnValueOnce(task)
    const wrapper = mountPreview()
    await wrapper.get('button[aria-label]').trigger('click')
    await vi.waitFor(() => expect(getDocument).toHaveBeenCalledWith({ url }))
    await flushPromises()
    expect(getPage).toHaveBeenCalledWith(1)
    expect(render).toHaveBeenCalledWith({ canvasContext, viewport })
    expect(cleanup).toHaveBeenCalledTimes(1)
    expect(wrapper.findAll('canvas')).toHaveLength(1)
    await wrapper.get('.close').trigger('click')
    wrapper.unmount()
    expect(task.destroy).toHaveBeenCalledTimes(1)
  })

  it('handles a failed worker shutdown on unmount and ignores a late PDF response', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    const pending = Promise.withResolvers()
    const task = { destroy: vi.fn().mockRejectedValue(new Error('Worker already closed')), promise: pending.promise }
    getDocument.mockReturnValueOnce(task)
    const wrapper = mountPreview()
    await wrapper.get('button[aria-label]').trigger('click')
    await vi.waitFor(() => expect(getDocument).toHaveReturnedWith(task))
    wrapper.unmount()
    expect(task.destroy).toHaveBeenCalledTimes(1)
    const getPage = vi.fn()
    pending.resolve({ numPages: 1, getPage })
    await flushPromises()
    expect(warn).toHaveBeenCalledWith('Could not release the PDF preview worker')
    expect(getPage).not.toHaveBeenCalled()
  })
})
