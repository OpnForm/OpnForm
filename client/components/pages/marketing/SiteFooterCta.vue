<template>
  <section class="relative px-4 sm:px-8 lg:px-12">
    <div class="max-w-336 mx-auto">
      <div
        class="relative rounded-3xl sm:rounded-4xl overflow-hidden bg-linear-to-br from-blue-600 via-blue-700 to-blue-800 pt-6 sm:pt-10 lg:pt-14 xl:pt-24 pl-5 sm:pl-8 md:pl-10 lg:pl-14 xl:pl-35"
      >
        <img
          src="/img/pages/welcome/powerForm-bg.webp"
          loading="lazy" decoding="async" width="1000" height="1000" alt="" aria-hidden="true"
          class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-30"
        />
        <div class="grid lg:grid-cols-2 relative z-10">
          <div
            class="text-white relative z-20 pr-5 sm:pr-10 md:pr-0 pb-5 sm:pb-10 lg:pb-14 xl:pb-24"
          >
            <SiteSectionTitle inverse class="max-w-xl">
              {{ publicCopy('powerfulFormsForEveryone') }}
            </SiteSectionTitle>
            <p
              class="mt-3 text-base leading-6 sm:mt-6 sm:text-lg sm:leading-7 font-normal text-white/80 max-w-xl"
            >
              {{ publicCopy('startFreeWithUnlimitedSubmissionsUpgradeWhen') }}
            </p>

            <div class="mt-5 sm:mt-8">
              <SiteButton
                inverse
                :to="showPricing ? publicPath({ name: 'pricing' }) : createFormPath"
                :label="showPricing ? publicCopy('viewPricing') : publicCopy('getStartedItSFree')"
                trailing-icon="i-heroicons-arrow-up-right-20-solid"
              />
            </div>

            <div
              class="my-5 sm:my-8 lg:my-12 flex flex-wrap items-center gap-2 sm:gap-6 text-sm sm:text-base font-medium leading-7 text-white/90"
            >
              <div
                v-for="key in ['freeForever', 'noPerResponseFees', 'fairPricingForGrowingTeams']"
                :key="key"
                class="flex items-center gap-2"
              >
                <UIcon name="i-heroicons-check-20-solid" class="size-5 shrink-0" aria-hidden="true" />
                <span>{{ publicCopy(key) }}</span>
              </div>
            </div>
            <div
              class="text-sm leading-5 font-medium text-white/90"
            >
              {{ publicCopy('openSourceSecureAndTrustedByTeams') }}
            </div>
            <SiteLogoStrip class="mt-5 justify-start brightness-0 invert" />
          </div>

          <div class="hidden items-end justify-end sm:flex sm:pl-10">
            <img
              src="/img/pages/welcome/product-cover-half.webp"
              loading="lazy" decoding="async" width="748" height="844"
              :alt="publicCopy('productScreenshot')"
              class="h-auto w-full max-w-128.25"
            />
          </div>
        </div>
      </div>

      <div
        v-if="showPricing"
        class="max-w-266 mx-auto pt-9 sm:pt-28 pb-8 sm:pb-16 border-b border-neutral-200"
      >
        <div class="grid md:grid-cols-2 gap-4">
          <div class="md:max-w-lg">
            <SiteSectionTitle>
              {{ publicCopy('buildYourFirstFormToday') }}
            </SiteSectionTitle>
            <p
              class="mt-3 text-base leading-6 sm:mt-4 sm:text-lg sm:leading-7 font-normal text-neutral-600"
            >
              {{ publicCopy('publicFooterCreateDescription') }}
            </p>
          </div>

          <SiteActions class="md:justify-end max-sm:flex-col-reverse">
            <SiteButton
              :to="publicPath({ name: 'pricing' })"
              :label="publicCopy('viewPricing')"
              variant="outline"
              color="neutral"
            />
            <SiteButton
              :to="createFormPath"
              :label="publicCopy('getStartedItSFree')"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
            />
          </SiteActions>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
defineProps({
  showPricing: { type: Boolean, default: true },
})

const { publicCopy, publicPath } = usePublicSite()
const { isAuthenticated } = useIsAuthenticated()
const createFormPath = computed(() => publicPath({ name: isAuthenticated.value ? 'forms-create' : 'forms-create-guest' }))
</script>
