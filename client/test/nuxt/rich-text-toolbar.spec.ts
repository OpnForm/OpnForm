import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import RichTextAreaInput from '~/components/forms/heavy/RichTextAreaInput.client.vue'

// From Nuxt UI, which the test environment does not load.
vi.stubGlobal('defineShortcuts', () => {})

const mountEditor = async (modelValue: string) => {
  const wrapper = mount(RichTextAreaInput, {
    attachTo: document.body,
    props: { name: 'description', modelValue },
    global: {
      stubs: {
        InputWrapper: { template: '<div><slot /></div>' },
        ClientOnly: { template: '<div><slot /></div>' },
        MentionDropdown: true,
        UModal: true,
      },
      provide: { form: undefined },
    },
  })
  await flushPromises()
  const quill = wrapper.findComponent({ name: 'QuillyEditor' }).emitted('ready')![0][0] as any
  // JSDOM has no range geometry.
  vi.spyOn(quill, 'scrollSelectionIntoView').mockImplementation(() => {})
  return { wrapper, quill }
}

const lastValue = (wrapper: any) => wrapper.emitted('update:modelValue')?.at(-1)?.[0]

describe('rich text toolbar', () => {
  it('has a control for every format the editor keeps', async () => {
    const { wrapper } = await mountEditor('<p>Text</p>')
    const options = (format: string) =>
      wrapper.findAll(`select.ql-${format} option`).map(option => option.attributes('value') ?? null)

    expect(options('header')).toEqual(['1', '2', '3', '4', '5', '6', null])
    expect(options('align')).toEqual([null, 'center', 'right', 'justify'])
    // No color first, then black as a color of its own.
    expect(options('color').slice(0, 2)).toEqual([null, '#000000'])
    expect(options('background').slice(0, 2)).toEqual([null, '#000000'])
    expect(wrapper.find('button.ql-clean').exists()).toBe(true)
    wrapper.unmount()
  })

  it('shows a pasted color that is not in the palette', async () => {
    const { wrapper, quill } = await mountEditor('<p><span style="color: rgb(236, 236, 236);">Grey</span></p>')
    quill.setSelection(1, 2, 'user')

    const label = wrapper.get('.ql-color .ql-picker-label')
    expect(label.classes()).toContain('ql-active')
    expect((label.get('.ql-color-label').element as SVGElement).style.stroke).toMatch(/#ececec|rgb\(236, 236, 236\)/)
    wrapper.unmount()
  })

  it('takes every format off with "clean", or one with its own control', async () => {
    const { wrapper, quill } = await mountEditor(
      '<h3><span style="color: rgb(236, 236, 236); background-color: rgb(255, 255, 0);">Title</span></h3>',
    )
    quill.setSelection(0, 5, 'user')
    quill.format('background', false, 'user')
    expect(lastValue(wrapper)).not.toContain('background-color')
    expect(lastValue(wrapper)).toContain('<h3>')

    await wrapper.get('button.ql-clean').trigger('click')
    expect(lastValue(wrapper)).toBe('<p>Title</p>')
    wrapper.unmount()
  })

  it('keeps headings 3 to 6 and stores alignment as a style', async () => {
    const { wrapper, quill } = await mountEditor('<h4>Small heading</h4>')
    quill.formatLine(0, 1, 'align', 'center', 'user')
    expect(lastValue(wrapper)).toBe('<h4 style="text-align: center;">Small heading</h4>')
    wrapper.unmount()
  })
})
