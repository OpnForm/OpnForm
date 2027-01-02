<template>
  <article
    class="flex min-w-0 flex-col rounded-2xl border wrap-anywhere sm:rounded-3xl"
    :class="{
      'border-neutral-200 bg-neutral-50': variant === 'default',
      'border-neutral-200 bg-white shadow-sm': variant === 'raised',
      'border-blue-200 bg-linear-to-br from-blue-50 to-white': variant === 'highlight',
    }"
  >
    <div class="flex flex-1 flex-col p-5 sm:p-7">
      <SiteFeatureHeading :icon="icon" :color="color">
        <template v-if="$slots.icon" #icon><slot name="icon" /></template>
        <NuxtLink v-if="to" :to="to" class="inline-flex items-center gap-2 hover:underline">
          {{ title }}
          <UIcon name="i-heroicons-arrow-right" class="size-5 shrink-0 text-blue-600" aria-hidden="true" />
        </NuxtLink>
        <template v-else>{{ title }}</template>
      </SiteFeatureHeading>
      <p class="mt-3 text-[15px] leading-6 text-pretty text-neutral-600 sm:text-base sm:leading-7">
        {{ description }}
      </p>
      <slot />
      <div v-if="$slots.actions" class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 pt-4 sm:pt-6">
        <slot name="actions" />
      </div>
    </div>
    <div
      v-if="image"
      class="relative overflow-hidden rounded-b-2xl px-5 sm:rounded-b-3xl sm:px-0"
      :class="{ 'max-lg:hidden': desktopImage }"
    >
      <img
        v-bind="image"
        alt=""
        loading="lazy"
        decoding="async"
        class="mx-auto w-full max-w-125 object-contain object-bottom max-sm:max-h-56"
      />
      <div class="pointer-events-none absolute inset-x-0 bottom-0 h-1/4 bg-linear-to-t from-neutral-50 to-transparent" />
    </div>
  </article>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  description: { type: String, required: true },
  icon: { type: String, default: '' },
  color: { type: String, default: '' },
  desktopImage: Boolean,
  image: { type: Object, default: null },
  to: { type: String, default: null },
  variant: {
    type: String,
    default: 'default',
    validator: value => ['default', 'raised', 'highlight'].includes(value),
  },
})
</script>
