<template>
  <section class="mx-auto w-full max-w-[1330px] px-3 pt-7 sm:px-7 sm:pt-10 lg:px-12 lg:pt-12">
    <div class="mx-auto text-center wrap-anywhere">
      <div class="mb-4 flex items-center justify-center gap-4 sm:mb-5">
        <SiteHostingBadge>{{ publicCopy('madeInEurope') }}</SiteHostingBadge>
        <span class="hidden border-l border-slate-300 pl-4 text-sm font-medium text-slate-600 sm:inline">{{ eyebrow }}</span>
      </div>
      <h1 class="text-[clamp(2.375rem,11.8vw,3.375rem)] leading-[1.06] font-semibold tracking-[-0.056em] text-balance text-slate-950 sm:text-[clamp(3.375rem,5.7vw,5.125rem)]">
        {{ title }} <span class="text-blue-600">{{ accent }}</span>
      </h1>
      <p class="mx-auto mt-4 max-w-[40rem] px-2 text-base leading-relaxed text-balance text-slate-600 sm:text-lg lg:text-xl lg:leading-relaxed">
        {{ description }}
      </p>
      <div class="mt-5 flex flex-wrap items-center justify-center gap-2 sm:mt-7 sm:gap-3 max-sm:*:min-h-11! max-sm:*:w-auto! max-sm:*:gap-1.5! max-sm:*:px-3! max-sm:*:text-sm!">
        <slot name="actions" />
      </div>
    </div>

    <div class="relative isolate mt-7 overflow-hidden rounded-[18px] bg-linear-to-br from-blue-600 via-[#2569f6] to-[#4186ff] p-3.5 sm:mt-9 sm:rounded-3xl sm:p-7 lg:mt-11 lg:p-11">
      <div aria-hidden="true" class="absolute inset-0 -z-10 opacity-40 mask-[linear-gradient(115deg,black,transparent_43%,black)] [background-image:radial-gradient(white_1px,transparent_1.2px)] [background-size:19px_19px]" />
      <div class="mx-auto overflow-hidden rounded-xl bg-white text-left text-slate-900 shadow-xl shadow-blue-950/25 ring-4 ring-white/25 sm:rounded-[18px] sm:ring-6" :class="wide ? 'max-w-[980px]' : 'max-w-[924px]'">
        <slot name="visual" />
      </div>
    </div>
  </section>
</template>

<script setup>
defineProps({
  eyebrow: { type: String, required: true },
  title: { type: String, required: true },
  accent: { type: String, required: true },
  description: { type: String, required: true },
  wide: Boolean,
})

const { publicCopy } = usePublicSite()
</script>
