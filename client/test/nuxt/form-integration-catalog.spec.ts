import { ref } from 'vue'
import { expect, it, vi } from 'vitest'
import { useFormIntegrations } from '~/composables/query/forms/useFormIntegrations'

vi.mock('@tanstack/vue-query', async importOriginal => ({
  ...await importOriginal<typeof import('@tanstack/vue-query')>(),
  useQueryClient: () => ({}),
}))
vi.mock('~/composables/useFeatureFlag.js', () => ({ useFeatureFlag: () => true }))
vi.mock('~/composables/useWorkspaceAbilities.js', () => ({
  useWorkspaceAbilities: () => ({
    currentWorkspaceTier: ref('free'),
    tierMeetsRequirement: (tier: string, requiredTier: string) => requiredTier === 'free' || tier === 'pro',
  }),
}))

it('uses the form workspace tier for paid integrations even if the selected workspace is free', () => {
  const formWorkspaceTier = ref('pro')
  const { availableIntegrations } = useFormIntegrations({ workspaceTier: formWorkspaceTier })

  expect(useFormIntegrations().availableIntegrations.value.get('slack').requires_upgrade).toBe(true)
  expect(availableIntegrations.value.get('slack').requires_upgrade).toBe(false)

  formWorkspaceTier.value = 'free'
  expect(availableIntegrations.value.get('slack').requires_upgrade).toBe(true)
})
