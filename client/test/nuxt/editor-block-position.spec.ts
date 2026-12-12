import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useFocusedStructure } from '~/lib/forms/composables/useFocusedStructure'
import { useWorkingFormStore } from '~/stores/working_form'

mockNuxtImport('useFeatureFlag', () => () => false)
mockNuxtImport('useCrisp', () => () => ({}))
mockNuxtImport('useAlert', () => () => ({ success: () => {}, error: () => {} }))

const properties = [
  { id: 'a', name: 'A', type: 'text' },
  { id: 'b', name: 'B', type: 'text' },
  { id: 'c', name: 'C', type: 'text' },
]

describe('where the editor adds a block and what it selects after a move', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('keeps the selected block when Add Block is clicked, and selects nothing when none is open', () => {
    const store = useWorkingFormStore()
    store.set({ properties })

    store.openSettingsForField(1)
    store.openAddFieldSidebar(null)
    expect(store.selectedFieldIndex).toBe(1)
    store.openAddFieldSidebar(null)
    expect(store.selectedFieldIndex).toBe(1)

    store.closeAddFieldSidebar()
    store.openSettingsForField(2)
    store.closeEditFieldSidebar()
    store.openAddFieldSidebar(null)
    expect(store.selectedFieldIndex).toBeNull()
  })

  it('adds after the visible focused field even when hidden fields precede it', () => {
    const store = useWorkingFormStore()
    store.set({ properties: [{ ...properties[0], hidden: true }, properties[1], properties[2]] })
    store.structureService = useFocusedStructure(store.content, { currentPage: 0 }, {}, {
      getState: (field: { hidden?: boolean }) => field,
    })
    store.openAddFieldSidebar(null)
    store.addBlock('email')
    expect(store.content.properties.map(p => p.name)).toEqual(['A', 'B', 'Email', 'C'])
    expect(store.selectedFieldIndex).toBe(2)
  })

  it('adds a block right after the selected one', () => {
    const store = useWorkingFormStore()
    store.set({ properties })
    store.openSettingsForField(0)
    store.openAddFieldSidebar(null)
    store.addBlock('email')
    expect(store.content.properties.map(p => p.name)).toEqual(['A', 'Email', 'B', 'C'])
    expect(store.selectedFieldIndex).toBe(1)
  })

  it('ignores a selection left past the last block, as after deleting the last block', () => {
    const store = useWorkingFormStore()
    store.set({ properties })
    store.openSettingsForField(2)
    store.removeField(2)
    store.openAddFieldSidebar(null)
    expect(store.selectedFieldIndex).toBeNull()
    store.addBlock('email')
    expect(store.content.properties.map(p => p.name)).toEqual(['A', 'B', 'Email'])
    expect(store.selectedFieldIndex).toBe(2)
  })

  it('clears a removed last selection without reopening the add panel', () => {
    const store = useWorkingFormStore()
    store.set({ properties })
    store.openAddFieldSidebar(2)
    store.removeField(2)
    expect(store.showAddFieldSidebar).toBe(true)
    expect(store.selectedFieldIndex).toBeNull()

    store.openSettingsForField(1)
    store.removeField(1)
    expect(store.showEditFieldSidebar).toBe(false)
    expect(store.selectedFieldIndex).toBeNull()
  })

  it('keeps the selection on its block when a block is dragged in, moved or removed above it', () => {
    const store = useWorkingFormStore()
    store.set({ properties })
    store.openSettingsForField(1)
    store.openAddFieldSidebar(null)
    store.addBlock('email', 0, false)
    expect(store.content.properties[store.selectedFieldIndex].name).toBe('B')
    store.moveField(3, 0)
    expect(store.content.properties[store.selectedFieldIndex].name).toBe('B')
    store.removeField(0)
    expect(store.content.properties[store.selectedFieldIndex].name).toBe('B')
  })

  it('selects the block moved, keeping its settings tab when they were open', () => {
    const store = useWorkingFormStore()
    store.set({ properties: [properties[1], properties[0], properties[2]] })
    store.openSettingsForField(2, false, 'logic')
    const page = vi.fn()
    store.structureService = { setPageForField: page, isFieldHidden: () => false }

    store.selectMovedField({ id: 'a' }, false)
    expect(store.selectedFieldIndex).toBe(1)
    expect(store.selectedFieldTab).toBe('options')
    expect(page).toHaveBeenCalledWith(1)

    store.selectedFieldTab = 'logic'
    store.selectMovedField({ id: 'a' }, true)
    expect(store.selectedFieldTab).toBe('logic')
  })
})
