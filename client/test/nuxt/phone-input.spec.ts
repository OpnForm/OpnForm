import { describe, expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import PhoneInput from '../../components/forms/heavy/PhoneInput.vue'

describe('PhoneInput', () => {
  const createWrapper = (props = {}) => {
    return mount(PhoneInput, {
      props: {
        name: 'phone',
        label: 'Phone',
        modelValue: null,
        ...props,
      },
      global: {
        stubs: {
          InputWrapper: {
            template: '<div><slot name="label" /><slot /></div>',
          },
          VSelect: true,
          CountryFlag: true,
        },
        provide: {
          form: undefined,
        },
      },
    })
  }

  const typeNumber = async (wrapper: ReturnType<typeof createWrapper>, digits: string) => {
    await wrapper.find('input[type="text"]').setValue(digits)
    await flushPromises()
  }

  const lastEmittedValue = (wrapper: ReturnType<typeof createWrapper>) => {
    return wrapper.emitted('update:modelValue')?.at(-1)?.[0]
  }

  it('keeps a number as typed when its country is detected from the area code', async () => {
    const wrapper = createWrapper()

    await typeNumber(wrapper, '6045550142')

    expect(lastEmittedValue(wrapper)).toBe('CA+16045550142')
    expect((wrapper.find('input[type="text"]').element as HTMLInputElement).value).toBe('6045550142')
  })

  it('takes the country from the area code, for every country of the +1 region', async () => {
    const wrapper = createWrapper()

    await typeNumber(wrapper, '2422422422')

    expect(lastEmittedValue(wrapper)).toBe('BS+12422422422')
    expect((wrapper.find('input[type="text"]').element as HTMLInputElement).value).toBe('2422422422')
  })

  it('takes the country from any of its area codes', async () => {
    const wrapper = createWrapper()

    await typeNumber(wrapper, '8095550123')

    expect(lastEmittedValue(wrapper)).toBe('DO+18095550123')
  })

  it('accepts a Cayman Islands number, whose calling code is +1', async () => {
    const wrapper = createWrapper()

    await typeNumber(wrapper, '3459491234')

    expect(lastEmittedValue(wrapper)).toBe('KY+13459491234')
    expect((wrapper.find('input[type="text"]').element as HTMLInputElement).value).toBe('3459491234')
  })

  it('lets digits be deleted from such a number', async () => {
    const wrapper = createWrapper()
    await typeNumber(wrapper, '2422422422')

    await typeNumber(wrapper, '242242')

    expect(lastEmittedValue(wrapper)).toBe('BS+1242242')
    expect((wrapper.find('input[type="text"]').element as HTMLInputElement).value).toBe('242242')
  })

  it('shows an example number of the selected country when it has no placeholder', async () => {
    const wrapper = createWrapper({ placeholder: '' })
    await flushPromises()
    const input = () => wrapper.find('input[type="text"]').element as HTMLInputElement

    expect(input().placeholder).toBe('(201) 555-0123')

    await typeNumber(wrapper, '6045550142')

    expect(input().placeholder).toBe('(506) 234-5678')
  })

  it('shows the field\'s own placeholder', async () => {
    const wrapper = createWrapper({ placeholder: 'Mobile number' })
    await flushPromises()

    expect((wrapper.find('input[type="text"]').element as HTMLInputElement).placeholder).toBe('Mobile number')
  })
})
