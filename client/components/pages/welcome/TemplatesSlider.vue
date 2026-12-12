<template>
  <div class="mx-auto max-w-266">
    <div class="max-w-lg mx-auto text-center md:px-1">
      <!-- <p class="text-lg font-semibold leading-8 tracking-tight text-blue-500">
        Single or multi-page forms
      </p> -->
      <h2
        class="text-3xl sm:text-5xl sm:leading-14 font-semibold text-gray-950 tracking-[-1%]"
      >
        {{ publicCopy('financialServicesTemplates') }}
      </h2>
      <p
        class="mt-4 text-base font-normal text-gray-600 leading-7 tracking-[-1.1%]"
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
      v-if="sliderTemplates && sliderTemplates.length"
      class="mt-12 grid gap-6 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3"
    >
      <single-template
        lang="en"
        v-for="template in sliderTemplates"
        :key="template.slug"
        :template="template"
      />
    </div>
  </div>
</template>

<script setup>
import SingleTemplate from "../templates/SingleTemplate.vue"

const { list } = useTemplates()
const { publicCopy } = usePublicSite()
const { data: templates } = list({ params: { limit: 10 } })
const sliderTemplates = computed(() => templates.value ?? [])
</script>
