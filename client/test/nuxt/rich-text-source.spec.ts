import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import RichTextAreaInput from '~/components/forms/heavy/RichTextAreaInput.client.vue'
import { formatHtmlSource, readHtmlSource } from '~/lib/quill/htmlSource.js'

// From Nuxt UI, which the test environment does not load.
vi.stubGlobal('defineShortcuts', () => {})

// Nuxt UI's modal, showing its content while open
const ModalStub = { props: ['open'], template: '<div v-if="open" class="modal-stub"><slot name="content" /></div>' }

const mountEditor = async (modelValue: string, props: Record<string, unknown> = { allowSource: true }, UModal: unknown = true) => {
  const wrapper = mount(RichTextAreaInput, {
    attachTo: document.body,
    props: { name: 'content', modelValue, ...props },
    global: {
      stubs: {
        InputWrapper: { template: '<div><slot /></div>' },
        ClientOnly: { template: '<div><slot /></div>' },
        MentionDropdown: true,
        UModal,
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

describe('rich text HTML source mode', () => {
  it('shows one block a line', () => {
    expect(formatHtmlSource('<h2>Fees</h2><p>Full season</p><ul><li>One</li><li>Two</li></ul><p>End</p>'))
      .toBe('<h2>Fees</h2>\n<p>Full season</p>\n<ul>\n  <li>One</li>\n  <li>Two</li>\n</ul>\n<p>End</p>')
  })

  it('reads it back without the line breaks around blocks, keeping spaces between words', () => {
    expect(readHtmlSource('<h2>Fees</h2>\n<ul>\n  <li>One <strong>a</strong> <em>b</em></li>\n</ul>\n'))
      .toBe('<h2>Fees</h2><ul><li>One <strong>a</strong> <em>b</em></li></ul>')
  })

  it('is only offered where asked for', async () => {
    const { wrapper } = await mountEditor('<p>Text</p>', {})
    expect(wrapper.find('button.ql-source').exists()).toBe(false)
    wrapper.unmount()
  })

  it('edits the HTML as text, and keeps only what the editor allows on going back', async () => {
    const { wrapper } = await mountEditor('<h2>Fees</h2><p>Old</p>')
    await wrapper.get('button.ql-source').trigger('click')
    const textarea = wrapper.get('textarea')
    expect((textarea.element as HTMLTextAreaElement).value).toBe('<h2>Fees</h2>\n<p>Old</p>')

    await textarea.setValue('<h3>Season</h3>\n<p class="x" style="font-family: Arial">New <strong>text</strong></p>\n<table><tr><td>$300</td></tr></table>\n<script>alert(1)</script>')
    // Saved as typed, without scripts, even if the builder never goes back.
    expect(lastValue(wrapper)).toContain('<h3>Season</h3>')
    expect(lastValue(wrapper)).not.toContain('<script')

    await wrapper.get('button.ql-source').trigger('click')
    expect(wrapper.find('textarea').exists()).toBe(false)
    expect(lastValue(wrapper)).toBe('<h3>Season</h3><p>New <strong>text</strong></p><p>$300</p>')
    expect(wrapper.get('.ql-editor').html()).toContain('<h3>Season</h3>')
    wrapper.unmount()
  })

  it('takes the body of a whole page', async () => {
    const { wrapper } = await mountEditor('<p>Old</p>')
    await wrapper.get('button.ql-source').trigger('click')
    await wrapper.get('textarea').setValue('<!DOCTYPE html>\n<html>\n<head>\n<title>Fees</title>\n<style>p { color: red }</style>\n</head>\n<body>\n<h2>Fees</h2>\n<p>Full season</p>\n</body>\n</html>')
    await wrapper.get('button.ql-source').trigger('click')
    expect(lastValue(wrapper)).toBe('<h2>Fees</h2><p>Full season</p>')
    wrapper.unmount()
  })

  it('keeps mentions through the HTML', async () => {
    const mention = '<span mention="true" mention-field-id="name" mention-field-name="Full Name" mention-fallback="" contenteditable="false">Full Name</span>'
    const { wrapper } = await mountEditor(`<p>Hi ${mention}</p>`, { allowSource: true, enableMentions: true, mentions: [{ id: 'name', name: 'Full Name' }] })
    await wrapper.get('button.ql-source').trigger('click')
    await wrapper.get('textarea').setValue(`<p>Hello ${mention}</p>`)
    await wrapper.get('button.ql-source').trigger('click')
    expect(lastValue(wrapper)).toMatch(/^<p>Hello <span[^>]*mention-field-id="name"/)
    wrapper.unmount()
  })

  it('leaves the value as it was when the HTML is not changed', async () => {
    // As the server saves a link: Quill writes its rel differently.
    const saved = '<p>See <a href="https://rdbs.ca/" rel="nofollow noreferrer noopener" target="_blank">fees</a></p>'
    const { wrapper } = await mountEditor(saved)
    await wrapper.get('button.ql-source').trigger('click')
    await wrapper.get('button.ql-source').trigger('click')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()

    await wrapper.get('button.ql-source').trigger('click')
    const textarea = wrapper.get('textarea')
    const shown = (textarea.element as HTMLTextAreaElement).value
    await textarea.setValue(shown.replace('fees', 'the fees'))
    await textarea.setValue(shown)
    await wrapper.get('button.ql-source').trigger('click')
    expect(lastValue(wrapper)).toBe(saved)
    wrapper.unmount()
  })

  it('gives the focus back to the editor once it is shown again', async () => {
    const { wrapper, quill } = await mountEditor('<p>Text</p>')
    let hiddenAtFocus: boolean | undefined
    vi.spyOn(quill, 'focus').mockImplementation(() => {
      hiddenAtFocus = wrapper.get('.rich-editor').classes().includes('source-mode')
    })
    await wrapper.get('button.ql-source').trigger('click')
    await wrapper.get('button.ql-source').trigger('click')
    await flushPromises()
    expect(hiddenAtFocus).toBe(false)
    wrapper.unmount()
  })

  it('offers the source in the fullscreen editor too, and keeps it on closing', async () => {
    const { wrapper } = await mountEditor('<p>Old</p>', { allowSource: true, allowFullscreen: true }, ModalStub)
    await wrapper.get('button.ql-fullscreen').trigger('click')
    await flushPromises()
    const modalQuill = wrapper.findAllComponents({ name: 'QuillyEditor' }).at(-1)!.emitted('ready')![0][0] as any
    vi.spyOn(modalQuill, 'scrollSelectionIntoView').mockImplementation(() => {})
    const modal = wrapper.get('.modal-stub')
    expect(modal.find('button.ql-fullscreen').exists()).toBe(false)

    await modal.get('button.ql-source').trigger('click')
    await modal.get('textarea').setValue('<h2>New</h2>')
    expect(lastValue(wrapper)).toBe('<h2>New</h2>')

    // Closed while in source mode: the inline editor shows the same source.
    ;(wrapper.vm as any).$.setupState.isFullscreen = false
    await flushPromises()
    const inlineQuill = wrapper.findAllComponents({ name: 'QuillyEditor' }).at(-1)!.emitted('ready')![0][0] as any
    vi.spyOn(inlineQuill, 'scrollSelectionIntoView').mockImplementation(() => {})
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('<h2>New</h2>')
    await wrapper.get('button.ql-source').trigger('click')
    await flushPromises()
    expect(wrapper.get('.ql-editor').html()).toContain('<h2>New</h2>')
    wrapper.unmount()
  })
})
