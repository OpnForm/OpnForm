<template>
  <section id="source" class="mx-auto grid max-w-[1092px] scroll-mt-20 items-center gap-7 border-t border-slate-200 py-10 sm:py-16 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16 lg:py-[76px]">
    <div>
      <p class="mb-3 inline-flex items-center gap-2 font-medium text-blue-600">
        <Icon name="i-bxl-github" class="size-4.5" aria-hidden="true" />
        {{ publicCopy('pillarOpenLabel') }}
      </p>
      <SiteSectionTitle compact>{{ publicCopy('pillarSourceTitle') }}</SiteSectionTitle>
      <p class="mt-4 leading-relaxed text-pretty text-slate-600">{{ publicCopy('pillarSourceBody') }}</p>
      <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-1">
        <a :href="repository" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-10 items-center gap-1.5 font-medium text-blue-700 hover:underline">
          {{ publicCopy('viewGithub') }}
          <Icon name="i-heroicons-arrow-up-right" class="size-4 shrink-0" aria-hidden="true" />
        </a>
        <NuxtLink :to="publicPath({ name: 'self-hosted-form-builder' })" class="inline-flex min-h-10 items-center gap-1.5 font-medium text-blue-700 hover:underline">
          {{ publicCopy('selfHostOpnform') }}
          <Icon name="i-heroicons-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
        </NuxtLink>
      </div>
    </div>

    <div class="min-w-0 overflow-hidden rounded-2xl bg-[#071934] text-white">
      <div class="bg-[#0b2145] p-2.5 sm:p-4">
        <PillarOptions
          v-model="index"
          :label="publicCopy('openSourceCodebase')"
          :options="examples.map(example => publicCopy(example.label))"
          inverse
          class="max-[430px]:*:px-0.5!"
        />
      </div>
      <div aria-live="polite">
        <a
          :href="sourceLink"
          target="_blank"
          rel="noopener noreferrer"
          class="flex items-center gap-2 border-y border-white/10 px-3 py-3.5 text-xs font-medium text-slate-100 hover:text-blue-200 sm:px-5 sm:text-sm"
        >
          <Icon name="i-heroicons-document-text" class="size-4 shrink-0 text-sky-300" aria-hidden="true" />
          <span class="min-w-0 wrap-anywhere">{{ example.file.split('/').pop() }}</span>
          <Icon name="i-bxl-github" class="ml-auto size-4 shrink-0" aria-hidden="true" />
          <Icon name="i-heroicons-arrow-up-right" class="size-3.5 shrink-0" aria-hidden="true" />
        </a>
        <div translate="no" class="grid content-start gap-y-1 px-2 py-4 font-mono text-[11px] leading-4 text-slate-100 sm:min-h-59 sm:py-5 sm:text-[13px] sm:leading-5">
          <code
            v-for="(line, number) in example.lines"
            :key="number"
            class="grid grid-cols-[2.4em_1fr] rounded px-2 sm:px-3"
            :class="{ 'bg-sky-400/10 text-sky-200': example.emphasis.includes(number) }"
          >
            <span aria-hidden="true" class="text-slate-400 select-none">{{ number + example.start }}</span>
            <span class="min-w-0 whitespace-pre-wrap wrap-anywhere">{{ line }}</span>
          </code>
        </div>
        <p class="border-t border-white/10 px-4 py-3 text-sm leading-5 text-pretty text-slate-300 sm:px-5">{{ publicCopy(example.caption) }}</p>
      </div>
    </div>
  </section>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

const { publicCopy, publicPath } = usePublicSite()
const repository = opnformConfig.links.github_url
// Keep line links on the revision used for the excerpts, even after the code moves.
const revision = 'ed1c0d4ebc6d97e7f5a09dd47edf34668564b058'
const examples = [
  {
    label: 'pillarLogic',
    caption: 'pillarLogicCaption',
    file: 'client/lib/forms/FormLogicPropertyResolver.js',
    start: 25,
    emphasis: [4, 6],
    lines: [
      'if (',
      '  conditionsMet &&',
      '  this.property.hidden &&',
      '  this.logic.actions.length > 0 &&',
      '  this.logic.actions.includes("show-block")',
      ') {',
      '  return false',
      '}',
    ],
  },
  {
    label: 'pillarAnswers',
    caption: 'pillarAnswersCaption',
    file: 'api/app/Service/Forms/FormSubmissionProcessor.php',
    start: 17,
    emphasis: [0, 5],
    lines: [
      'if ($form->editable_submissions) {',
      '    return true;',
      '}',
      '',
      '…',
      'if ($form->pdf_download_enabled) {',
      '    return true;',
      '}',
    ],
  },
  {
    label: 'pillarExport',
    caption: 'pillarExportCaption',
    file: 'api/app/Exports/FormSubmissionExport.php',
    start: 32,
    emphasis: [1, 2],
    lines: [
      'if ($columns === null) {',
      '    $columns = array_keys($row);',
      '    $this->writeRow($stream, self::cleanColumnNames($columns));',
      '}',
    ],
  },
]
const index = ref(0)
const example = computed(() => examples[index.value])
const sourceLink = computed(() => {
  const { file, start, lines } = example.value
  return `${repository}/blob/${revision}/${file}#L${start}-L${start + lines.length - 1}`
})
</script>
