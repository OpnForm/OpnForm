import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import FlatSelectInput from '../../components/forms/core/FlatSelectInput.vue'
import VSelect from '../../components/forms/core/components/VSelect.vue'
import SelectInput from '../../components/forms/core/SelectInput.vue'

function createWrapper(props = {}) {
  const wrapper = mount(FlatSelectInput, {
    props: {
      name: 'fee',
      label: 'Fee',
      options: [
        { name: 'Early bird', value: 'Early bird', disabled: true, note: 'Ended' },
        { name: 'Regular', value: 'Regular' },
      ],
      multiple: true,
      modelValue: [],
      'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }),
      ...props,
    },
    global: {
      stubs: {
        InputWrapper: { template: '<div><slot /><slot name="bottom_after_help" /></div>' },
        UTooltip: { template: '<div><slot /></div>' },
        Icon: true,
      },
      mocks: { $t: key => key },
      provide: { form: undefined },
    },
  })
  return wrapper
}

const checkbox = (wrapper, index) => wrapper.findAll('[role="checkbox"]')[index]
const other = wrapper => wrapper.get('[data-testid="flat-select-other"]')

describe('FlatSelectInput closed options', () => {
  it('greys out a closed option, shows its note and does not let it be chosen', async () => {
    const wrapper = createWrapper()
    expect(checkbox(wrapper, 0).attributes('aria-disabled')).toBe('true')
    expect(checkbox(wrapper, 0).text()).toContain('Ended')

    await checkbox(wrapper, 0).trigger('click')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()

    await checkbox(wrapper, 1).trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual(['Regular'])
  })

  it('greys out a closed Other and shows its note', () => {
    const wrapper = createWrapper({ allowCreation: true, otherDisabled: true, otherNote: 'Closed for now' })
    expect(other(wrapper).attributes('aria-disabled')).toBe('true')
    expect(other(wrapper).text()).toContain('Closed for now')
  })

  it('does not take an option it does not show for the respondent\'s own answer', () => {
    const wrapper = createWrapper({ allowCreation: true, modelValue: ['Kids'], knownValues: ['Early bird', 'Regular', 'Kids'] })
    expect(other(wrapper).attributes('aria-checked')).toBe('false')
  })
})

describe('VSelect closed options', () => {
  it('marks a closed option as disabled', () => {
    const wrapper = mount(VSelect, {
      props: {
        modelValue: null,
        data: [{ name: 'Early bird', value: 'Early bird', disabled: true }, { name: 'Regular', value: 'Regular' }],
        optionKey: 'value',
        emitKey: 'value',
      },
      global: { stubs: { UPopover: true, UTooltip: true, Icon: true }, mocks: { $t: key => key } },
    })
    expect(wrapper.vm.disabledOptionsMap).toEqual({ 'Early bird': true, 'Regular': false })
  })
})

describe('SelectInput when logic takes choices away', () => {
  function mountSelect(props = {}) {
    return mount(SelectInput, {
      props: {
        name: 'sizes',
        label: 'Sizes',
        options: [{ name: 'S', value: 'S' }, { name: 'XL', value: 'XL' }],
        multiple: true,
        modelValue: ['S', 'XL'],
        ...props,
      },
      global: {
        mocks: { $t: key => key },
        stubs: {
          InputWrapper: { template: '<div><slot /></div>' },
          VSelect: { props: ['data'], template: '<div data-testid="names">{{ data.map(option => option.name).join(\',\') }}</div>' },
          Icon: true,
        },
        provide: { form: undefined },
      },
    })
  }

  it('shows only the choices left when the answer changes from outside', async () => {
    const wrapper = mountSelect()
    await wrapper.setProps({ modelValue: ['S'] })
    expect(wrapper.vm.selectedValues).toEqual(['S'])
    await wrapper.setProps({ modelValue: [] })
    expect(wrapper.vm.selectedValues).toEqual([])
  })

  it('stops offering a typed answer that is no longer chosen once options cannot be created', async () => {
    const wrapper = mountSelect({ allowCreation: true, modelValue: ['S', 'Medium'] })
    wrapper.vm.updateOptions({ name: 'Medium', value: 'Medium' })
    await wrapper.vm.$nextTick()
    expect(wrapper.get('[data-testid="names"]').text()).toBe('S,XL,Medium')

    await wrapper.setProps({ allowCreation: false })
    expect(wrapper.get('[data-testid="names"]').text()).toBe('S,XL,Medium')
    await wrapper.setProps({ modelValue: ['S'] })
    expect(wrapper.get('[data-testid="names"]').text()).toBe('S,XL')
  })
})
