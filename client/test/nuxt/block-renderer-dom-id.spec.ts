import { enableAutoUnmount, mount } from '@vue/test-utils'
import { stringify } from 'devalue'
import { afterEach, expect, it } from 'vitest'
import { ref } from 'vue'
import { getNuxtClientPayload } from '#app/composables/payload'
import BlockRenderer from '~/components/open/forms/BlockRenderer.vue'

enableAutoUnmount(afterEach)

it('keeps the original block id while Nuxt reads its payload from the script', async ({ onTestFinished }) => {
  const block = {
    type: 'nf-text',
    id: '__NUXT_DATA__',
    name: 'Intro',
    content: '<p>Hello</p>',
    align: 'left',
  }
  const host = document.createElement('div')
  document.body.append(host)
  onTestFinished(() => host.remove())

  const wrapper = mount(BlockRenderer, {
    attachTo: host,
    props: {
      block,
      formManager: {
        config: ref({ properties: [block] }),
        form: undefined,
        strategy: ref({}),
        darkMode: ref(false),
      },
    },
    global: { stubs: { USkeleton: true, LazyEmbedMedia: true } },
  })

  expect(wrapper.get('.nf-text').attributes('id')).toBe(block.id)
  await expect(getNuxtClientPayload()).resolves.toEqual({})

  const script = document.createElement('script')
  script.type = 'application/json'
  script.id = block.id
  script.dataset.ssr = 'true'
  script.textContent = stringify({ prerenderedAt: 123 })
  host.append(script)

  await expect(getNuxtClientPayload()).resolves.toMatchObject({ prerenderedAt: 123 })
})
