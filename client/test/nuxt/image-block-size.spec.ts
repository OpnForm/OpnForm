import { mount, shallowMount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { reactive, ref } from 'vue'
import { pendingImageSizes } from '~/lib/forms/image-block-size'
import { setFormDefaults } from '~/composables/forms/initForm'
import { useForm } from '~/composables/useForm'
import BlockRenderer from '~/components/open/forms/BlockRenderer.vue'
import BlockOptions from '~/components/open/forms/fields/components/BlockOptions.vue'

function imageBlock() {
  return reactive({
    type: 'nf-image', id: 'photo', name: 'Photo', width: 'full', align: 'left',
    image_block: '/old.png', image_block_size: undefined as { width: number, height: number } | undefined,
  })
}

function edit(field: ReturnType<typeof imageBlock>) {
  vi.stubGlobal('useWorkingFormStore', () => ({}))
  const images: { naturalWidth?: number, naturalHeight?: number, onload?: () => void, onerror?: () => void }[] = []
  vi.stubGlobal('Image', class {
    onload?: () => void
    constructor() {
      images.push(this)
    }
  })
  const wrapper = shallowMount(BlockOptions, {
    props: { field },
    global: { stubs: { ImageInput: { template: '<div data-image />' } } },
  })
  return {
    select(url: string) {
      field.image_block = url
      wrapper.getComponent('[data-image]').vm.$emit('update:modelValue', url)
    },
    load(index: number, width: number, height: number) {
      const image = images[index]
      Object.assign(image, { naturalWidth: width, naturalHeight: height })
      image.onload?.()
    },
    images,
    wrapper,
  }
}

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('image blocks in conditional fields', () => {
  it('reserves the image aspect ratio before the public image loads', () => {
    const field = imageBlock()
    const editor = edit(field)
    expect(editor.images).toHaveLength(0)
    editor.select('/photo.png')
    editor.load(0, 1200, 800)
    editor.wrapper.unmount()

    const block = JSON.parse(JSON.stringify(field))
    const formManager = { config: ref({ properties: [block] }) }
    const view = mount(BlockRenderer, { props: { block, formManager } })
    expect(view.get('img').attributes()).toMatchObject({ src: '/photo.png', width: '1200', height: '800' })
    view.unmount()
  })

  it('waits for the selected image before the save snapshot replaces the block', async () => {
    const form = useForm({ properties: [imageBlock()] })
    const editor = edit(form.properties[0])
    editor.select('/slow.png')
    editor.wrapper.unmount()

    const pending = pendingImageSizes(form.properties)
    expect(pending).not.toBeNull()
    const save = pending!.then(() => form.fill(setFormDefaults(form.data())))
    await Promise.resolve()
    editor.load(0, 600, 350)
    await save
    expect(form.data().properties[0].image_block_size).toEqual({ width: 600, height: 350 })
    expect(pendingImageSizes(form.properties)).toBeNull()
  })

  it('does not block saves for failed, removed or unresponsive images', async () => {
    vi.useFakeTimers()
    const field = imageBlock()
    const editor = edit(field)
    editor.select('/missing.png')
    const failed = pendingImageSizes([field])
    editor.images[0].onerror?.()
    await failed
    expect(pendingImageSizes([field])).toBeNull()
    editor.select('/removed.png')
    editor.select('')
    expect(pendingImageSizes([field])).toBeNull()
    editor.select('/stalled.png')
    const stalled = pendingImageSizes([field])
    await vi.advanceTimersByTimeAsync(2000)
    await stalled
    expect(field.image_block_size).toBeUndefined()
    editor.wrapper.unmount()
  })

  it('drops the previous size on replacement and ignores a late load after replacement or removal', () => {
    const field = imageBlock()
    field.image_block_size = { width: 400, height: 200 }
    const editor = edit(field)
    editor.select('/slow.png')
    expect(field.image_block_size).toBeUndefined()
    editor.select('/new.png')
    editor.load(1, 200, 300)
    editor.load(0, 500, 100)
    expect(field.image_block_size).toEqual({ width: 200, height: 300 })
    editor.select('/last.png')
    editor.select('')
    editor.load(2, 400, 400)
    expect(field.image_block_size).toBeUndefined()
    editor.wrapper.unmount()
  })

  it('leaves legacy images and images with no intrinsic size unconstrained', () => {
    const block = imageBlock()
    const formManager = { config: ref({ properties: [block] }) }
    const view = mount(BlockRenderer, { props: { block, formManager } })
    expect(view.get('img').attributes('width')).toBeUndefined()
    expect(view.get('img').attributes('height')).toBeUndefined()
    view.unmount()
    const editor = edit(block)
    editor.select('/unknown.png')
    editor.load(0, 0, 0)
    expect(block.image_block_size).toBeUndefined()
    editor.wrapper.unmount()
  })
})
