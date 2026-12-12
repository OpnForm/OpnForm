import { QueryClient, VueQueryPlugin, useQuery } from '@tanstack/vue-query'
import { flushPromises, mount } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { describe, expect, it } from 'vitest'
import AppSumoBilling from '~/components/vendor/appsumo/AppSumoBilling.vue'

mockNuxtImport('useAuth', () => () => ({
  user: () => useQuery({ queryKey: ['user'], enabled: false }),
}))

describe('AppSumo billing', () => {
  it('updates the displayed license when the cached user changes and releases its observer on unmount', async () => {
    const client = new QueryClient()
    const user = (tier: number) => ({ active_license: { meta: { tier } } })
    client.setQueryData(['user'], user(1))
    const wrapper = mount(AppSumoBilling, {
      global: { plugins: [[VueQueryPlugin, { queryClient: client }]], stubs: { UButton: true } },
    })
    expect(wrapper.text()).toContain('tier 1')
    const domains = () => wrapper.findAll('li')[1].find('span').text()
    expect(domains()).toBe('1')
    client.setQueryData(['user'], user(2))
    await flushPromises()
    expect(domains()).toBe('10')
    client.setQueryData(['user'], user(3))
    await flushPromises()
    expect(wrapper.text()).toContain('tier 3')
    expect(wrapper.text()).toContain('75mb')
    expect(domains()).toBe('Unlimited')
    client.setQueryData(['user'], { active_license: null })
    await flushPromises()
    expect(wrapper.text()).toBe('')
    await client.resetQueries({ queryKey: ['user'] })
    await flushPromises()
    expect(wrapper.text()).toBe('')
    const query = client.getQueryCache().find({ queryKey: ['user'] })!
    expect(query.getObserversCount()).toBe(1)
    wrapper.unmount()
    expect(query.getObserversCount()).toBe(0)
    client.clear()
  })
})
