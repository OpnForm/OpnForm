<template>
  <section class="py-9 sm:py-20 px-4 sm:px-8 lg:px-12 bg-white">
    <div
      class="mx-auto"
      :class="variant === 'split' ? 'grid max-w-5xl gap-10 lg:grid-cols-[0.8fr_1.2fr]' : 'max-w-266'"
    >
      <div :class="variant === 'split' ? '' : 'text-center'">
        <p
          class="text-base leading-7 font-semibold text-blue-600"
        >
          {{ eyebrow ?? publicCopy('frequentlyAskedQuestions') }}
        </p>
        <SiteSectionTitle class="my-3 sm:my-4" :compact="variant === 'split'">
          <template v-for="(line, index) in normalizedTitleLines" :key="line">
            {{ line }}
            <br
              v-if="index < normalizedTitleLines.length - 1"
              class="hidden sm:block"
            />
            <template v-if="index < normalizedTitleLines.length - 1">
              {{ " " }}
            </template>
          </template>
        </SiteSectionTitle>
        <p
          v-if="description"
          class="text-base leading-7 font-normal text-neutral-600"
        >
          {{ description }}
        </p>
      </div>

      <div :class="variant === 'split' ? '' : 'mt-6 sm:mt-12'">
        <div :class="variant === 'split' ? 'divide-y divide-slate-200 border-b border-slate-200' : 'space-y-3 sm:space-y-4'">
          <div
            v-for="(q, i) in faqs"
            :key="q.question"
            :class="{ 'bg-neutral-50 rounded-2xl': variant !== 'split' }"
          >
            <button
              type="button"
              class="w-full text-left cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
              :class="variant === 'split' ? 'py-5' : 'p-4 sm:p-5 rounded-2xl'"
              :aria-expanded="openFaqIndex === i"
              :aria-controls="`${idPrefix}-${i}`"
              @click="toggleFaq(i)"
            >
              <div class="flex items-center gap-3 sm:gap-8">
                <span
                  v-if="variant !== 'split'"
                  class="hidden sm:inline w-6 shrink-0 text-sm sm:text-base leading-7 font-medium text-neutral-400"
                >
                  {{ String(i + 1).padStart(2, "0") }}
                </span>
                <div
                  class="flex min-w-0 flex-1 items-center justify-between gap-3 sm:gap-8"
                >
                  <p
                    class="wrap-anywhere text-pretty text-base sm:text-lg leading-6 sm:leading-7 font-medium"
                    :class="variant === 'split' ? 'text-slate-950' : 'text-neutral-600'"
                  >
                    {{ q.question }}
                  </p>
                  <span
                    class="inline-flex items-center justify-center w-5 h-5 shrink-0 rounded-full transition-transform duration-200"
                    :class="[variant === 'split' ? 'text-blue-600' : 'text-neutral-400', { 'rotate-45': variant !== 'split' && openFaqIndex === i }]"
                  >
                    <Icon
                      class="w-5 h-5"
                      :name="variant === 'split' && openFaqIndex === i ? 'heroicons:minus-20-solid' : 'heroicons:plus-20-solid'"
                      aria-hidden="true"
                    />
                  </span>
                </div>
              </div>
            </button>

            <div
              :id="`${idPrefix}-${i}`"
              class="faq-answer"
              :class="[
                variant === 'split' ? 'pr-6' : 'px-4 sm:px-5',
                openFaqIndex === i ? 'faq-answer-open' : 'faq-answer-closed'
              ]"
              :aria-hidden="openFaqIndex !== i"
            >
              <div class="overflow-hidden">
                <p
                  class="leading-6 text-neutral-600"
                  :class="variant === 'split' ? 'text-base text-pretty' : 'sm:pl-14 sm:pr-4 text-sm font-medium'"
                >
                  {{ q.answer }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <div v-if="showContact" class="mt-8 text-center sm:mt-12">
          <p
            class="text-base leading-7 font-medium text-neutral-600"
          >
            {{ contactText ?? publicCopy('didNotFindTheAnswer') }}
            <button
              type="button"
              class="cursor-pointer text-blue-600 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"
              @click="$emit('contact')"
            >
              {{ contactLabel ?? publicCopy('contactUs') }}
            </button>
          </p>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
const { publicCopy } = usePublicSite()

const props = defineProps({
  eyebrow: {
    type: String,
    default: null,
  },
  title: {
    type: String,
    default: "",
  },
  titleLines: {
    type: Array,
    default: () => [],
  },
  variant: {
    type: String,
    default: "default",
  },
  description: {
    type: String,
    default: "",
  },
  faqs: {
    type: Array,
    required: true,
  },
  defaultOpenIndex: {
    type: Number,
    default: 0,
  },
  idPrefix: {
    type: String,
    default: "faq-answer",
  },
  showContact: {
    type: Boolean,
    default: true,
  },
  contactText: {
    type: String,
    default: null,
  },
  contactLabel: {
    type: String,
    default: null,
  },
})

defineEmits(["contact"])

const openFaqIndex = ref(props.defaultOpenIndex)

const normalizedTitleLines = computed(() => {
  if (props.titleLines.length > 0) return props.titleLines
  return [props.title]
})

const toggleFaq = (index) => {
  openFaqIndex.value = openFaqIndex.value === index ? null : index
}
</script>

<style scoped>
.faq-answer {
  display: grid;
  grid-template-rows: 0fr;
  opacity: 0;
  padding-bottom: 0;
  transition:
    grid-template-rows 180ms ease,
    opacity 180ms ease,
    padding-bottom 180ms ease;
}

.faq-answer-open {
  grid-template-rows: 1fr;
  opacity: 1;
  padding-bottom: 1rem;
}
</style>
