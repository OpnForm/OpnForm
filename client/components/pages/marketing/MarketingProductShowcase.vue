<template>
  <SiteSection :eyebrow="publicCopy('features')">
    <template #title>{{ publicCopy('everythingYouExpectFromAModernForm') }}</template>
    <div class="grid gap-4 sm:gap-6 lg:grid-cols-3">
      <SiteFeatureCard
        v-for="feature in features"
        :key="feature.title"
        :icon="feature.icon"
        :color="feature.color"
        :title="publicCopy(feature.title)"
        :description="publicCopy(feature.description)"
        :image="featureImage(feature.image)"
        variant="raised"
      />
    </div>
    <SiteActions class="mt-6 sm:mt-10">
      <SiteButton
        color="neutral"
        variant="outline"
        :to="publicPath({ name: 'features' })"
        :label="publicCopy('exploreAllFeatures')"
        trailing-icon="i-heroicons-arrow-right"
      />
    </SiteActions>
  </SiteSection>
</template>

<script setup>
const { publicCopy, publicPath } = usePublicSite()
const features = [
  { icon: 'i-heroicons-cursor-arrow-rays', color: 'blue', title: 'modernFormBuilder', description: 'pillarBuilder', image: 'no-code-builder' },
  { icon: 'i-heroicons-inbox-stack', color: 'emerald', title: 'unlimitedSubmissions079c80', description: 'pillarResponses', image: 'unlimited-submissions' },
  { icon: 'i-heroicons-bolt', color: 'violet', title: 'integrationsAutomation', description: 'pillarAutomations', image: 'automations' },
]

function featureImage(name) {
  const base = `/img/pages/open-source-form-builder/feature-${name}`
  return {
    width: 640,
    height: 427,
    src: `${base}-640.webp`,
    srcset: [640, 960, 1280].map(width => `${base}-${width}.webp ${width}w`).join(', '),
    sizes: '(min-width: 1024px) 340px, (min-width: 640px) 500px, 88vw',
  }
}
</script>
