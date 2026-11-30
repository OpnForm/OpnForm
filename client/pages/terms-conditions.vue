<template>
  <div>
    <div class="mt-6 flex flex-col">
      <div class="w-full md:max-w-3xl md:mx-auto px-4 md:pt-16">
        <h1 class="sm:text-5xl">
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
