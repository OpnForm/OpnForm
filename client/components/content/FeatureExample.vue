<template>
  <section class="grid items-center justify-between gap-10 md:grid-cols-[46%_46%]">
    <div class="min-w-0 wrap-anywhere" :class="snippet ? 'md:order-last' : 'order-last'">
      <small>{{ publicCopy('inPractice') }}</small>
      <h2>{{ title }}</h2>
      <slot />
    </div>
    <figure v-if="snippet" class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 text-slate-900">
      <figcaption class="flex items-center justify-between gap-2 border-b border-slate-200 bg-white py-2 pr-2 pl-3.5 font-medium lg:pl-5">
        {{ snippet.label }}
        <button
          type="button"
          class="flex min-h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg px-3 text-sm text-blue-600 hover:bg-blue-50"
          @click="copySnippet"
        >
          <UIcon :name="copied ? 'i-heroicons-check' : 'i-heroicons-square-2-stack'" class="size-4" aria-hidden="true" />
          <span aria-live="polite">{{ publicCopy(copied ? 'pillarCopied' : 'pillarCopy') }}</span>
        </button>
      </figcaption>
      <component
        :is="snippet.code ? 'code' : 'div'"
        ref="sample"
        class="block p-3.5 leading-relaxed whitespace-pre-wrap wrap-anywhere lg:p-5"
        :class="snippet.code ? 'bg-slate-900 font-mono text-[13px] text-white lg:text-sm' : 'text-base'"
      >{{ snippet.text }}</component>
      <div v-if="copyFailed" role="status" class="px-5 py-3 text-sm text-slate-600">{{ publicCopy('featureCopyFallback') }}</div>
      <div v-if="snippet.result" class="p-3.5 lg:p-5">
        <div class="mb-2 text-sm font-medium text-slate-600">{{ snippet.resultLabel }}</div>
        <code class="block text-[13px] leading-relaxed whitespace-pre-wrap wrap-anywhere lg:text-sm">{{ snippet.result }}</code>
      </div>
    </figure>
    <figure v-else class="-rotate-2 rounded-2xl border border-slate-200 bg-white p-2.5 pb-0 shadow-[0_8px_26px_#173a6620]">
      <img
        :src="`/img/pages/features/${demo.scene}.webp`"
        width="860"
        height="344"
        loading="lazy"
        decoding="async"
        alt=""
        class="h-[clamp(150px,21vw,220px)] w-full rounded-[10px] object-cover"
      />
      <figcaption class="flex items-center gap-2.5 px-1.5 py-4 font-medium">
        <FeatureMark :mark="demo.mark || demo.scene" class="h-7 w-8.5" />
        {{ demo.brand }} · {{ publicCopy('featureExample') }}
      </figcaption>
    </figure>
  </section>
</template>

<script setup>
import { refAutoReset } from '@vueuse/core'

const props = defineProps({
  title: { type: String, required: true },
  snippet: { type: Object, default: null },
})

const sample = useTemplateRef('sample')
const copied = refAutoReset(false, 2500)
const copyFailed = ref(false)

function selectSnippet() {
  copyFailed.value = true
  if (sample.value) window.getSelection()?.selectAllChildren(sample.value)
}

function copySnippet() {
  copied.value = false
  if (!navigator.clipboard?.writeText) return selectSnippet()
  navigator.clipboard.writeText(props.snippet.text).then(() => {
    copyFailed.value = false
    copied.value = true
  }).catch(selectSnippet)
}

const demo = inject('featureDemo')
const { publicCopy } = usePublicSite()
</script>
