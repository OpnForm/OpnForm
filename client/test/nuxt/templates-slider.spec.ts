import { mount, RouterLinkStub } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { nextTick, ref } from 'vue'
import { expect, it, vi } from 'vitest'
import TemplatesSlider from '~/components/pages/welcome/TemplatesSlider.vue'

const templates = ref<{ slug: string }[]>()
const loading = ref(true)
const catalog = vi.fn(() => ({ data: templates, isPending: loading }))
mockNuxtImport('useTemplates', () => () => ({ catalog }))
mockNuxtImport('usePublicSite', () => () => ({ publicCopy: (key: string) => key }))

it('renders the industry template grid through loading, populated and empty states', async () => {
  const wrapper = mount(TemplatesSlider, {
    global: {
      stubs: { SingleTemplate: true, TemplateCardSkeleton: true, NuxtLink: RouterLinkStub },
    },
  })
  expect(catalog).toHaveBeenCalledWith({ limit: 6 })
  await nextTick()
  expect(wrapper.getComponent(RouterLinkStub).props('to')).toEqual({ name: 'templates' })
  expect(wrapper.findAll('template-card-skeleton-stub')).toHaveLength(6)
  expect(wrapper.findAll('single-template-stub')).toHaveLength(0)

  templates.value = [{ slug: 'feedback' }, { slug: 'contact' }]
  loading.value = false
  await nextTick()
  expect(wrapper.findAll('template-card-skeleton-stub')).toHaveLength(0)
  expect(wrapper.findAll('single-template-stub')).toHaveLength(2)

  templates.value = []
  await nextTick()
  expect(wrapper.findAll('single-template-stub')).toHaveLength(0)
  expect(wrapper.getComponent(RouterLinkStub).props('to')).toEqual({ name: 'templates' })
  wrapper.unmount()
})
