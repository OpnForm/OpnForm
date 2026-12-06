import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import FlatSelectInput from '../../components/forms/core/FlatSelectInput.vue'
import VSelect from '../../components/forms/core/components/VSelect.vue'
import FocusedSelectorInput from '../../components/forms/core/FocusedSelectorInput.vue'

const options = [
  { name: 'Paddler', value: 'Paddler' },
  { name: 'Steerer', value: 'Steerer' },
  { name: 'None of the above', value: 'None of the above', exclusive: true },
]

function createWrapper(props = {}) {
  const wrapper = mount(FlatSelectInput, {
    props: {
      name: 'role',
      label: 'Role',
      options,
      multiple: true,
      allowCreation: true,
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
const lastValue = wrapper => wrapper.emitted('update:modelValue')?.at(-1)?.[0]

describe('FlatSelectInput exclusive options', () => {
  it('unticks the other answers, Other included, when an exclusive option is chosen', async () => {
    const wrapper = createWrapper({ modelValue: ['Paddler'] })
    await other(wrapper).get('input').setValue('Photographer')
    await checkbox(wrapper, 2).trigger('click')

    expect(lastValue(wrapper)).toEqual(['None of the above'])
    expect(other(wrapper).attributes('aria-checked')).toBe('false')
    expect((other(wrapper).get('input').element as HTMLInputElement).value).toBe('')
  })

  it('unticks the exclusive option when another option or Other is chosen', async () => {
    const wrapper = createWrapper({ modelValue: ['None of the above'] })
    await checkbox(wrapper, 0).trigger('click')
    expect(lastValue(wrapper)).toEqual(['Paddler'])

    await wrapper.setProps({ modelValue: ['None of the above'] })
    await other(wrapper).trigger('click')
    expect(lastValue(wrapper)).toEqual([])
  })

  it('can still be chosen once the most choices are made, and does not count toward them', async () => {
    const wrapper = createWrapper({ maxSelection: 1, modelValue: ['Paddler'] })
    expect(checkbox(wrapper, 1).attributes('aria-disabled')).toBe('true')
    expect(checkbox(wrapper, 2).attributes('aria-disabled')).toBeUndefined()

    await checkbox(wrapper, 2).trigger('click')
    expect(lastValue(wrapper)).toEqual(['None of the above'])
    expect(checkbox(wrapper, 0).attributes('aria-disabled')).toBeUndefined()
  })

  it('leaves the exclusive option out of the counter, which hides when it is chosen alone', async () => {
    const wrapper = createWrapper({ minSelection: 2, modelValue: ['Paddler'] })
    expect(wrapper.text()).toContain('1 selected (min 2)')
    await wrapper.setProps({ modelValue: ['None of the above'] })
    expect(wrapper.text()).not.toContain('selected (min 2)')
  })

  it('leaves answers loaded together alone, such as a stored submission', async () => {
    const wrapper = createWrapper({ modelValue: ['Paddler', 'None of the above'] })
    expect(checkbox(wrapper, 0).attributes('aria-checked')).toBe('true')
    expect(checkbox(wrapper, 2).attributes('aria-checked')).toBe('true')
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })
})

describe('the dropdown with exclusive options', () => {
  function createSelect(modelValue: string[], props = {}) {
    const wrapper = mount(VSelect, {
      props: {
        name: 'role', data: options, multiple: true, optionKey: 'value', emitKey: 'value', modelValue,
        'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }),
        ...props,
      },
      global: { stubs: { Icon: true, UIcon: true }, mocks: { $t: key => key } },
    })
    return wrapper
  }

  it('unticks the other answers when an exclusive option is chosen, and it when another is', async () => {
    const wrapper = createSelect(['Paddler', 'Photographer'])
    ;(wrapper.vm as any).select(options[2])
    expect(lastValue(wrapper)).toEqual(['None of the above'])

    await wrapper.setProps({ modelValue: ['None of the above'] })
    ;(wrapper.vm as any).select(options[1])
    expect(lastValue(wrapper)).toEqual(['Steerer'])
  })

  it('still offers an exclusive option once the most choices are made', () => {
    const wrapper = createSelect(['Paddler'], { maxSelection: 1 })
    const disabled = (wrapper.vm as any).disabledOptionsMap
    expect(disabled.Steerer).toBe(true)
    expect(disabled['None of the above']).toBe(false)
  })
})

describe('the focused selector with exclusive options', () => {
  function createFocused(modelValue: string[], props = {}) {
    const wrapper = mount(FocusedSelectorInput, {
      props: {
        name: 'role', label: 'Role', options, multiple: true, modelValue,
        'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }),
        ...props,
      },
      global: {
        stubs: { InputWrapper: { template: '<div><slot /><slot name="bottom_after_help" /></div>' }, Icon: true },
        mocks: { $t: key => key },
        provide: { form: undefined },
      },
    })
    return wrapper
  }
  const button = (wrapper, name) => wrapper.findAll('button').find(b => b.text().includes(name))

  it('unticks the other answers when an exclusive option is chosen, even at the most choices', async () => {
    const wrapper = createFocused(['Paddler'], { maxSelection: 1 })
    await button(wrapper, 'None of the above').trigger('click')
    expect(lastValue(wrapper)).toEqual(['None of the above'])

    await button(wrapper, 'Steerer').trigger('click')
    expect(lastValue(wrapper)).toEqual(['Steerer'])
  })
})

