import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'
import OpenUrl from '~/components/open/tables/components/OpenUrl.vue'
import OpenFile from '~/components/open/tables/components/OpenFile.vue'
import OpenSelect from '~/components/open/tables/components/OpenSelect.vue'

it('renders answers with a reused multi-select ID without treating choices as attachments', async () => {
  const value = ['Option A']
  const choices = mount(OpenSelect, { props: { property: { type: 'multi_select' }, value } })
  expect(choices.text()).toContain('Option A')
  const files = mount(OpenFile, { props: { value }, global: { stubs: { UModal: true } } })
  expect(files.find('.open-file').exists()).toBe(false)
  const attachment = { file_name: 'note.txt', file_url: '/api/open/forms/1/submissions/file/note.txt?signature=example&expires=1000' }
  await files.setProps({ value: [null, 'Option A', attachment] })
  expect(files.findAll('a')).toHaveLength(1)
  expect(files.get('a').attributes('href')).toBe(attachment.file_url)
  expect(files.get('a').text()).toBe('note.txt')
  files.unmount()
  choices.unmount()
})

it('renders signed URL uploads as files and plain URLs as links', async () => {
  const attachment = { file_name: 'note.txt', file_url: '/api/forms/42/submissions/file/note.txt?signature=example&expires=1000' }
  const cell = mount(OpenUrl, {
    props: { property: { type: 'url', file_upload: true }, value: [attachment] },
    global: { stubs: { UModal: true } },
  })
  expect(cell.findComponent(OpenFile).exists()).toBe(true)
  expect(cell.get('a').attributes('href')).toBe(attachment.file_url)
  expect(cell.get('a').text()).toBe(attachment.file_name)
  await cell.setProps({ property: { type: 'url' }, value: 'https://example.test' })
  expect(cell.get('a').attributes('href')).toBe('https://example.test')
  expect(cell.get('a').text()).toBe('https://example.test')
  cell.unmount()
})

it('keeps legacy upload names visible after a URL field becomes a plain link', () => {
  const cell = mount(OpenUrl, { props: { property: { type: 'url' }, value: ['first.pdf', 'second.pdf'] } })
  expect(cell.text()).toContain('first.pdf')
  expect(cell.text()).toContain('second.pdf')
  expect(cell.find('a').exists()).toBe(false)
  cell.unmount()
})

it.each([true, false])('does not preview respondent-provided image URLs in URL fields (upload %s)', (file_upload) => {
  const attachment = { file_name: 'image.png', file_url: 'https://external.example/forms/42/submissions/file/image.png?signature=example&expires=1000' }
  const cell = mount(OpenUrl, {
    props: { property: { type: 'url', file_upload }, value: [attachment] },
    global: { stubs: { UModal: true } },
  })
  expect(cell.findComponent(OpenFile).exists()).toBe(false)
  expect(cell.find('img, a').exists()).toBe(false)
  cell.unmount()
})

it('rejects external previews in historical upload columns', () => {
  const attachment = { file_name: 'image.png', file_url: 'https://external.example/forms/42/submissions/file/image.png?signature=example&expires=1000' }
  const cell = mount(OpenFile, { props: { value: [attachment] }, global: { stubs: { UModal: true } } })
  expect(cell.find('.open-file-img, .open-file').exists()).toBe(false)
  cell.unmount()
})
