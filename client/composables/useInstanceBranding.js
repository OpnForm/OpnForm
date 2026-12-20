// Only the API's effective settings may override application-wide defaults.
// Existing Docker presentation variables stay limited to the welcome page and navbar.
export function useInstanceBranding() {
  const flags = useState('featureFlags', () => ({}))
  const branding = computed(() => flags.value.self_hosted ? flags.value.branding || {} : {})
  const appName = computed(() => branding.value.name || 'OpnForm')
  const withAppName = text => text.replaceAll('OpnForm', () => appName.value)
  const presentation = useSelfHostedPresentation()
  const instanceName = computed(() => branding.value.name || presentation.name)
  const instanceLogoUrl = computed(() => branding.value.logo_url || presentation.logoUrl)
  return { branding, appName, withAppName, instanceName, instanceLogoUrl }
}
