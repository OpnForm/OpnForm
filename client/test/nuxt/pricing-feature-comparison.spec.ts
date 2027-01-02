import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('~/composables/useBillingUpsell.js', () => ({
  useBillingUpsell: () => ({
    getTierDisplayName: (plan: string) => plan,
    getPlanPrice: (plan: string, yearly: boolean) => {
      const prices = {
        free: [0, 0],
        pro: [29, 25],
        business: [79, 67],
        enterprise: [250, 220],
      }
      return prices[plan][yearly ? 1 : 0]
    },
  }),
}))

import FeatureComparison from '~/components/pages/pricing/FeatureComparison.vue'

describe('pricing feature comparison', () => {
  it('shows yearly monthly equivalents by default and follows billing changes in both directions', async () => {
    const wrapper = mount(FeatureComparison, {
      global: { stubs: { Icon: true } },
    })
    const plans = () => wrapper.findAll('th[scope="col"] > div:first-child').map(label => label.text())
    const prices = () => wrapper.findAll('th[scope="col"] > div:last-child').map(price => price.text())

    expect(plans()).toEqual(['free', 'pro', 'business', 'enterprise'])

    expect(prices()).toEqual(['$0', '$25/mo', '$67/mo', '$220/mo'])
    expect(wrapper.text()).toContain('Monthly equivalent, billed once a year.')

    await wrapper.setProps({ yearly: false })
    expect(prices()).toEqual(['$0', '$29/mo', '$79/mo', '$250/mo'])
    expect(wrapper.text()).toContain('Monthly prices.')

    await wrapper.setProps({ yearly: true })
    expect(prices()).toEqual(['$0', '$25/mo', '$67/mo', '$220/mo'])
    expect(wrapper.text()).toContain('Monthly equivalent, billed once a year.')
    wrapper.unmount()
  })
})
