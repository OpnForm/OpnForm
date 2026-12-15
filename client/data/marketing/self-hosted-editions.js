import opnformConfig from '~/opnform.config.js'

export const selfHostedColumns = [
  { label: 'Community' },
  { label: 'Enterprise', highlight: true },
  { label: 'Cloud' },
]

export function getEditionRows(t) {
  const cloudPlan = t('pillarByPlan')
  return [
    { label: t('pillarTeamSize'), values: [t('licenseTwoUsers'), t('moreThan2Users'), cloudPlan] },
    { label: 'SSO', values: [t('licenseCommunitySso'), 'OIDC, SAML, LDAP', cloudPlan] },
    { label: t('brandingControl'), values: [t('licenseBrandingRequired'), t('whiteLabelingTheming'), cloudPlan] },
    { label: t('accessControl'), values: [t('licenseCoreWorkspaces'), t('pillarAdvancedControls'), cloudPlan] },
    { label: t('pillarUseCases'), values: [t('pillarSmallTeams'), t('pillarEnterpriseTeams'), t('pillarManaged')] },
    { label: t('deploymentOptions'), values: [t('selfHostedOnPremise'), t('pillarSupportedHosting'), t('hostedInFrance')] },
  ]
}

export function getDeploymentDocs(t) {
  return [
    { label: t('pillarHostingChoice'), href: 'https://docs.opnform.com/deployment/cloud-vs-self-hosting' },
    { label: t('enterpriseLicense'), href: 'https://docs.opnform.com/deployment/self-hosted-license' },
    { label: 'Docker', href: opnformConfig.links.self_hosting },
  ]
}
