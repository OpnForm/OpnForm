<template>
  <aside class="mx-auto my-8 flex max-w-5xl flex-col items-start gap-4 rounded-2xl border border-blue-100 bg-blue-50 p-6 sm:flex-row sm:items-center sm:justify-between">
    <p class="font-semibold text-neutral-900">
      {{ publicCopy('chatgptPluginHeadline') }}
    </p>
    <UButton
      to="/form-builder-for-chatgpt"
      variant="outline"
      trailing-icon="i-heroicons-arrow-right-20-solid"
      :label="publicCopy('chatgptPluginLearnMore')"
    />
  </aside>
</template>

<script setup>
const { publicCopy } = usePublicSite()
</script>
