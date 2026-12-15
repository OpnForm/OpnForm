export function useFormBuilderSeo({ title, description, faqs }) {
  const { publicCopy, publicPath } = usePublicSite()
  const { path } = useRoute()

  useOpnSeoMeta({ title, description })
  useJsonLd(`${path}-schema`, buildSchemaGraph([
    buildOrganizationSchema(),
    buildWebsiteSchema(),
    buildSoftwareApplicationSchema(),
    buildWebPageSchema({ name: title, description, path }),
    buildBreadcrumbSchema([
      { name: publicCopy('home'), path: publicPath('/') },
      { name: title, path },
    ]),
    buildFaqSchema(faqs),
  ]))
}
