<template>
  <div class="flex min-h-full flex-col">
    <Breadcrumb :path="breadcrumbs" />
    <p v-if="!category" class="my-4 text-center">
      We could not find this {{ group === 'types' ? 'type' : 'industry' }}.
    </p>
    <template v-else>
      <section class="border-b border-neutral-200 bg-neutral-50 px-4 py-8 sm:py-16">
        <SiteHero>
          <template #eyebrow>
            <span class="font-semibold text-blue-600">{{ category.name }}</span>
          </template>
          <template #title>{{ category.meta_title }}</template>
          <template #description>{{ category.meta_description }}</template>
        </SiteHero>
      </section>

      <TemplatesList
        class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 sm:py-12 lg:px-8"
        :templates="templates"
        :loading="loading"
        :filter-types="group !== 'types'"
        :filter-industries="group !== 'industries'"
        :show-industries="false"
      >
        <template #before-lists>
          <section class="border-t border-neutral-200 py-7 sm:py-12">
            <p class="mx-auto max-w-3xl leading-7 text-neutral-600">{{ category.description }}</p>
          </section>
        </template>
      </TemplatesList>
    </template>
    <OpenFormFooter />
  </div>
</template>

<script setup>
import Breadcrumb from '~/components/app/Breadcrumb.vue'
import { useTemplateMeta } from '~/composables/data/useTemplateMeta'

const props = defineProps({
  group: { type: String, required: true, validator: group => ['types', 'industries'].includes(group) },
})

const route = useRoute()
const selfHosted = useFeatureFlag('self_hosted')
const metadata = useTemplateMeta()
const category = computed(() => metadata[props.group].get(route.params.slug))
const { data, isPending: loading } = useTemplates().catalog()
const templates = computed(() => (data.value ?? []).filter(item => item[props.group]?.includes(route.params.slug)))
const breadcrumbs = computed(() => [
  { to: { name: 'templates' }, name: 'Templates' },
  ...(category.value ? [{ name: category.value.name }] : []),
])

useOpnSeoMeta({
  title: () => category.value?.meta_title ?? 'Form Templates',
  description: () => category.value?.meta_description ?? 'Our collection of beautiful templates to create your own forms!',
})

useHead({
  titleTemplate: (title) => {
    if (!title) return 'Form Templates - OpnForm'
    if (!category.value || title.length >= 60 || /opnform/i.test(title)) return title
    return title + ' - OpnForm'
  },
})

useJsonLd('template-category-schema', computed(() => {
  if (!category.value || selfHosted) return null

  const path = route.path
  return buildSchemaGraph([
    buildCollectionPageSchema({
      name: category.value.meta_title,
      description: category.value.meta_description,
      path,
    }),
    buildBreadcrumbSchema([
      { name: 'Home', path: '/' },
      { name: 'Templates', path: '/templates' },
      { name: category.value.name, path },
    ]),
    buildItemListSchema(
      templates.value.map(template => ({
        name: template.name,
        path: `/templates/${template.slug}`,
      })),
      { path, name: `${category.value.name} templates` },
    ),
  ])
}))
</script>
