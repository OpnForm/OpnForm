<template>
  <SiteSection id="data-residency" muted>
    <CloudDataResidency
      :title="publicCopy('pillarCloudTitle')"
      :description="publicCopy('hostedOpnformDataIsStoredInFrance')"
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
  </SiteSection>
</template>

<script setup>
defineProps({ selfHosted: Boolean })

const { publicCopy, publicPath } = usePublicSite()
</script>
