<template>
  <div>
    <div class="mt-6 flex flex-col">
      <div class="mx-auto w-full max-w-3xl px-4 pb-8 leading-7 wrap-anywhere md:pt-16">
        <h1 class="text-balance text-3xl font-semibold tracking-tight sm:text-5xl">
          {{ publicCopy('termsConditions') }}
        </h1>
        <NotionPage :block-map="blocks" :loading="loading" />
      </div>
    </div>
    <open-form-footer />
  </div>
</template>

<script setup>


const { publicCopy } = usePublicSite()

definePageMeta({
  middleware: ["self-hosted"]
})
const { blocks, loading } = await usePublicLegalDocument('terms')

useOpnSeoMeta({
  title: publicCopy('termsConditions'),
  description: publicCopy('termsConditionsDescription'),
})
</script>
