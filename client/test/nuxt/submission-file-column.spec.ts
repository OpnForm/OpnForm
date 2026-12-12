import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'
import OpenFile from '~/components/open/tables/components/OpenFile.vue'
import OpenSelect from '~/components/open/tables/components/OpenSelect.vue'

it('renders answers with a reused multi-select ID without treating choices as attachments', async () => {
  const value = ['Option A']
  const choices = mount(OpenSelect, { props: { property: { type: 'multi_select' }, value } })
  expect(choices.text()).toContain('Option A')
  const files = mount(OpenFile, { props: { value }, global: { stubs: { UModal: true } } })
  expect(files.find('.open-file').exists()).toBe(false)
  const attachment = { file_name: 'note.txt', file_url: '/note.txt' }
  await files.setProps({ value: [null, 'Option A', attachment] })
  expect(files.findAll('a')).toHaveLength(1)
  expect(files.get('a').attributes('href')).toBe('/note.txt')
  expect(files.get('a').text()).toBe('note.txt')
  files.unmount()
  choices.unmount()
})
