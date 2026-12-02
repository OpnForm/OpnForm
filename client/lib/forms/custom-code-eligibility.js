export function isFormCustomCodeAllowed({ domain, workspace, selfHosted, selfHostedOptIn, customDomainsEnabled }) {
  if (selfHosted) return !!selfHostedOptIn

  return !!(customDomainsEnabled && typeof domain === 'string' && domain
    && workspace?.features?.includes('custom_code')
    && workspace?.custom_domains?.includes(domain.toLowerCase()))
}

export function filterNewFormCustomCode(form, access) {
  if (isFormCustomCodeAllowed({ ...access, domain: form.custom_domain })) {
    return form
  }

  const properties = form.properties?.filter(field => field?.type !== 'nf-code')
  if (!form.custom_code && properties?.length === form.properties?.length) {
    return form
  }

  return { ...form, custom_code: null, properties }
}
