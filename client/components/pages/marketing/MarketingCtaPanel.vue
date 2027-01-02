<template>
  <section class="bg-white px-4 sm:px-8 lg:px-12" :class="soft ? 'py-6 sm:py-10' : 'py-10 sm:py-20 lg:py-24'">
    <div
      class="relative mx-auto max-w-266 overflow-hidden rounded-3xl px-5 py-7 sm:rounded-4xl text-center sm:px-12 sm:py-16"
      :class="soft ? 'bg-blue-50 text-blue-950' : 'bg-blue-700 text-white shadow-xl shadow-blue-950/15'"
    >
      <div
        v-if="!soft"
        aria-hidden="true"
        class="absolute inset-0 hidden sm:block opacity-20 [background-image:radial-gradient(circle_at_center,white_1px,transparent_1.5px)] [background-size:22px_22px]"
      />
      <div class="relative mx-auto max-w-3xl">
        <p class="text-sm font-medium sm:text-base" :class="soft ? 'text-blue-700' : 'text-blue-100'">
          {{ eyebrow }}
        </p>
        <SiteSectionTitle :inverse="!soft" class="mt-2 sm:mt-4">
          {{ title }}
        </SiteSectionTitle>
        <p class="mx-auto mt-3 max-w-2xl text-base leading-6 text-pretty sm:mt-5 sm:text-lg sm:leading-8" :class="soft ? 'text-slate-600' : 'text-blue-100'">
          {{ description }}
        </p>
        <SiteActions class="mt-5 sm:mt-8">
          <slot />
        </SiteActions>
      </div>
    </div>
  </section>
</template>

<script setup>
defineProps({
  soft: Boolean,
  eyebrow: {
    type: String,
    required: true,
  },
  title: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    required: true,
  },
})
</script>
