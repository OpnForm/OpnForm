<template>
  <figure ref="demo" aria-labelledby="mcp-demo-title" class="relative mx-auto w-full max-w-2xl lg:mx-0">
    <div
      aria-hidden="true"
      class="pointer-events-none absolute -inset-1 rotate-2 rounded-3xl border border-blue-200 bg-blue-100/50 sm:-inset-5 sm:rounded-[2rem]"
    />
    <div class="relative overflow-hidden rounded-2xl border border-neutral-200 bg-white p-3.5 shadow-xl shadow-blue-950/10 sm:rounded-[1.75rem] sm:p-6">
      <div class="flex items-center justify-between gap-2 border-b border-neutral-100 pb-3 sm:pb-4">
        <div class="flex items-center gap-2 sm:gap-3">
          <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-neutral-950 text-white">
            <UIcon name="i-heroicons-sparkles-20-solid" class="size-4" />
          </span>
          <div>
            <p id="mcp-demo-title" class="text-sm font-semibold text-neutral-950">{{ publicCopy('yourAiAssistant') }}</p>
            <p class="text-xs text-neutral-500">{{ publicCopy('connectedToOpnform') }}</p>
          </div>
        </div>
        <div class="grid max-w-[42%] justify-items-end text-xs font-medium">
          <span
            v-for="(label, state) in statuses"
            :key="state"
            class="col-start-1 row-start-1 flex items-center self-center gap-1.5 rounded-2xl px-2.5 py-1 wrap-anywhere"
            :class="[
              state === 'complete' ? 'bg-emerald-50 text-emerald-700' : 'bg-blue-50 text-blue-700',
              { invisible: phase !== state },
            ]"
          >
            <span class="size-1.5 shrink-0 rounded-full bg-current" :class="{ 'motion-safe:animate-pulse': phase !== 'complete' }" />
            {{ label }}
          </span>
        </div>
      </div>

      <div class="mt-4 rounded-2xl rounded-tl-sm bg-neutral-100 p-3 sm:mt-5 sm:max-w-[88%] sm:p-4">
        <!-- The full prompt sets the height even while the animated copy is being typed. -->
        <p class="relative text-sm leading-5 text-neutral-700 wrap-anywhere sm:leading-6">
          <span :class="{ 'opacity-0': phase === 'typing' }">{{ prompt }}</span>
          <span v-if="phase === 'typing'" class="absolute inset-0" aria-hidden="true">{{ prompt.slice(0, typed) }}<span class="absolute mt-1 ml-0.5 h-4 w-px bg-neutral-500" /></span>
        </p>
      </div>

      <div class="my-3 grid text-sm leading-5 font-medium sm:my-4">
        <div
          v-for="message in messages"
          :key="message.label"
          class="col-start-1 row-start-1 flex items-center gap-2 text-blue-700 transition-opacity sm:gap-3"
          :class="{ 'invisible opacity-0': phase !== message.phase }"
        >
          <span class="grid size-8 shrink-0 place-items-center rounded-full bg-blue-50">
            <UIcon :name="message.icon" class="size-4" :class="{ 'motion-safe:animate-spin': message.phase === 'building' }" />
          </span>
          {{ message.label }}
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-neutral-200 bg-[#fffdf9] shadow-lg shadow-neutral-950/5">
        <div class="flex items-center justify-between gap-3 border-b border-neutral-200 px-4 py-2.5 sm:py-3">
          <div class="flex gap-1.5" aria-hidden="true">
            <span class="size-2.5 rounded-full bg-red-300" />
            <span class="size-2.5 rounded-full bg-amber-300" />
            <span class="size-2.5 rounded-full bg-emerald-300" />
          </div>
          <span class="text-right text-[11px] font-medium tracking-wider text-neutral-500 uppercase">
            {{ publicCopy('privatePreview') }}
          </span>
        </div>
        <div class="p-3.5 sm:p-6">
          <div class="flex items-start justify-between gap-3">
            <div>
              <p class="text-lg leading-6 font-semibold tracking-tight text-neutral-950 sm:text-xl">
                {{ publicCopy('summerDinnerRegistration') }}
              </p>
              <p class="mt-1 text-sm text-neutral-500">{{ publicCopy('weWouldLoveToSeeYouThere') }}</p>
            </div>
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 sm:size-10">
              <UIcon name="i-heroicons-sun-20-solid" class="size-5" />
            </span>
          </div>
          <div class="mt-4 grid gap-2 min-[375px]:grid-cols-2 sm:mt-6 sm:gap-3">
            <div
              v-for="(field, index) in fields"
              :key="field"
              class="flex items-center rounded-xl border border-neutral-200 bg-white px-3 py-2.5 text-sm text-neutral-600 wrap-anywhere motion-safe:transition-opacity motion-safe:duration-300 sm:px-3.5 sm:py-3"
              :class="{ 'opacity-20': index >= visibleFields }"
            >
              {{ field }}
            </div>
          </div>
          <div class="mt-4 flex justify-center sm:mt-5">
            <span
              class="rounded-lg bg-blue-600 px-6 py-2 text-sm font-medium text-white shadow-sm motion-safe:transition-opacity"
              :class="{ 'opacity-20': phase !== 'complete' }"
            >
              {{ publicCopy('submit') }}
            </span>
          </div>
        </div>
      </div>
    </div>
  </figure>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const prompt = publicCopy('mcpDemoPrompt')
const fields = [publicCopy('fullName'), publicCopy('email'), publicCopy('dietaryRequirements'), publicCopy('bringingAGuest')]
const statuses = {
  typing: publicCopy('mcpDemoListening'),
  building: publicCopy('mcpDemoBuilding'),
  complete: publicCopy('mcpDemoReady'),
}
const messages = [
  { phase: 'building', icon: 'i-heroicons-arrow-path', label: publicCopy('buildingYourPrivateDraft') },
  { phase: 'complete', icon: 'i-heroicons-arrow-turn-down-right-20-solid', label: publicCopy('draftCreatedHereIsYourPreview') },
]

const demo = ref(null)
const phase = ref('complete')
const typed = ref(prompt.length)
const visibleFields = ref(fields.length)
let timer
let observer
let reducedMotion

function complete() {
  clearTimeout(timer)
  phase.value = 'complete'
  visibleFields.value = fields.length
}

function revealField() {
  if (visibleFields.value === fields.length) return complete()
  visibleFields.value++
  timer = setTimeout(revealField, 180)
}

function typePrompt() {
  if (typed.value < prompt.length) {
    typed.value++
    timer = setTimeout(typePrompt, 14)
    return
  }
  phase.value = 'building'
  timer = setTimeout(revealField, 180)
}

onMounted(() => {
  reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)')
  if (reducedMotion.matches || !window.IntersectionObserver) return

  // Play once when the visitor reaches the demo, then keep the draft available.
  observer = new IntersectionObserver(([entry]) => {
    if (!entry.isIntersecting || entry.intersectionRatio < 0.2) return
    observer.disconnect()
    if (reducedMotion.matches) return
    phase.value = 'typing'
    typed.value = 0
    visibleFields.value = 0
    typePrompt()
  }, { threshold: 0.2 })
  observer.observe(demo.value)
  reducedMotion.addEventListener('change', complete)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  reducedMotion?.removeEventListener('change', complete)
  clearTimeout(timer)
})
</script>
