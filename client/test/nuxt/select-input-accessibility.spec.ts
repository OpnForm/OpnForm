import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import SelectInput from '../../components/forms/core/SelectInput.vue'
import VSelect from '../../components/forms/core/components/VSelect.vue'

const options = [
  { name: 'Bug', value: 'bug' },
  { name: 'Suggestion', value: 'suggestion' },
]

const popoverStub = {
  props: ['open'],
  emits: ['update:open'],
  template: '<div><slot name="anchor" /><slot name="content" /></div>',
}

describe('SelectInput accessibility', () => {
  it('uses the field id for the select control', () => {
    const wrapper = mount(SelectInput, {
      props: {
        id: 'feedback-type',
        name: 'type_of_feedback',
        label: 'Type of feedback',
        options,
      },
      global: {
        mocks: { $t: key => key },
        stubs: {
          InputWrapper: {
            props: ['id', 'name', 'label'],
            template: '<div><label :for="id || name">{{ label }}</label><slot /></div>',
          },
          VSelect: {
            props: ['id'],
            template: '<button :id="id" />',
          },
          Icon: true,
        },
        provide: {
          form: undefined,
        },
      },
    })

    expect(wrapper.get('label').attributes('for')).toBe('feedback-type')
    expect(wrapper.get('button').attributes('id')).toBe('feedback-type')
  })

  it('falls back to the field name when no id is provided', () => {
    const wrapper = mount(SelectInput, {
      props: {
        name: 'type_of_feedback',
        label: 'Type of feedback',
        options,
      },
      global: {
        stubs: {
          InputWrapper: {
            props: ['id', 'name', 'label'],
            template: '<div><label :for="id || name">{{ label }}</label><slot /></div>',
          },
          VSelect: {
            props: ['id'],
            template: '<button :id="id" />',
          },
          Icon: true,
        },
        provide: {
          form: undefined,
        },
      },
    })

    expect(wrapper.get('label').attributes('for')).toBe('type_of_feedback')
    expect(wrapper.get('button').attributes('id')).toBe('type_of_feedback')
  })
})

describe('VSelect accessibility', () => {
  it('connects the control, listbox, and active option with unique ids', async () => {
    const wrapper = mount(VSelect, {
      props: {
        id: 'feedback-type',
        label: 'Type of feedback',
        data: options,
        optionKey: 'value',
      },
      global: {
        stubs: {
          UPopover: popoverStub,
          Icon: true,
          Loader: true,
        },
      },
    })

    const button = wrapper.get('button[aria-haspopup="listbox"]')
    const listbox = wrapper.get('[role="listbox"]')
    const renderedOptions = wrapper.findAll('[role="option"]')

    expect(button.attributes('id')).toBe('feedback-type')
    expect(button.attributes('aria-controls')).toBe('feedback-type-listbox')
    expect(button.attributes('aria-labelledby')).toBeUndefined()
    expect(button.attributes('aria-label')).toBe('Type of feedback')
    expect(listbox.attributes('id')).toBe('feedback-type-listbox')
    expect(listbox.attributes('aria-label')).toBe('Type of feedback')
    expect(renderedOptions.map(option => option.attributes('id'))).toEqual([
      'feedback-type-option-0',
      'feedback-type-option-1',
    ])

    await button.trigger('keydown', { key: 'ArrowDown' })
    await wrapper.vm.$nextTick()

    expect(listbox.attributes('aria-activedescendant')).toBe('feedback-type-option-0')
  })

  it('names the clear actions and exposes the highlighted option on the search field', async () => {
    const wrapper = mount(VSelect, {
      props: {
        id: 'feedback-type',
        label: 'Type of feedback',
        data: options,
        modelValue: 'bug',
        optionKey: 'value',
        clearable: true,
        searchable: true,
      },
      global: {
        mocks: { $t: key => key },
        stubs: { UPopover: popoverStub, Icon: true, Loader: true },
      },
    })

    const search = wrapper.get('input[role="combobox"]')
    const listbox = wrapper.get('[role="listbox"]')
    expect(search.attributes('aria-controls')).toBe(listbox.attributes('id'))
    expect(listbox.find('input').exists()).toBe(false)

    await wrapper.get('button[aria-haspopup="listbox"]').trigger('click')
    await search.trigger('keydown', { key: 'ArrowDown' })
    expect(search.attributes('aria-activedescendant')).toBe('feedback-type-option-0')
    expect(listbox.attributes('aria-activedescendant')).toBeUndefined()

    await search.setValue('bug')
    const clearSearch = wrapper.get('button[aria-label="forms.select.clearSearch — Type of feedback"]')
    await clearSearch.trigger('click')
    expect((search.element as HTMLInputElement).value).toBe('')

    await wrapper.get('button[aria-label="forms.select.clearSelection — Type of feedback"]').trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([null])

    await wrapper.setProps({ data: [], modelValue: null })
    const emptyOption = listbox.get('[role="option"]')
    expect(emptyOption.attributes('aria-disabled')).toBe('true')
    expect(emptyOption.text()).toContain('forms.select.noOptionAvailable')
    wrapper.unmount()
  })

  it('uses native button disabling', () => {
    const wrapper = mount(VSelect, {
      props: {
        id: 'feedback-type',
        data: options,
        disabled: true,
      },
      global: {
        mocks: { $t: key => key },
        stubs: {
          UPopover: popoverStub,
          Icon: true,
          Loader: true,
        },
      },
    })

    expect(wrapper.get('button[aria-haspopup="listbox"]').attributes('disabled')).toBeDefined()
  })

  it('does not load Fuse before the user searches', async () => {
    const wrapper = mount(VSelect, {
      props: {
        data: [
          { value: 'bug', name: 'Bug report' },
          { value: 'idea', name: 'Feature idea' },
        ],
        searchable: true,
        searchKeys: ['name'],
      },
      global: {
        mocks: { $t: key => key },
        stubs: {
          UPopover: popoverStub,
          Icon: true,
          Loader: true,
        },
      },
    })

    expect(wrapper.vm.fuse).toBe(null)
  })

  it('loads fuzzy search on demand once the user searches', async () => {
    const data = Array.from({ length: 50 }, (_, index) => ({
      value: index,
      name: `Option ${index}`,
    }))
    const wrapper = mount(VSelect, {
      props: { data, searchable: true, searchKeys: ['name'] },
      global: {
        mocks: { $t: key => key },
        stubs: {
          UPopover: popoverStub,
          Icon: true,
          Loader: true,
        },
      },
    })

    wrapper.vm.searchTerm = 'Option 4'
    await wrapper.vm.$nextTick()
    await wrapper.vm.ensureFuse()

    expect(wrapper.vm.fuse).not.toBe(null)
  })
})
