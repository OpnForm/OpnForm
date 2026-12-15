import { useWorkingFormStore } from '~/stores/working_form'
import { filterNewFormCustomCode } from '~/lib/forms/custom-code-eligibility.js'

export function useNewFormCustomCode(workspace) {
  const workingFormStore = useWorkingFormStore()

  return (form) => {
    const filtered = filterNewFormCustomCode(form, {
      workspace: workspace?.value,
      selfHosted: useFeatureFlag('self_hosted'),
      selfHostedOptIn: useFeatureFlag('custom_code.enable_self_hosted'),
      customDomainsEnabled: useFeatureFlag('custom_domains'),
    })
    if (filtered !== form) workingFormStore.showCustomCodeDisabledAlert()
    return filtered
  }
}
