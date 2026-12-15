<template>
  <section
    class="scroll-mt-20 px-4 py-9 sm:px-8 sm:py-20 lg:px-12 lg:py-28"
    :class="muted ? 'bg-neutral-50' : 'bg-white'"
  >
    <div class="mx-auto max-w-266">
      <div v-if="$slots.title" class="mx-auto mb-7 max-w-2xl text-center sm:mb-12 lg:mb-16">
        <p v-if="eyebrow" class="mb-4 font-medium text-blue-600">{{ eyebrow }}</p>
        <SiteSectionTitle :id="titleId">
          <slot name="title" />
        </SiteSectionTitle>
        <p v-if="description || $slots.description" class="mt-4 text-base leading-6 text-pretty text-neutral-600 sm:leading-7">
          <slot name="description">{{ description }}</slot>
        </p>
      </div>
      <slot />
    </div>
  </section>
</template>

<script setup>
defineProps({
  muted: Boolean,
  eyebrow: { type: String, default: '' },
  description: { type: String, default: '' },
  titleId: { type: String, default: undefined },
})
</script>
