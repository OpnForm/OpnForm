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
})
