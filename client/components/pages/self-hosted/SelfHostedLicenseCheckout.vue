<template>
  <div class="mx-auto w-full max-w-lg overflow-hidden rounded-3xl border border-blue-950/10 bg-white text-left shadow-[0_20px_60px_-24px_rgba(29,78,216,0.3)]">
    <div class="relative isolate flex items-center justify-between gap-3 overflow-hidden bg-linear-to-br from-slate-950 via-[#122d64] to-blue-700 px-5 py-5 text-white sm:px-7 sm:py-6">
      <div>
        <h2 class="text-xl font-semibold tracking-tight !text-white sm:text-2xl">
          {{ publicCopy('enterpriseLicense') }}
        </h2>
        <p class="mt-1 text-sm leading-5 text-blue-100">
          {{ publicCopy('oneLicensePerSelfHostedInstance') }}
        </p>
      </div>
      <svg
        aria-hidden="true"
        viewBox="0 0 90 84"
        class="w-16 shrink-0 drop-shadow-lg sm:w-20"
        stroke-linejoin="round"
        stroke-width="1.25"
        stroke="#c4ddff"
      >
        <g v-for="offset in [30, 15, 0]" :key="offset" :transform="'translate(0 ' + offset + ')'">
          <path d="M5 19 44 2 84 19 44 37Z" :fill="offset === 0 ? '#d9e8ff' : '#6898fd'" />
          <path d="M5 19 44 37V48L5 30Z" fill="#3269d8" />
          <path d="M44 37 84 19V30L44 48Z" fill="#163a9b" />
          <path d="M53 39 61 35" stroke="#80efcf" stroke-width="2.8" stroke-linecap="round" />
        </g>
        <path d="M32 19 44 13 56 19 44 25Z" fill="#4284ff" stroke="none" />
      </svg>
    </div>

    <fieldset class="min-w-0 p-5 sm:p-7" :disabled="isLoading" :aria-label="publicCopy('enterpriseLicense')">
      <MonthlyYearlySelector v-model="isYearly" block :show-savings-badge="false" />

      <div class="mt-5" aria-live="polite" aria-atomic="true">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <p class="flex items-baseline gap-1 whitespace-nowrap">
            <span class="text-[clamp(1.75rem,8vw,2.25rem)] leading-tight font-semibold tracking-tight text-neutral-950">
              {{ formatPublicUsd(monthlyDisplayPrice) }}
            </span>
            <span class="text-sm font-medium text-neutral-600">{{ publicCopy('mo') }}</span>
          </p>
          <span v-if="isYearly && yearlyDiscount" class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-emerald-800">
            {{ yearlyDiscount }}
          </span>
        </div>
        <p class="mt-1 text-sm leading-5 text-neutral-600">{{ billingSummary }}</p>
      </div>

      <form class="mt-5 grid gap-3" @submit.prevent="startCheckout">
        <TextInput
          name="billingEmail"
          :form="checkoutForm"
          :label="publicCopy('billingEmail')"
          native-type="email"
          autocomplete="email"
          :placeholder="publicCopy('youCompanyCom')"
          :required="true"
        />
        <UAlert
          v-if="errorMessage"
          color="error"
          variant="subtle"
          icon="i-heroicons-exclamation-triangle"
          :description="errorMessage"
        />
        <UButton
          type="submit"
          block
          size="lg"
          icon="i-heroicons-lock-closed"
          :loading="isLoading"
          :disabled="!checkoutForm.billingEmail || isLoading"
          class="min-h-12 rounded-xl text-base font-semibold"
          :ui="{ label: 'whitespace-normal' }"
          :label="publicCopy('continueToStripe')"
        />
      </form>
      <p class="mt-3 text-center text-sm leading-5 text-pretty text-neutral-600">
        {{ publicCopy('licenseCheckEmail') }}
      </p>
    </fieldset>
  </div>
</template>

<script setup>
const { publicCopy, formatPublicUsd, publicFormatLocale, publicLocale, publicRequestOptions } = usePublicSite()

const alert = useAlert()
const { yearlyPrice, monthlyPrice, yearlyPricePerMonth } = useSelfHostedPricing()

const isYearly = ref(true)
const isLoading = ref(false)
const errorMessage = ref("")
const checkoutForm = useForm({
  billingEmail: "",
})

const monthlyDisplayPrice = computed(() => isYearly.value ? yearlyPricePerMonth.value : monthlyPrice.value)
const yearlyDiscount = computed(() => {
  const fullYear = monthlyPrice.value * 12
  if (fullYear <= yearlyPrice.value) return null
  return new Intl.NumberFormat(publicFormatLocale.value, { style: 'percent' }).format((yearlyPrice.value - fullYear) / fullYear)
})

const billingSummary = computed(() => {
  if (isYearly.value) {
    return publicCopy('licenseBilledYearly', { price: formatPublicUsd(yearlyPrice.value) })
  }

  return publicCopy('licenseBilledMonthly', { price: formatPublicUsd(monthlyPrice.value) })
})

function startCheckout() {
  if (!checkoutForm.billingEmail || isLoading.value) return

  isLoading.value = true
  errorMessage.value = ""
  const licenseApiUrl = useRuntimeConfig().public.licenseApiEndpoint

  $fetch(`${licenseApiUrl}/licenses/create`, {
    ...publicRequestOptions(),
    method: "POST",
    body: {
      billingEmail: checkoutForm.billingEmail,
      plan: "self_hosted",
      period: isYearly.value ? "yearly" : "monthly",
    },
  }).then((response) => {
    window.location.href = response.checkoutUrl
  }).catch((error) => {
    const fieldError = error?.data?.errors?.billingEmail?.[0]
    const apiError = publicLocale.value === 'en' && (error?.data?.error || error?.data?.message)
    errorMessage.value = fieldError || apiError || publicCopy('licenseCheckoutFailed')
    alert.error(errorMessage.value)
  }).finally(() => {
    isLoading.value = false
  })
}
</script>
