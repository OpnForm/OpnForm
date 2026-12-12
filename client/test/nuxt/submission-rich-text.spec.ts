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

it('limits historical rich text to formatted text and links without remote media', async () => {
  const wrapper = mount(OpenRichText, {
    props: { value: '<p style="color: red; background-image: url(https://external.example/file)">Note</p><img src="https://external.example/photo"><video poster="https://external.example/poster"></video>' },
  })
  await nextTick()
  expect(wrapper.get('p').text()).toBe('Note')
  expect(wrapper.get('p').element.style.color).toBe('red')
  expect(wrapper.html()).not.toContain('external.example')
  wrapper.unmount()
})

it('keeps links to both supported Notion hosts without opening other custom links', async () => {
  const links = [
    'notion://www.notion.so/page', 'notion://notion.so/page?view=1#notes',
    'https://example.test', 'mailto:test@example.test', 'tel:1234', '/forms/first',
  ]
  const blocked = [
    'notion://other.test/page', 'notion://notion.so.other.test/page',
    'notion://notion.so@other.test/page', 'unknown://notion.so/page', 'javascript:void(0)',
  ]
  const value = [...links, ...blocked].map(url => `<a href="${url}">Link</a>`).join('')
  const wrapper = mount(OpenRichText, { props: { value } })
  await nextTick()
  const rendered = wrapper.findAll('a[href]')
  expect(rendered.map(link => link.attributes('href'))).toEqual(links)
  for (const link of rendered) {
    expect(link.attributes('target')).toBe('_blank')
    expect(link.attributes('rel')).toContain('noopener')
  }
  wrapper.unmount()
})
