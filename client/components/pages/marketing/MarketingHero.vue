<template>
  <section
    class="border-b border-blue-950 px-4 sm:px-8 lg:px-12"
    :class="$slots.visual
      ? 'bg-[radial-gradient(ellipse_at_80%_70%,#123b83_0%,#0b214c_36%,#08152f_78%)]'
      : 'bg-[radial-gradient(ellipse_at_50%_115%,#16499d_0%,#0b214c_46%,#08152f_85%)]'"
  >
    <div
      class="mx-auto grid max-w-304 items-center gap-6 sm:gap-9 sm:py-12 md:gap-6 lg:gap-12 lg:py-16 xl:gap-18"
      :class="$slots.visual ? 'py-7 md:grid-cols-[1.08fr_1fr]' : 'py-10 text-center'"
    >
      <div class="min-w-0 wrap-anywhere max-md:mx-auto max-md:max-w-xl" :class="{ 'mx-auto': !$slots.visual }">
        <div class="mb-4 flex sm:mb-5" :class="{ 'justify-center': !$slots.visual }">
          <slot name="eyebrow" />
        </div>
        <h1 class="text-[clamp(2rem,9.3vw,2.875rem)] leading-[1.1] font-semibold tracking-[-0.043em] text-balance text-white sm:text-[clamp(2.375rem,5vw,4rem)]">
          {{ title }}
          <span class="block text-sky-300">{{ accent }}</span>
        </h1>
        <p class="mt-4 max-w-xl text-base leading-6 text-pretty text-blue-100 sm:mt-5 sm:text-lg sm:leading-7 lg:text-xl lg:leading-8" :class="{ 'mx-auto': !$slots.visual }">
          {{ description }}
        </p>
        <SiteActions
          class="mt-5 max-sm:gap-2.5 sm:mt-7"
          :class="{ 'sm:justify-start md:max-[1100px]:gap-2.5 md:max-[1100px]:*:w-full': $slots.visual }"
        >
          <slot name="actions" />
        </SiteActions>
      </div>
      <slot name="visual" />
    </div>
  </section>
</template>

<script setup>
defineProps({
  title: { type: String, required: true },
  accent: { type: String, required: true },
  description: { type: String, required: true },
})
</script>
