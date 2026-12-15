<template>
  <SiteSection id="data-residency" muted compact>
    <CloudDataResidency
      :title="publicCopy('pillarCloudTitle')"
      :description="publicCopy('pillarCloudDescription')"
    />
    <div class="mt-6 grid gap-4 sm:mt-12 sm:gap-6 md:grid-cols-2">
      <SiteFeatureCard
        icon="i-heroicons-cloud"
        color="blue"
        variant="raised"
        title="OpnForm Cloud"
        :description="publicCopy('pillarManagedDescription')"
        :to="publicPath({ name: 'pricing' })"
      />
      <SiteFeatureCard
        icon="i-heroicons-server-stack"
        color="emerald"
        variant="raised"
        :title="publicCopy('selfHosting')"
        :description="publicCopy('pillarOperator')"
        :to="selfHosted ? '#editions' : publicPath({ name: 'self-hosted-form-builder' })"
      />
    </div>
    <p class="mt-4 text-sm leading-5 text-pretty text-neutral-600 sm:text-center">
      {{ publicCopy('pillarIntegrationNote') }}
    </p>
  </SiteSection>
</template>

<script setup>
defineProps({ selfHosted: Boolean })

const { publicCopy, publicPath } = usePublicSite()
</script>
