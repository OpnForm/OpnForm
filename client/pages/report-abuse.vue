<template>
  <div>
    <h1 class="mx-auto max-w-3xl px-5 pt-8 text-3xl font-semibold">
      {{ publicCopy('reportAbuse323020') }}
    </h1>
    <p class="mx-auto mt-4 max-w-3xl px-5 text-neutral-700">
      {{ publicCopy('reportAbuseInstructions') }}
    </p>
    <div
      class="h-screen w-screen mt-4"
      style="height: 100%;"
    >
      <iframe
        id="opnform-form-abuse-report-wnociq"
        style="border:none;width:100%;min-height: 1000px;"
        :title="publicCopy('reportAbuse323020')"
        :src="reportFormUrl"
      />
    </div>
    <open-form-footer />
  </div>
</template>

<script setup>

import { abuseReportSlug } from '~/lib/forms/abuse-report'

const { publicCopy, publicLocale } = usePublicSite()
const reportFormUrl = computed(() => publicLocale.value === 'en'
  ? `https://opnform.com/forms/${abuseReportSlug}`
  : `/forms/${abuseReportSlug}?lang=${publicLocale.value}`)

useOpnSeoMeta({
  title: publicCopy('reportAbuse323020'),
  description: publicCopy('reportAbuseInstructions'),
})
definePageMeta({
  middleware: ["self-hosted"]
})
defineRouteRules({
  swr: 3600,
})

useHead({
  script: [
    {
      src: '/widgets/iframe.min.js',
      onload: "initEmbed('opnform-form-abuse-report-wnociq')"
    }
  ]
})
</script>
