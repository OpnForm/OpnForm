export function useFormBuilderAppSchema(description) {
  const { publicCopy, publicPath } = usePublicSite()
  const app = buildSoftwareApplicationSchema({ description })
  app.offers.name = publicCopy('freePlanName')
  app.offers.url = resolveSchemaUrl(publicPath({ name: 'pricing' }))
  return app
}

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
