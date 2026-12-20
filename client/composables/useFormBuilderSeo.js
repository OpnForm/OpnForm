export function useFormBuilderSeo({ title, description, faqs }) {
  const { publicCopy, publicPath, publicLanguage } = usePublicSite()
  const { path } = useRoute()

  useOpnSeoMeta({ title, description })
  useJsonLd(`${path}-schema`, buildSchemaGraph([
    buildOrganizationSchema(),
    buildWebsiteSchema(),
    useFormBuilderAppSchema(description),
    { ...buildWebPageSchema({ name: title, description, path }), inLanguage: publicLanguage.value },
    buildBreadcrumbSchema([
      { name: publicCopy('home'), path: publicPath('/') },
      { name: title, path },
    ]),
    { ...buildFaqSchema(faqs), inLanguage: publicLanguage.value },
  ]))
}
