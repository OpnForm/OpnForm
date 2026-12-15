<template>
  <section class="bg-white">
    <div class="px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto pb-9 sm:pb-28">
      <div class="max-w-lg mx-auto text-center">
        <h2 class="font-semibold text-neutral-950">
          {{ publicCopy('trustedByTeamsWorldwide') }}
        </h2>
        <p
          class="text-base mt-4 leading-7 font-normal text-neutral-600"
        >
          {{ publicCopy('joinThousandsOfCompaniesAndCreatorsUsing') }}
        </p>
      </div>

      <SiteLogoStrip class="mt-7 sm:mt-16" />
    </div>
  </section>
</template>

<script setup>
const { publicCopy } = usePublicSite()
</script>
