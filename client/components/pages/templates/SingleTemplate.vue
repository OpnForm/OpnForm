<template>
  <component
    :is="template.slug ? NuxtLink : 'div'"
    v-if="template"
    :to="template.slug ? { name: 'templates-slug', params: { slug: template.slug } } : undefined"
    :aria-label="template.slug ? template.name : undefined"
    class="group relative block overflow-hidden rounded-2xl border border-neutral-200 hover:no-underline focus-visible:outline-2 focus-visible:outline-blue-600 sm:rounded-3xl"
  >
    <div v-if="template.is_new" class="pointer-events-none absolute top-0 right-0 p-3 z-10">
      <span
        class="inline-flex items-center gap-1 rounded-full bg-blue-500 px-2 py-1 text-xs font-medium text-white"
      >
        <svg
          aria-hidden="true"
          class="h-3 w-3"
          xmlns="http://www.w3.org/2000/svg"
          viewBox="0 0 20 20"
          fill="currentColor"
        >
          <path
            fill-rule="evenodd"
            d="M5 2a1 1 0 011 1v1h1a1 1 0 010 2H6v1a1 1 0 01-2 0V6H3a1 1 0 010-2h1V3a1 1 0 011-1zm0 10a1 1 0 011 1v1h1a1 1 0 110 2H6v1a1 1 0 11-2 0v-1H3a1 1 0 110-2h1v-1a1 1 0 011-1zM12 2a1 1 0 01.967.744L14.146 7.2 17.5 9.134a1 1 0 010 1.732l-3.354 1.935-1.18 4.455a1 1 0 01-1.933 0L9.854 12.8 6.5 10.866a1 1 0 010-1.732l3.354-1.935 1.18-4.455A1 1 0 0112 2z"
            clip-rule="evenodd"
          />
        </svg>
        New
      </span>
    </div>

    <div class="w-full aspect-video sm:aspect-[4/3] overflow-hidden bg-neutral-100">
      <img
        v-if="template.image_url && !imageError"
        class="group-hover:scale-105 transition-transform duration-300 h-full object-cover w-full"
        :src="template.image_url"
        alt=""
        loading="lazy"
        @error="imageError = true"
      />
      <div
        v-else
        class="h-full w-full flex items-center justify-center"
      >
        <UIcon
          name="i-heroicons-document-duplicate"
          class="h-16 w-16 text-neutral-400"
        />
      </div>
    </div>
    <div class="px-4 pt-4 pb-3 sm:px-5 sm:pt-5 sm:pb-4">
      <p
        class="text-lg font-semibold leading-snug text-neutral-900 group-hover:text-neutral-600 transition-colors duration-150"
      >
        {{ template.name }}
      </p>
      <p
        class="line-clamp-2 mt-1.5 text-sm leading-relaxed text-neutral-500"
      >
        {{ cleanQuotes(template.short_description) }}
      </p>
    </div>

    <template-tags
      :template="template"
      class="flex mt-2 items-center flex-wrap gap-2 px-4 pb-4 sm:px-5 sm:pb-5"
    />
  </component>
</template>

<script setup>
import { NuxtLink } from '#components'
import { cleanQuotes } from '~/lib/utils'
import TemplateTags from "./TemplateTags.vue"

defineProps({
  template: { type: Object, required: true },
})

const imageError = ref(false)
</script>
