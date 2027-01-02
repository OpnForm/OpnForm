import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import FlatSelectInput from '../../components/forms/core/FlatSelectInput.vue'

const options = [{ name: 'Paddler', value: 'Paddler' }, { name: 'Steerer', value: 'Steerer' }]

function createWrapper(props = {}) {
  const wrapper = mount(FlatSelectInput, {
    props: {
      name: 'role',
      label: 'Role',
      options,
      allowCreation: true,
      modelValue: null,
      'onUpdate:modelValue': (value) => wrapper.setProps({ modelValue: value }),
      ...props,
    },
    global: {
      stubs: {
        InputWrapper: { template: '<div><slot /></div>' },
        UTooltip: { template: '<div><slot /></div>' },
        Icon: true,
      },
      mocks: { $t: key => key },
      provide: { form: undefined },
    },
  })
  return wrapper
}

const other = wrapper => wrapper.get('[data-testid="flat-select-other"]')
const lastValue = wrapper => wrapper.emitted('update:modelValue')?.at(-1)?.[0]

describe('FlatSelectInput "Other" choice', () => {
  it('is not offered unless the field allows creation', () => {
    const wrapper = createWrapper({ allowCreation: false })
    expect(wrapper.find('[data-testid="flat-select-other"]').exists()).toBe(false)
  })

  it('answers a single choice with the typed text, until an option is picked', async () => {
    const wrapper = createWrapper()
    await other(wrapper).get('input').setValue('  Photographer ')
    expect(lastValue(wrapper)).toBe('Photographer')
    expect(other(wrapper).attributes('aria-checked')).toBe('true')

    await wrapper.findAll('[role="radio"]')[1].trigger('click')
    expect(lastValue(wrapper)).toBe('Steerer')
    expect(other(wrapper).attributes('aria-checked')).toBe('false')
  })

  it('leaves a chosen "Other" without text unanswered', async () => {
    const wrapper = createWrapper({ modelValue: 'Paddler' })
    await other(wrapper).trigger('click')
    expect(lastValue(wrapper)).toBe(null)
    expect(other(wrapper).attributes('aria-checked')).toBe('true')
  })

  it('adds the typed text to the options chosen, and takes it out when unchecked', async () => {
    const wrapper = createWrapper({ multiple: true, modelValue: ['Paddler'] })
    await other(wrapper).get('input').setValue('Photographer')
    expect(lastValue(wrapper)).toEqual(['Paddler', 'Photographer'])

    await wrapper.findAll('[role="checkbox"]')[1].trigger('click')
    expect(lastValue(wrapper)).toEqual(['Paddler', 'Photographer', 'Steerer'])
    expect(other(wrapper).attributes('aria-checked')).toBe('true')

    await other(wrapper).trigger('click')
    expect(lastValue(wrapper)).toEqual(['Paddler', 'Steerer'])
    expect(other(wrapper).attributes('aria-checked')).toBe('false')
  })

  it('shows a saved answer that is not an option in "Other"', () => {
    const wrapper = createWrapper({ modelValue: 'Photographer' })
    expect(other(wrapper).attributes('aria-checked')).toBe('true')
    expect((other(wrapper).get('input').element as HTMLInputElement).value).toBe('Photographer')
  })

  it('does not offer "Other" once the most choices are made', () => {
    const wrapper = createWrapper({ multiple: true, maxSelection: 1, modelValue: ['Paddler'] })
    expect(other(wrapper).attributes('aria-disabled')).toBe('true')
    expect(other(wrapper).get('input').attributes('disabled')).toBeDefined()
  })
})
