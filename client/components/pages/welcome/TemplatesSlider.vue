<template>
  <div class="mx-auto max-w-266">
    <div class="max-w-lg mx-auto text-center md:px-1">
      <SiteSectionTitle>
        {{ publicCopy('financialServicesTemplates') }}
      </SiteSectionTitle>
      <p
        class="mt-4 text-base font-normal text-neutral-600 leading-7"
      >
        {{ publicCopy('adaptTemplatesToYourNeeds') }}
      </p>
    </div>
    <div class="my-3 flex justify-center">
      <NuxtLink :to="{ name: 'templates' }">
        {{ publicCopy('seeAllTemplates') }}
        <svg
          class="h-4 w-4 inline"
          xmlns="http://www.w3.org/2000/svg"
          viewBox="0 0 20 20"
          fill="currentColor"
          aria-hidden="true"
        >
          <path
            fill-rule="evenodd"
            d="M10.293 3.293a1 1 0 011.414 0l6 6a1 1 0 010 1.414l-6 6a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-4.293-4.293a1 1 0 010-1.414z"
            clip-rule="evenodd"
          />
        </svg>
      </NuxtLink>
    </div>

    <div
      v-if="loading || sliderTemplates?.length"
      :aria-busy="loading"
      class="mt-7 grid grid-cols-1 gap-4 max-sm:[&>*:nth-child(n+4)]:hidden sm:mt-12 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3"
    >
      <template v-if="loading">
        <TemplateCardSkeleton v-for="i in limit" :key="i" />
      </template>
      <template v-else>
        <SingleTemplate
          v-for="template in sliderTemplates"
          :key="template.slug"
          lang="en"
          :template="template"
        />
      </template>
    </div>
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const limit = 6
const { data: sliderTemplates, isPending: loading } = useTemplates().catalog({ limit })
</script>
