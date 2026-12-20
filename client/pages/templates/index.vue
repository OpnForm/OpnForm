<template>
  <div class="flex flex-col min-h-full border-t">
    <section class="py-8 sm:py-16 bg-neutral-50 border-b border-neutral-200">
      <div class="px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto">
        <div class="text-center max-w-xl mx-auto">
          <h1
            class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight text-neutral-900"
          >
            Form Templates
          </h1>
          <p class="text-neutral-600 mt-3 text-base sm:text-lg font-normal">
            Our collection of beautiful templates to create your own forms!
          </p>
        </div>
      </div>
    </section>

    <templates-list
      class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 sm:py-12 lg:px-8"
      :templates="templates"
      :loading="loading"
    />

    <OpenFormFooter />
  </div>
</template>

<script setup>
defineRouteRules({
  swr: 3600,
})

useOpnSeoMeta({
  title: "Form Templates",
  description:
    "Our collection of beautiful templates to create your own forms!",
})

const { data: templates, isPending: loading } = useTemplates().catalog()
</script>
