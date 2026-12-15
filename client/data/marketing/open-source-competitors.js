export const openSourceCompetitors = [
  { label: 'OpnForm', href: 'https://github.com/OpnForm/OpnForm', highlight: true },
  { label: 'Formbricks', href: 'https://formbricks.com/docs/self-hosting/overview' },
  { label: 'HeyForm', href: 'https://github.com/heyform/heyform' },
  { label: 'LimeSurvey', href: 'https://www.limesurvey.org/manual/Quick_start_guide' },
  { label: 'Form.io', href: 'https://github.com/formio/formio' },
]

export function getOpenSourceRows(t) {
  return [
    { label: t('pillarCoreLicense'), values: ['AGPLv3', 'AGPLv3', 'AGPLv3', 'GPLv2+', 'OSL 3.0'] },
    {
      label: t('pillarFocus'),
      values: [t('pillarFormsWorkflows'), t('pillarProductSurveys'), t('formsAndSurveys'), t('pillarResearch'), t('pillarEmbeddedApis')],
    },
    {
      label: t('pillarEditor'),
      values: [t('noCodeRequired'), t('pillarFeedback'), t('noCodeRequired'), t('pillarResearchTeams'), t('pillarLowCode')],
    },
    {
      label: t('pillarManaged'),
      values: ['OpnForm Cloud', 'Formbricks Cloud', 'HeyForm Cloud', 'LimeSurvey Cloud', 'Form.io Cloud'],
    },
    {
      label: t('integrationsAutomation'),
      values: [t('pillarOpnApis'), t('pillarClientApis'), t('webhooksIntegrations'), 'RemoteControl API, plugins', 'API, SDK'],
    },
    {
      label: t('pillarTradeoff'),
      values: [t('pillarCommercial'), t('pillarExperience'), t('pillarConversational'), t('pillarSurveyFocus'), t('pillarEngineering')],
    },
    {
      label: t('pillarUseCases'),
      values: [t('pillarTeams'), t('pillarExperienceSurveys'), t('pillarSmallTeams'), t('pillarMultilingual'), t('pillarDevApps')],
    },
  ]
}

export const detailedComparisons = [
  { label: 'Formbricks', name: 'opnform-vs-formbricks', description: 'pillarProductSurveys', icon: 'i-heroicons-chart-bar' },
  { label: 'HeyForm', name: 'opnform-vs-heyform', description: 'compareHeyformSubtitle', icon: 'i-heroicons-chat-bubble-left-right' },
  { label: 'Form.io', name: 'opnform-vs-formio', description: 'compareFormioSubtitle', icon: 'i-heroicons-code-bracket' },
]

export const saasComparisons = [
  { label: 'Typeform', name: 'opnform-vs-typeform' },
  { label: 'Jotform', name: 'opnform-vs-jotform' },
  { label: 'Tally', name: 'opnform-vs-tally' },
  { label: 'Fillout', name: 'opnform-vs-fillout' },
  { label: 'Google Forms', name: 'opnform-vs-googleforms' },
]
