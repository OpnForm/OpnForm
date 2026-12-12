import { mount, RouterLinkStub } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { nextTick, ref } from 'vue'
import { expect, it, vi } from 'vitest'
import TemplatesSlider from '~/components/pages/welcome/TemplatesSlider.vue'

const templates = ref<{ slug: string }[]>()
const list = vi.fn(() => ({ data: templates }))
mockNuxtImport('useTemplates', () => () => ({ list }))
mockNuxtImport('usePublicSite', () => () => ({ publicCopy: (key: string) => key }))

it('renders templates as they load and keeps the catalog link available', async () => {
  const wrapper = mount(TemplatesSlider, {
    global: { stubs: { SingleTemplate: true, NuxtLink: RouterLinkStub } },
  })
  expect(list).toHaveBeenCalledWith({ params: { limit: 10 } })
  await nextTick()
  expect(wrapper.getComponent(RouterLinkStub).props('to')).toEqual({ name: 'templates' })
  expect(wrapper.findAll('single-template-stub')).toHaveLength(0)
  templates.value = [{ slug: 'feedback' }, { slug: 'contact' }]
  await nextTick()
  expect(wrapper.findAll('single-template-stub')).toHaveLength(2)
  templates.value = []
  await nextTick()
  expect(wrapper.findAll('single-template-stub')).toHaveLength(0)
  expect(wrapper.getComponent(RouterLinkStub).props('to')).toEqual({ name: 'templates' })
  wrapper.unmount()
})
