export function useSelfHostedPricing() {
  const { tiers } = usePlanCatalog()
  const plan = computed(() => tiers.value.self_hosted)

  const yearlyPrice = computed(() => plan.value?.price_yearly ?? 1999)
  const monthlyPrice = computed(() => plan.value?.price_monthly ?? 199)
  const yearlyPricePerMonth = computed(() => plan.value?.price_yearly_per_month ?? Math.round(yearlyPrice.value / 12))

  return { yearlyPrice, monthlyPrice, yearlyPricePerMonth }
}
