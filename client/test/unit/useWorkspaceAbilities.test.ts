import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { computed } from 'vue'
import { useWorkspaceAbilities } from '../../composables/useWorkspaceAbilities.js'

describe('useWorkspaceAbilities', () => {
  beforeEach(() => {
    globalThis.computed = computed
    globalThis.useCurrentWorkspace = () => ({ current: computed(() => ({ plan_tier: 'self_hosted' })) })
  })

  afterEach(() => {
    delete globalThis.computed
    delete globalThis.useCurrentWorkspace
  })

  it('ranks a licensed self-hosted workspace above every paid tier', () => {
    const { currentWorkspaceTier, tierMeetsRequirement } = useWorkspaceAbilities()

    for (const tier of ['free', 'pro', 'business', 'enterprise']) {
      expect(tierMeetsRequirement(currentWorkspaceTier.value, tier)).toBe(true)
    }
    expect(tierMeetsRequirement('free', 'self_hosted')).toBe(false)
  })
})
