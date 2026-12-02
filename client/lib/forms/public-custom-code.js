export function getPublicCustomCodeAccess({
  host, appHost, formDomain, customDomainsEnabled, selfHosted, selfHostedOptIn,
}) {
  if (selfHosted) {
    return { workspace: !!selfHostedOptIn, form: !!selfHostedOptIn }
  }

  const customOrigin = !!(customDomainsEnabled && host && appHost && host !== appHost)
  return {
    workspace: customOrigin,
    form: customOrigin && host === formDomain?.toLowerCase(),
  }
}
