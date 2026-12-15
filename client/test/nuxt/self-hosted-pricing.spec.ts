import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useSelfHostedPricing } from '~/composables/useSelfHostedPricing'

const useCatalog = vi.hoisted(() => vi.fn())
mockNuxtImport('usePlanCatalog', () => useCatalog)

describe('self-hosted prices for the plan card and checkout', () => {
  it('updates all amounts when the catalog arrives and derives missing monthly equivalents', () => {
    const tiers = ref<Record<string, Record<string, number>>>({})
    useCatalog.mockReturnValue({ tiers })
    const { yearlyPrice, monthlyPrice, yearlyPricePerMonth } = useSelfHostedPricing()
    const prices = () => [yearlyPrice.value, monthlyPrice.value, yearlyPricePerMonth.value]

    expect(prices()).toEqual([1999, 199, 167])
    tiers.value.self_hosted = { price_yearly: 2399, price_monthly: 240 }
    expect(prices()).toEqual([2399, 240, 200])
    tiers.value.self_hosted.price_yearly_per_month = 199.92
    expect(prices()).toEqual([2399, 240, 199.92])
  })
})
