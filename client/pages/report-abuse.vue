<template>
  <div>
    <h1 class="mx-auto max-w-3xl px-4 pt-8 text-3xl font-semibold">
      {{ publicCopy('reportAbuse323020') }}
    </h1>
    <p class="mx-auto mt-4 max-w-3xl px-4 leading-7 text-neutral-700">
      {{ publicCopy('reportAbuseInstructions') }}
    </p>
    <div
      class="mx-auto mt-4 w-full max-w-3xl"
    >
      <iframe
        id="opnform-form-abuse-report-wnociq"
        style="border:none;width:100%;min-height: 1000px;"
        :title="publicCopy('reportAbuse323020')"
        src="https://opnform.com/forms/opnform-form-abuse-report-wnociq"
      />
    </div>
    <open-form-footer />
  </div>
</template>

<script setup>

const { publicCopy } = usePublicSite()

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
