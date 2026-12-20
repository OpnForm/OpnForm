export const FORM_CUSTOM_CODE_REQUIREMENTS = 'Form custom code is available on Pro and higher with a registered custom domain assigned to the form.'

export function selfHostedCustomCodeHelp(hideDocs) {
  const message = 'Custom code is disabled for safety on self-hosted. Enable via CUSTOM_CODE_ENABLE_SELF_HOSTED=true.'
  return hideDocs ? message : message + ' See technical docs: https://docs.opnform.com/deployment/enterprise-features/custom-code'
}

export function isFormCustomCodeAllowed({ domain, workspace, selfHosted, selfHostedOptIn, customDomainsEnabled }) {
  if (selfHosted) return !!selfHostedOptIn

  return !!(customDomainsEnabled && typeof domain === 'string' && domain
    && workspace?.features?.includes('form_custom_code')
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
