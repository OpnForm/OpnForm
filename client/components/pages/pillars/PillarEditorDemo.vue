<template>
  <div
    id="editor-demo"
    :style="{ '--accent': colors[colorIndex].value }"
    role="group"
    :aria-label="publicCopy('coreDemoLabel')"
  >
    <div class="grid grid-cols-[1fr_auto] items-center gap-2.5 border-b border-slate-200 px-3 py-3 sm:flex sm:flex-wrap sm:justify-between sm:px-5">
      <div class="col-span-2 flex items-center gap-2 text-[15px] font-semibold tracking-tight">
        <img src="/img/logo.svg" alt="" width="24" height="24" />
        {{ eventName }}
      </div>
      <PillarOptions
        v-if="!showResponses"
        v-model="mode"
        :label="publicCopy('pillarEditor')"
        :options="[publicCopy('pillarBuild'), publicCopy('pillarDesign')]"
        :icons="['i-heroicons-pencil-square', 'i-heroicons-paint-brush']"
        class="justify-self-start max-[360px]:*:px-1.5! sm:min-w-50"
      />
      <button
        type="button"
        class="flex min-h-9 items-center justify-center gap-1.5 rounded-lg border border-slate-200 px-2 py-1.5 text-xs font-medium text-slate-700 shadow-xs hover:bg-blue-50 sm:px-3 sm:text-sm"
        :class="{ 'col-span-2 justify-self-start': showResponses }"
        ref="responsesToggle"
        :aria-expanded="showResponses"
        aria-controls="registration-responses"
        @click="showResponses = !showResponses"
      >
        <Icon :name="showResponses ? 'i-heroicons-arrow-left' : 'i-heroicons-inbox'" class="size-4 shrink-0 max-[375px]:hidden" aria-hidden="true" />
        {{ publicCopy(showResponses ? 'pillarBackToForm' : 'pillarAnswers') }}
      </button>
    </div>

    <div v-if="!showResponses" class="grid min-w-0 lg:grid-cols-[29%_minmax(0,1fr)]">
      <div class="min-w-0 border-slate-200 px-3 py-3 text-sm max-lg:border-b sm:px-5 lg:border-r lg:py-6">
        <div v-if="mode === 0" class="flex items-center justify-between gap-2 lg:block">
          <span class="font-semibold max-[430px]:hidden">{{ publicCopy('pillarFormFields') }}</span>
          <ul class="mt-4 mb-2 hidden space-y-2 lg:block">
            <li
              v-for="field in fields"
              :key="field.key"
              class="flex min-h-10 items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-2 text-[13px] text-slate-700"
            >
              <Icon name="i-lucide-grip-vertical" class="size-4 shrink-0 text-slate-300" aria-hidden="true" />
              <Icon :name="field.icon" class="size-4 shrink-0 text-slate-500" aria-hidden="true" />
              {{ publicCopy(field.key) }}
            </li>
          </ul>
          <button
            type="button"
            class="flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-dashed border-blue-300 bg-blue-50/60 px-3 py-2 text-[13px] font-medium text-blue-700 hover:bg-blue-100 max-[430px]:w-full lg:w-full"
            @click="hasCompany = !hasCompany"
          >
            <Icon :name="hasCompany ? 'i-heroicons-x-mark' : 'i-heroicons-plus'" class="size-4 shrink-0" aria-hidden="true" />
            {{ publicCopy(hasCompany ? 'pillarRemoveCompany' : 'pillarAddCompany') }}
          </button>
        </div>
        <div v-else class="flex flex-wrap items-center justify-center gap-3 sm:justify-between lg:block">
          <span class="hidden font-semibold lg:block">{{ publicCopy('pillarAccentColor') }}</span>
          <div role="group" :aria-label="publicCopy('pillarAccentColor')" class="flex flex-wrap gap-3 px-1 lg:mt-4 lg:mb-6">
            <button
              v-for="(color, index) in colors"
              :key="color.key"
              type="button"
              class="grid size-7 place-items-center rounded-full text-white outline-offset-2 aria-pressed:outline-2"
              :aria-label="publicCopy(color.key)"
              :aria-pressed="colorIndex === index"
              :style="{ backgroundColor: color.value, outlineColor: color.value }"
              @click="colorIndex = index"
            >
              <Icon v-if="colorIndex === index" name="i-heroicons-check" class="size-4" aria-hidden="true" />
            </button>
          </div>
          <span class="hidden font-semibold lg:block">{{ publicCopy('pillarButtonStyle') }}</span>
          <PillarOptions
            v-model="shape"
            :label="publicCopy('pillarButtonStyle')"
            :options="[publicCopy('pillarRounded'), publicCopy('pillarPill')]"
            class="lg:mt-3 lg:*:px-1!"
          />
        </div>
      </div>

      <div class="grid min-w-0 place-items-center bg-slate-100/80 p-2.5 sm:p-6">
        <div class="w-full max-w-[470px] space-y-3 rounded-xl bg-white p-3.5 text-[13px] shadow-xs ring-1 ring-slate-200/80 sm:px-6 sm:py-5">
          <p class="text-xl font-semibold tracking-tight">{{ eventName }}</p>
          <div class="grid gap-3 sm:grid-cols-2">
            <div v-for="field in inputs" :key="field.key" :class="{ 'sm:col-span-2': field === company }">
              <p class="mb-1.5 font-medium">{{ publicCopy(field.key) }}</p>
              <div class="flex min-h-9 items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-2 text-xs text-slate-600">
                <Icon :name="field.icon" class="size-4 shrink-0 text-slate-400" aria-hidden="true" />
                <span class="wrap-anywhere">{{ field.value }}</span>
              </div>
            </div>
          </div>
          <div>
            <p class="mb-1.5 font-medium">{{ publicCopy('pillarTicket') }}</p>
            <div class="grid grid-cols-2 gap-2" role="group" :aria-label="publicCopy('pillarTicket')">
              <button
                v-for="choice in tickets"
                :key="choice"
                type="button"
                :aria-pressed="ticket === choice"
                class="flex min-h-9 items-center justify-center gap-2 rounded-lg border border-slate-200 p-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 aria-pressed:border-(--accent) aria-pressed:text-(--accent)"
                :class="{ 'bg-[color-mix(in_srgb,var(--accent)_6%,white)]': ticket === choice }"
                @click="ticket = choice"
              >
                <span v-if="ticket === choice" class="size-1.5 shrink-0 rounded-full bg-current" />
                {{ publicCopy(choice) }}
              </button>
            </div>
          </div>
          <button
            type="button"
            class="flex min-h-10 w-full items-center justify-center gap-2 bg-(--accent) px-3 py-2 font-medium text-white hover:brightness-95"
            :class="shape ? 'rounded-full' : 'rounded-lg'"
            @click="sendExample"
          >
            {{ publicCopy('coreDemoSubmit') }}
            <Icon name="i-heroicons-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
          </button>
        </div>
      </div>
    </div>

    <div v-show="showResponses" id="registration-responses" class="mx-auto max-w-2xl p-4 sm:p-6">
      <p ref="responseTitle" tabindex="-1" class="text-lg font-semibold tracking-tight">{{ publicCopy('pillarRegistrationResponses') }}</p>
      <ul class="my-4 divide-y divide-slate-100 border-y border-slate-100">
        <li v-for="row in responses" :key="row.name" class="flex items-center gap-2 py-3 text-sm sm:gap-3">
          <span class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-medium" :class="row.color">{{ row.initials }}</span>
          <span class="min-w-0 font-medium wrap-anywhere">
            {{ row.name }}
            <span v-if="row.note" class="block text-xs font-normal text-slate-600">{{ row.note }}</span>
          </span>
          <span class="ml-auto text-xs text-slate-600">{{ publicCopy(row.ticket) }}</span>
        </li>
      </ul>
      <UButton color="neutral" variant="outline" icon="i-heroicons-arrow-left" :label="publicCopy('pillarBackToForm')" @click="returnToForm" />
    </div>
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const eventName = publicCopy('pillarEvent')
const mode = ref(0)
const colors = [
  { key: 'pillarBlue', value: '#155dfb' },
  { key: 'pillarViolet', value: '#7437d1' },
  { key: 'pillarEmerald', value: '#047857' },
  { key: 'pillarRose', value: '#c82452' },
]
const colorIndex = ref(0)
const shape = ref(0)
const hasCompany = ref(false)
const contact = [
  { key: 'fullName', icon: 'i-heroicons-user', value: 'Marie Dubois' },
  { key: 'email', icon: 'i-heroicons-envelope', value: 'marie@example.com' },
]
const company = { key: 'pillarCompany', icon: 'i-heroicons-building-office', value: 'Atelier Nord' }
const inputs = computed(() => hasCompany.value ? [...contact, company] : contact)
const fields = computed(() => [...inputs.value, { key: 'pillarTicket', icon: 'i-lucide-circle-dot' }])
const tickets = ['pillarVisitor', 'pillarTeam']
const ticket = ref(tickets[0])
const showResponses = ref(false)
const responseTitle = useTemplateRef('responseTitle')
const responsesToggle = useTemplateRef('responsesToggle')
const sample = ref(null)
const examples = [
  { initials: 'ER', name: 'Elena Ruiz', ticket: 'pillarTeam', color: 'bg-violet-100 text-violet-700' },
  { initials: 'LM', name: 'Luca Martin', ticket: 'pillarVisitor', color: 'bg-emerald-100 text-emerald-700' },
  { initials: 'JK', name: 'Jo Kim', ticket: 'pillarTeam', color: 'bg-amber-100 text-amber-800' },
]
const responses = computed(() => sample.value ? [sample.value, ...examples] : examples)

function returnToForm() {
  showResponses.value = false
  nextTick(() => responsesToggle.value?.focus({ preventScroll: true }))
}

function sendExample() {
  sample.value = {
    name: contact[0].value,
    initials: 'MD',
    ticket: ticket.value,
    note: inputs.value.slice(1).map(input => input.value).join(' · '),
    color: 'bg-blue-100 text-blue-700',
  }
  showResponses.value = true
  nextTick(() => responseTitle.value?.focus({ preventScroll: true }))
}
</script>
