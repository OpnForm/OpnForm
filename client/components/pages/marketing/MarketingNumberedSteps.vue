<template>
  <section
    :id="id || undefined"
    class="scroll-mt-20 py-10 sm:py-20 lg:py-24"
    :class="dark ? 'bg-neutral-950 text-white' : 'bg-[#f7f9fc] text-neutral-950'"
  >
    <div class="mx-auto max-w-7xl px-4 sm:px-8 lg:px-12">
      <div class="max-w-3xl">
        <p
          class="text-sm font-semibold uppercase tracking-[0.14em]"
          :class="dark ? 'text-blue-300' : 'text-blue-600'"
        >
          {{ eyebrow }}
        </p>
        <SiteSectionTitle :inverse="dark" class="mt-4">
          {{ title }}
        </SiteSectionTitle>
        <p
          v-if="description"
          class="mt-5 max-w-2xl text-lg leading-8"
          :class="dark ? 'text-neutral-300' : 'text-neutral-600'"
        >
          {{ description }}
        </p>
      </div>

      <ol
        class="mt-7 sm:mt-12 grid gap-px overflow-hidden rounded-3xl"
        :class="[dark ? 'bg-white/15' : 'bg-neutral-200', gridClass]"
      >
        <li
          v-for="(step, index) in steps"
          :key="step.title"
          class="relative p-5 sm:p-8"
          :class="dark ? 'bg-neutral-950' : 'bg-white'"
        >
          <span
            aria-hidden="true"
            class="mb-6 hidden text-6xl font-semibold tracking-tighter sm:block"
            :class="dark ? 'text-white/25' : 'text-neutral-200'"
          >
            {{ String(index + 1).padStart(2, "0") }}
          </span>
          <div class="flex items-center gap-3 sm:block">
            <UIcon
              :name="step.icon"
              class="size-6 shrink-0 sm:size-7"
              :class="dark ? 'text-blue-300' : 'text-blue-600'"
              aria-hidden="true"
            />
            <h3 class="text-lg font-semibold sm:mt-4 sm:text-xl" :class="dark ? 'text-white' : 'text-neutral-950'">
              {{ step.title }}
            </h3>
          </div>
          <p class="mt-3 text-[15px] leading-6 sm:text-base sm:leading-7" :class="dark ? 'text-neutral-300' : 'text-neutral-600'">
            {{ step.description }}
          </p>
        </li>
      </ol>
    </div>
  </section>
</template>

<script setup>
const props = defineProps({
  id: {
    type: String,
    default: "",
  },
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
    default: "",
  },
  steps: {
    type: Array,
    required: true,
  },
  dark: {
    type: Boolean,
    default: true,
  },
})

const gridClass = computed(() => {
  if (props.steps.length === 4) return "md:grid-cols-2 xl:grid-cols-4"
  if (props.steps.length === 5) return "md:grid-cols-2 xl:grid-cols-5"

  return "lg:grid-cols-3"
})
</script>
