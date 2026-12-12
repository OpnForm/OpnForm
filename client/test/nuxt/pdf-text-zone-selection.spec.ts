import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia, storeToRefs } from 'pinia'
import { nextTick } from 'vue'
import { afterEach, expect, it, vi } from 'vitest'
import PdfRightSidebar from '~/components/open/pdf-editor/PdfRightSidebar.vue'
import QuillyEditor from '~/components/forms/heavy/components/QuillyEditor.vue'
import { useWorkingPdfStore } from '~/stores/working_pdf'

afterEach(() => vi.unstubAllGlobals())

it('does not restore the previous PDF zone selection when formatting a new zone', async () => {
  vi.stubGlobal('useWorkingPdfStore', useWorkingPdfStore)
  vi.stubGlobal('storeToRefs', storeToRefs)
  const pinia = createPinia()
  setActivePinia(pinia)
  const store = useWorkingPdfStore()
  store.content = { zone_mappings: [
    { id: 'a', static_text: '<p>First zone</p>' },
    { id: 'b', static_text: '<p>Second zone</p>' },
  ] }
  store.setSelectedZone('a')
  const wrapper = mount(PdfRightSidebar, {
    attachTo: document.body,
    global: {
      plugins: [pinia],
      stubs: { UButton: true, UDropdownMenu: true, UIcon: true, RichTextAreaInput: QuillyEditor },
    },
  })
  const editor = () => wrapper.getComponent(QuillyEditor).emitted('ready')![0][0] as any
  const first = editor()
  vi.spyOn(first, 'scrollSelectionIntoView').mockImplementation(() => {})
  first.setSelection(2, 5, 'silent')
  first.blur()
  store.setSelectedZone('b')
  await nextTick()

  const second = editor()
  vi.spyOn(second, 'scrollSelectionIntoView').mockImplementation(() => {})
  second.focus()
  second.format('bold', true, 'user')
  expect(second.getSemanticHTML()).toBe('<p>Second zone</p>')
  expect(store.selectedZone.static_text).toBe('<p>Second zone</p>')
  wrapper.unmount()
})
