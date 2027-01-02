<template>
  <section class="bg-white px-4 sm:px-8 lg:px-12">
    <div
      class="mx-auto grid max-w-336 items-center gap-7 rounded-3xl bg-linear-to-br from-neutral-950 via-neutral-900 to-neutral-950 px-5 py-8 shadow-2xl sm:gap-12 sm:rounded-4xl sm:px-8 sm:py-10 lg:p-14 xl:py-24"
      :class="split ? 'xl:grid-cols-2 xl:gap-x-16 xl:px-35' : 'text-center'"
    >
      <div :class="split ? 'max-w-124' : 'mx-auto max-w-3xl'">
        <span class="font-medium text-blue-400">{{ publicCopy('integrations') }}</span>
        <SiteSectionTitle inverse class="my-4">
          {{ title }}
        </SiteSectionTitle>
        <p class="text-base leading-6 text-pretty text-neutral-400 sm:leading-7">
          {{ description || publicCopy('opnformFitsIntoYourWorkflowConnectTo') }}
        </p>
      </div>
      <SiteIntegrationLogos
        :expanded="split"
        class="w-full justify-self-center"
        :class="split ? 'order-last xl:order-none xl:row-span-2 xl:justify-self-end' : 'md:max-w-166'"
      />
      <SiteButton
        :to="publicPath({ name: 'integrations' })"
        :label="publicCopy('exploreAllIntegrations')"
        trailing-icon="i-heroicons-arrow-up-right-20-solid"
        :class="split ? 'self-start justify-self-start' : 'justify-self-center'"
      />
    </div>
  </section>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, default: '' },
  split: Boolean,
})

const { publicCopy, publicPath } = usePublicSite()
</script>
