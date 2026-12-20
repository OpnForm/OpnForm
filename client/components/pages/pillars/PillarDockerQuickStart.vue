<template>
  <div id="docker" class="grid min-w-0 lg:grid-cols-[55%_45%]">
    <div class="min-w-0 bg-[#071934] text-white">
      <div class="flex items-center justify-between gap-2 border-b border-white/10 bg-white/5 px-4 py-2.5 sm:px-6 sm:py-3">
        <div class="flex items-center gap-2 text-lg font-semibold tracking-tight">
          <Icon name="i-bxl-docker" class="size-7 text-sky-400" aria-hidden="true" />
          Docker
        </div>
        <button
          type="button"
          class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-white/15 bg-white/5 px-3 text-sm font-medium text-slate-100 hover:bg-white/15"
          @click="copyCommands"
        >
          <Icon :name="copied ? 'i-heroicons-check' : 'i-heroicons-square-2-stack'" class="size-4" aria-hidden="true" />
          <span aria-live="polite">{{ publicCopy(copied ? 'pillarCopied' : 'pillarCopy') }}</span>
        </button>
      </div>
      <div class="space-y-4 p-4 font-mono text-xs leading-5 sm:p-6 sm:text-sm sm:leading-6">
        <div v-for="step in steps" :key="step.title">
          <div class="mb-1 text-slate-300"># {{ publicCopy(step.title) }}</div>
          <div v-for="command in step.commands" :key="command" class="flex gap-2">
            <span class="text-emerald-300 select-none" aria-hidden="true">$</span>
            <code translate="no" class="min-w-0 text-white wrap-anywhere">{{ command }}</code>
          </div>
        </div>
        <label v-if="copyFailed" class="block font-sans text-sm">
          {{ publicCopy('pillarCopyFallback') }}
          <textarea
            ref="manualCopy"
            class="mt-2 block w-full rounded-lg border border-slate-500 bg-slate-900 p-2 font-mono text-xs"
            :value="commands"
            readonly
            rows="6"
          />
        </label>
      </div>
    </div>
    <div class="flex min-w-0 flex-col items-start p-3.5 sm:p-6 lg:p-7">
      <PillarOptions
        v-model="index"
        :label="publicCopy('deploymentOptions')"
        :options="topics.map(item => publicCopy(item.label))"
        class="w-full max-[420px]:*:px-0.5!"
      />
      <div aria-live="polite" class="my-4 sm:my-6">
        <SiteFeatureIcon :icon="topic.icon" color="blue" class="mb-3 hidden! lg:grid!" />
        <h2 class="text-xl leading-tight font-semibold tracking-tight text-balance wrap-anywhere sm:text-2xl">
          {{ publicCopy(topic.title) }}
        </h2>
        <p class="mt-2 max-w-md text-sm leading-6 text-pretty text-slate-600 sm:text-[15px]">{{ publicCopy(topic.body) }}</p>
      </div>
      <a
        class="mt-auto inline-flex items-center gap-2 text-sm font-medium text-blue-700 hover:underline sm:text-base"
        :href="opnformConfig.links.self_hosting"
        target="_blank"
        rel="noopener noreferrer"
      >
        {{ publicCopy('pillarDeploymentGuide') }}
        <Icon name="i-heroicons-arrow-up-right" class="size-4 shrink-0" aria-hidden="true" />
      </a>
    </div>
  </div>
</template>

<script setup>
import { refAutoReset } from '@vueuse/core'
import opnformConfig from '~/opnform.config.js'

const { publicCopy } = usePublicSite()
const steps = [
  { title: 'pillarClone', commands: [`git clone ${opnformConfig.links.github_url}.git`, 'cd OpnForm'] },
  { title: 'pillarPrepare', commands: ['chmod +x scripts/docker-setup.sh'] },
  { title: 'pillarRunLocal', commands: ['./scripts/docker-setup.sh'] },
]
const commands = steps.flatMap(step => step.commands).join('\n')
const topics = [
  { label: 'pillarApp', title: 'pillarAppTitle', body: 'pillarAppBody', icon: 'i-heroicons-server-stack' },
  { label: 'pillarStorage', title: 'pillarStorageTitle', body: 'pillarStorageBody', icon: 'i-heroicons-circle-stack' },
  { label: 'pillarAccess', title: 'pillarAccessTitle', body: 'pillarAccessBody', icon: 'i-heroicons-shield-check' },
]
const index = ref(0)
const topic = computed(() => topics[index.value])
const copyFailed = ref(false)
const manualCopy = useTemplateRef('manualCopy')
const copied = refAutoReset(false, 2500)

function selectCommands() {
  copyFailed.value = true
  nextTick(() => manualCopy.value?.select())
}

function copyCommands() {
  copied.value = false
  if (!navigator.clipboard?.writeText) return selectCommands()
  navigator.clipboard.writeText(commands).then(() => {
    copyFailed.value = false
    copied.value = true
  }).catch(selectCommands)
}
</script>
