import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'
import OpenRichText from '~/components/open/tables/components/OpenRichText.vue'

it('sanitizes the rich text column even when the same ID now holds plain text', async () => {
  const wrapper = mount(OpenRichText, { props: { value: '<strong>Formatted</strong>' } })
  await nextTick()
  expect(wrapper.get('strong').text()).toBe('Formatted')
  await wrapper.setProps({ value: '<p onclick="unused()">Plain text</p><script>unused()</script>' })
  expect(wrapper.get('p').text()).toBe('Plain text')
  expect(wrapper.find('script').exists()).toBe(false)
  expect(wrapper.get('p').attributes('onclick')).toBeUndefined()
  wrapper.unmount()
})
