<template>
  <div class="relative px-4 py-8 sm:px-8 sm:py-10">
    <div
      class="pointer-events-none absolute left-1/2 top-8 h-[21.75rem] w-full max-w-[72rem] -translate-x-1/2 rounded-full bg-blue-100/70 blur-3xl"
      aria-hidden="true"
    ></div>

    <div class="relative z-10 mx-auto max-w-266">
      <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
        <div
          v-for="item in testimonials"
          :key="item.name"
          class="relative rounded-3xl border border-neutral-200 bg-white p-5 sm:p-8 shadow-sm flex flex-col justify-between"
        >
          <div
            :class="item.accentClass"
            class="absolute left-0 top-10 h-10 w-0.5 rounded-r-full"
            aria-hidden="true"
          ></div>
          <div class="text-lg leading-7 sm:text-2xl sm:leading-8 font-medium text-neutral-950">
            “{{ item.quote }}”
          </div>

          <div class="mt-5 sm:mt-10 flex items-center gap-4">
            <div
              :class="item.avatarClass"
              class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full ring-1"
            >
              <span
                :class="item.avatarTextClass"
                class="text-sm leading-7 font-medium"
              >
                {{ getInitials(item.name) }}
              </span>
            </div>
            <div>
              <div class="flex flex-wrap items-baseline gap-x-3">
                <div
                  class="text-base leading-7 traking-[-1.1%] font-medium text-neutral-950"
                >
                  {{ item.name }}
                </div>
                <span
                  class="shrink-0 text-sm leading-7 font-medium text-neutral-600 whitespace-nowrap"
                >
                  {{ item.date }}
                </span>
              </div>
              <div
                class="mt-1 text-sm leading-5 font-medium text-neutral-600"
              >
                <div class="flex items-center gap-0.5">
                  <Icon
                    v-for="starIndex in item.rating"
                    :key="`${item.name}-star-${starIndex}`"
                    name="i-heroicons-star-solid"
                    class="h-4 w-4 text-amber-400"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-8 flex justify-center">
        <a
          href="https://www.trustpilot.com/review/opnform.com"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center text-sm font-medium text-neutral-600 hover:text-neutral-800 hover:underline"
        >
          {{ publicCopy('moreReviewsOnTrustpilot') }}
        </a>
      </div>
    </div>
  </div>
</template>

<script setup>

const { publicCopy } = usePublicSite()

defineProps({
  title: {
    type: String,
    required: false,
    default: "",
  },
})

const testimonials = [
  {
    quote:
      publicCopy('easyIntegrationsLotsOfFlexibilityAResponsive'),
    name: "kristelle F.",
    rating: 5,
    date: publicCopy('reviewMarch2026'),
    accentClass: "bg-blue-600",
    avatarClass: "bg-blue-50 ring-blue-100",
    avatarTextClass: "text-blue-700",
  },
  {
    quote:
      publicCopy('aStrongFitForWorkflowToolsField'),
    name: "Alexandre N.",
    rating: 5,
    date: publicCopy('reviewNovember2025'),
    accentClass: "bg-emerald-600",
    avatarClass: "bg-emerald-50 ring-emerald-100",
    avatarTextClass: "text-emerald-700",
  },
  {
    quote:
      publicCopy('setupFeltEasyFromDayOneAnd'),
    name: "Axel A.",
    rating: 5,
    date: publicCopy('reviewOctober2025'),
    accentClass: "bg-violet-600",
    avatarClass: "bg-violet-50 ring-violet-100",
    avatarTextClass: "text-violet-700",
  },
]

function getInitials(name) {
  const parts = (name || "")
    .trim()
    .split(/\s+/)
    .filter(Boolean)

  if (parts.length === 0) {
    return "??"
  }

  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase()
  }

  return `${parts[0].charAt(0)}${parts[parts.length - 1].charAt(0)}`.toUpperCase()
}
</script>
