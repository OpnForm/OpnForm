<template>
  <div class="mx-auto w-full min-w-0 max-w-[520px] overflow-hidden rounded-2xl border border-blue-200/30 bg-[#08152f]/90 text-white shadow-2xl shadow-blue-950/50 ring-4 ring-blue-200/5 sm:rounded-3xl sm:ring-8">
    <div class="flex min-h-16 items-center justify-between gap-2 border-b border-white/10 bg-white/5 px-4 sm:min-h-20 sm:px-6">
      <div class="flex items-center gap-2 text-xl font-semibold tracking-tight sm:gap-3 sm:text-2xl">
        <UIcon name="i-bxl-docker" class="size-9 text-sky-400 sm:size-11" aria-hidden="true" />
        Docker
      </div>
      <button
        type="button"
        class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-lg bg-white/8 px-3 text-sm font-medium text-blue-100 ring-1 ring-white/15 hover:bg-white/15 hover:text-white"
        @click="copyCommands"
      >
        <UIcon :name="copied ? 'i-heroicons-check' : 'i-heroicons-square-2-stack'" class="size-4" aria-hidden="true" />
        <span aria-live="polite">{{ publicCopy(copied ? 'pillarCopied' : 'pillarCopy') }}</span>
      </button>
    </div>
    <div class="space-y-4 p-4 font-mono text-[13px] leading-5 max-[365px]:px-3 max-[365px]:text-xs sm:space-y-5 sm:p-5 lg:p-6 lg:text-sm lg:leading-6">
      <div v-for="step in steps" :key="step.title">
        <div class="mb-1 text-slate-400"># {{ publicCopy(step.title) }}</div>
        <div v-for="[command, ...args] in step.commands" :key="command" class="flex gap-2">
          <span class="text-emerald-300 select-none" aria-hidden="true">$</span>
          <code class="min-w-0 text-white wrap-anywhere"><span class="text-blue-300">{{ command }}</span><template v-for="(part, index) in args" :key="index"><wbr v-if="index">{{ part }}</template></code>
        </div>
      </div>
      <p v-if="copyFailed" role="status" class="font-sans text-sm">{{ publicCopy('pillarCopyFallback') }}</p>
    </div>
  </div>
</template>

<script setup>
import { refAutoReset } from '@vueuse/core'
import opnformConfig from '~/opnform.config.js'

const { publicCopy } = usePublicSite()
const repository = new URL(opnformConfig.links.github_url)
const steps = [
  { title: 'pillarClone', commands: [['git', ` clone ${repository.origin}/`, `${repository.pathname.slice(1)}.git`], ['cd', ' OpnForm']] },
  { title: 'pillarPrepare', commands: [['chmod', ' +x scripts/docker-setup.sh']] },
  { title: 'pillarRunLocal', commands: [['./scripts/docker-setup.sh']] },
]
const commands = steps.flatMap(step => step.commands).map(parts => parts.join('')).join('\n')
const copyFailed = ref(false)
const copied = refAutoReset(false, 2500)

function copyCommands() {
  copied.value = false
  if (!navigator.clipboard?.writeText) {
    copyFailed.value = true
    return
  }
  navigator.clipboard.writeText(commands).then(() => {
    copyFailed.value = false
    copied.value = true
  }).catch(() => {
    copyFailed.value = true
  })
}
</script>
