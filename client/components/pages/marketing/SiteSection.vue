<template>
  <section
    class="scroll-mt-20 px-4 sm:px-8 lg:px-12"
    :class="[
      muted ? 'bg-neutral-50' : 'bg-white',
      compact ? 'py-8 sm:py-12 lg:py-16' : 'py-9 sm:py-20 lg:py-28',
    ]"
  >
    <div class="mx-auto max-w-266">
      <div
        v-if="$slots.title"
        class="mx-auto text-center"
        :class="compact ? 'mb-5 max-w-3xl sm:mb-9' : 'mb-7 max-w-2xl sm:mb-12 lg:mb-16'"
      >
        <p v-if="eyebrow" class="font-medium text-blue-600" :class="compact ? 'mb-2 text-sm sm:text-base' : 'mb-4'">{{ eyebrow }}</p>
        <SiteSectionTitle :id="titleId" :compact="compact">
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
  compact: Boolean,
  eyebrow: { type: String, default: '' },
  description: { type: String, default: '' },
  titleId: { type: String, default: undefined },
})
</script>
