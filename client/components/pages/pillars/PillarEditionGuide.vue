<template>
  <details class="group mb-5 mt-4" @toggle="updateSelection($event.currentTarget.open)">
    <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-2 font-medium text-blue-700 hover:underline [&::-webkit-details-marker]:hidden">
      <Icon name="i-heroicons-adjustments-horizontal" class="size-5 shrink-0" aria-hidden="true" />
      {{ publicCopy('pillarGuide') }}
      <Icon name="i-heroicons-chevron-down" class="size-4 shrink-0 group-open:rotate-180" aria-hidden="true" />
    </summary>
    <div class="my-3 grid items-center gap-5 rounded-2xl bg-slate-50 p-4 text-slate-800 sm:p-6 md:grid-cols-2 md:gap-8">
      <div>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="font-medium">{{ publicCopy('pillarUsers') }}</span>
          <PillarOptions
            v-model="teamSize"
            :label="publicCopy('pillarUsers')"
            :options="['1–2', publicCopy('pillarMoreUsers')]"
            class="bg-slate-200/80!"
          />
        </div>
        <UCheckbox v-model="governance" :label="publicCopy('pillarNeeds')" class="mt-4" />
      </div>
      <div aria-live="polite" class="border-slate-200 max-md:border-t max-md:pt-4 md:border-l md:pl-8">
        <p class="flex items-start gap-2 font-semibold text-blue-700">
          <Icon name="i-heroicons-check-circle" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
          {{ publicCopy(enterprise ? 'pillarChooseEnterprise' : 'pillarChooseCommunity') }}
        </p>
        <p class="mt-2 text-sm leading-6 text-pretty text-slate-600">
          {{ publicCopy(governance ? 'pillarEnterpriseTools' : teamSize ? 'pillarEnterpriseSize' : 'pillarCommunityReason') }}
        </p>
      </div>
    </div>
  </details>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const selected = defineModel({ type: String, default: '' })
const teamSize = ref(0)
const governance = ref(false)
const enterprise = computed(() => teamSize.value === 1 || governance.value)

function updateSelection(open) {
  selected.value = open ? (enterprise.value ? 'enterprise' : 'community') : ''
}

watch(enterprise, () => updateSelection(true))
</script>
