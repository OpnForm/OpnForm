<template>
  <section class="border-b border-blue-100 bg-linear-to-b from-white to-blue-50/70 px-4 py-8 sm:px-8 sm:py-14 lg:px-12">
    <div class="mx-auto grid max-w-7xl items-center gap-5 sm:gap-8 lg:grid-cols-2 lg:gap-12">
      <SiteHero split class="min-w-0">
        <template #eyebrow><slot name="eyebrow" /></template>
        <template #title>{{ title }}</template>
        <template #description>{{ description }}</template>
        <template #actions><slot name="actions" /></template>
        <SiteHostingBadge class="mt-4 sm:mt-6">OpnForm Cloud · {{ publicCopy('enterpriseParisLabel') }}</SiteHostingBadge>
      </SiteHero>
      <img
        :src="`${image}-1024.webp`"
        :srcset="widths.map(width => `${image}-${width}.webp ${width}w`).join(', ')"
        sizes="(min-width: 1280px) 600px, (min-width: 1024px) 44vw, (min-width: 640px) 384px, 224px"
        alt=""
        width="1024"
        height="1024"
        fetchpriority="high"
        decoding="async"
        class="mx-auto w-full max-w-56 sm:max-w-96 lg:max-w-none"
      />
    </div>
  </section>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, required: true },
  image: { type: String, required: true },
  widths: { type: Array, required: true },
})

const { publicCopy } = usePublicSite()
</script>
