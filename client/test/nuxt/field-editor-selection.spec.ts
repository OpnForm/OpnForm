import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { afterEach, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import FormEditorSidebar from '~/components/open/forms/components/form-components/FormEditorSidebar.vue'
import { useWorkingFormStore } from '~/stores/working_form'

mockNuxtImport('useFeatureFlag', () => () => false)
mockNuxtImport('useCrisp', () => () => ({}))
mockNuxtImport('useAlert', () => () => ({ success: () => {}, error: () => {} }))

afterEach(() => vi.unstubAllGlobals())

it('replaces field options after deletion and keeps the empty sidebar dismissible', async () => {
  vi.stubGlobal('useWorkingFormStore', useWorkingFormStore)
  vi.stubGlobal('defineShortcuts', vi.fn())
  vi.stubGlobal('extractShortcuts', vi.fn())
  const pinia = createPinia()
  setActivePinia(pinia)
  const store = useWorkingFormStore()
  store.set({ properties: [{ id: 'a', type: 'text' }, { id: 'b', type: 'text' }] })
  store.openSettingsForField(0)
  const wrapper = mount(FormEditorSidebar, {
    global: {
      plugins: [pinia],
      stubs: {
        EditorRightSidebar: { template: '<div><slot /></div>' },
        VForm: { template: '<div><slot /></div>' },
        FieldOptions: { template: '<div class="options" />' },
        UButton: { template: '<button />' },
        UTabs: true,
        UDropdownMenu: true,
        BlockTypeIcon: true,
      },
    },
  })

  const first = wrapper.get('.options').element
  store.removeField(0)
  await nextTick()
  expect(wrapper.get('.options').element).not.toBe(first)
  store.removeField(0)
  await nextTick()
  if (store.showEditFieldSidebar) await wrapper.get('button').trigger('click')
  expect(store.showEditFieldSidebar).toBe(false)
  wrapper.unmount()
})
