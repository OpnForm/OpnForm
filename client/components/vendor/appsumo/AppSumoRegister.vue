<template>
  <div
    v-if="hasValidLicense"
    class="p-6 bg-white border shadow-md rounded-md"
  >
    <img
      src="/img/appsumo/as-taco-white-bg.png"
      class="max-w-[60px] mx-auto"
      alt="AppSumo"
    >

    <img
      src="/img/appsumo/as-Select-dark.png"
      class="w-full max-w-[300px] mx-auto"
      alt="AppSumo"
    >

    <p class="mt-6">
      <span class="text-green-600">{{ publicCopy('appsumoLicenseFound') }}</span>
      {{ publicCopy('appsumoFinishRegistration') }}
    </p>
  </div>
  <div
    v-else-if="hasLicenseError"
    class="p-6 bg-white border border-red-500 shadow-md rounded-md"
  >
    <img
      src="/img/appsumo/as-taco-white-bg.png"
      class="max-w-[60px] mx-auto"
      alt="AppSumo"
    >

    <img
      src="/img/appsumo/as-Select-dark.png"
      class="w-full max-w-[300px] mx-auto"
      alt="AppSumo"
    >

    <p class="mt-6">
      <span class="text-red-600">{{ publicCopy('appsumoLicenseInvalid') }}</span>
      {{ publicCopy('appsumoLicenseErrorHelp') }}
    </p>
  </div>
</template>

<script setup>
const route = useRoute()
const { publicCopy } = usePublicSite()
const hasValidLicense = computed(() => Boolean(route.query.appsumo_license))
const hasLicenseError = computed(() => Boolean(route.query.appsumo_error))
</script>
