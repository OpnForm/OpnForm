import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ref } from 'vue'
import BlockRenderer from '~/components/open/forms/BlockRenderer.vue'

describe('BlockRenderer custom code', () => {
  it.each([
    { context: 'default', allow: undefined, disable: false, renders: false },
    { context: 'public origin denied', allow: false, disable: false, renders: false },
    { context: 'authorized public origin', allow: true, disable: false, renders: true },
    { context: 'preview override', allow: true, disable: true, renders: false },
  ])('controls HTML rendering in $context', ({ allow, disable, renders }) => {
    const block = { type: 'nf-code', id: 'code', content: '<p data-custom-block>Custom content</p>' }
    const wrapper = mount(BlockRenderer, {
      props: {
        block,
        formManager: { config: ref({ properties: [block] }) },
      },
      global: {
        provide: {
          ...(allow === undefined ? {} : { allowCustomCodeExecution: ref(allow) }),
          disableCustomCodeExecution: disable,
        },
      },
    })

    expect(wrapper.find('[data-custom-block]').exists()).toBe(renders)
    wrapper.unmount()
  })
})
