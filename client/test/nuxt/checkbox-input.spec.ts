import { describe, expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import CheckboxInput from '../../components/forms/core/CheckboxInput.vue'

describe('CheckboxInput', () => {
  const createWrapper = (props = {}, options = {}) => {
    return mount(CheckboxInput, {
      ...options,
      props: {
        name: 'terms',
        label: 'I accept the terms',
        modelValue: false,
        ...props,
      },
      global: {
        stubs: {
          InputWrapper: {
            props: ['inputStyle'],
            template: '<div :style="inputStyle"><slot name="label" /><slot /><slot name="help" /><slot name="error" /></div>',
          },
          Icon: true,
        },
        provide: {
          form: undefined,
        },
      },
    })
  }

  it('associates the visible label with the checkbox input', () => {
    const wrapper = createWrapper({ id: 'terms-checkbox' })

    const input = wrapper.find('input[type="checkbox"]')
    const labels = wrapper.findAll('label')
    const visibleLabel = labels.find(label => label.text().includes('I accept the terms'))

    expect(input.attributes('id')).toBe('terms-checkbox')
    expect(visibleLabel?.attributes('for')).toBe('terms-checkbox')
  })

  it('falls back to the field name when no id is provided', () => {
    const wrapper = createWrapper()

    const input = wrapper.find('input[type="checkbox"]')
    const labels = wrapper.findAll('label')
    const visibleLabel = labels.find(label => label.text().includes('I accept the terms'))

    expect(input.attributes('id')).toBe('terms')
    expect(visibleLabel?.attributes('for')).toBe('terms')
  })

  it('toggles the checkbox when the help text is clicked', async () => {
    const wrapper = createWrapper({ help: 'Tick to confirm' }, { attachTo: document.body })

    await wrapper.find('.field-help').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([true])
  })

  it('opens a link in the help text without toggling the checkbox', async () => {
    const wrapper = createWrapper({ help: 'Read the <a href="#terms">terms</a>' }, { attachTo: document.body })

    await wrapper.find('.field-help a').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('update:modelValue')?.some(([value]) => value === true)).toBeFalsy()
  })

  it('does not toggle a disabled checkbox from the help text', async () => {
    const wrapper = createWrapper({ help: 'Tick to confirm', disabled: true }, { attachTo: document.body })

    await wrapper.find('.field-help').trigger('click')
    await flushPromises()
    expect(wrapper.emitted('update:modelValue')?.some(([value]) => value === true)).toBeFalsy()
  })
})
