import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import RatingInput from '~/components/forms/heavy/RatingInput.vue'

describe('RatingInput keyboard navigation', () => {
  it('keeps a tab stop when the editor removes the previously focused star', async () => {
    const wrapper = mount(RatingInput, {
      props: { name: 'rating', modelValue: 0, numberOfStars: 5 },
      global: {
        mocks: { $t: (key: string) => key },
        stubs: { InputWrapper: { template: '<div><slot /></div>' }, Icon: true },
      },
    })

    await wrapper.findAll('button')[4].trigger('focus')
    await wrapper.setProps({ numberOfStars: 3 })

    expect(wrapper.findAll('button[tabindex="0"]')).toHaveLength(1)
    wrapper.unmount()
  })

  it('keeps the native buttons for custom images, characters and fallback stars', async () => {
    const wrapper = mount(RatingInput, {
      props: {
        name: 'rating', modelValue: 0, numberOfStars: 3,
        ratingImage: ['/test-first.png'], ratingIcon: ['A', 'B'],
      },
      global: {
        mocks: { $t: (key: string) => key },
        stubs: { InputWrapper: { template: '<div><slot /></div>' }, Icon: true },
      },
    })
    const buttons = wrapper.findAll('button')
    expect(buttons).toHaveLength(3)
    expect(buttons[0].get('img').attributes('src')).toBe('/test-first.png')
    expect(buttons[1].text()).toBe('B')
    expect(buttons[2].find('icon-stub').exists()).toBe(true)
    await buttons[1].trigger('click')
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([2])
    await wrapper.setProps({ disabled: true })
    expect(buttons.every(button => button.element.disabled)).toBe(true)
    wrapper.unmount()
  })
})
