import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PlanTag from '~/components/app/PlanTag.vue'
import FormCustomCode from '~/components/open/forms/components/form-components/FormCustomCode.vue'
import FormCustomSeo from '~/components/open/forms/components/form-components/FormCustomSeo.vue'
import { useWorkingFormStore } from '~/stores/working_form'

const flags = vi.hoisted(() => ({ read: vi.fn() }))
const alertError = vi.hoisted(() => vi.fn())
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ error: alertError }) }))
const billing = vi.hoisted(() => ({
  activeWorkspace: { plan_tier: 'pro', features: ['form_custom_code'] },
}))
mockNuxtImport('useFeatureFlag', () => flags.read)
mockNuxtImport('useCrisp', () => () => ({}))
mockNuxtImport('useAppModals', () => () => ({ openSubscriptionModal: vi.fn() }))
mockNuxtImport('useAuth', () => () => ({ user: () => ({ data: { value: { id: 1 } } }) }))
mockNuxtImport('useCurrentWorkspace', () => () => ({ current: { value: billing.activeWorkspace } }))
mockNuxtImport('usePlanFeatures', () => () => ({
  getRequiredTier: () => 'pro',
  hasFeature: (feature: string) => billing.activeWorkspace.features.includes(feature),
}))
mockNuxtImport('useBillingUpsell', () => () => ({
  currentWorkspaceTier: { value: billing.activeWorkspace.plan_tier },
  getTierDisplayName: (tier: string) => tier,
  tierMeetsRequirement: (tier: string) => tier === 'pro',
}))

const domain = 'forms.example.test'

describe('form editor custom code eligibility', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    flags.read.mockReset().mockImplementation((flag) => flag === 'custom_domains')
  })

  it('updates eligibility when switching workspaces or removing the assigned domain', () => {
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain })
    store.editorWorkspace = { features: ['custom_domain'], custom_domains: [domain] }
    expect(store.isCustomCodeAllowed).toBe(false)

    store.editorWorkspace = { features: ['custom_domain', 'form_custom_code'], custom_domains: [domain] }
    expect(store.isCustomCodeAllowed).toBe(true)

    store.editorWorkspace = { features: ['form_custom_code'], custom_domains: ['other.example.test'] }
    expect(store.isCustomCodeAllowed).toBe(false)

    store.editorWorkspace = { features: ['form_custom_code'], custom_domains: [domain] }
    store.content.custom_domain = null
    expect(store.isCustomCodeAllowed).toBe(false)
  })

  it.each([
    ['free', 'pro', 'PRO'],
    ['pro', 'free', ''],
  ])('uses the %s form workspace for the upgrade badge when the active workspace is %s', (formTier, activeTier, badge) => {
    flags.read.mockImplementation((flag) => ['custom_domains', 'billing.enabled'].includes(flag))
    billing.activeWorkspace = { plan_tier: activeTier, features: activeTier === 'pro' ? ['form_custom_code'] : [] }
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain })
    store.editorWorkspace = {
      features: formTier === 'pro' ? ['form_custom_code'] : [],
      plan_tier: formTier,
      required_tiers: { form_custom_code: 'pro' },
      custom_domains: [domain],
    }

    const wrapper = shallowMount(FormCustomCode, {
      global: { renderStubDefaultSlot: true, stubs: { PlanTag: false, TrackClick: true, UButton: true } },
    })
    const codeTag = wrapper.findAllComponents(PlanTag).find(tag => tag.props('feature') === 'form_custom_code')
    expect(codeTag?.text()).toBe(badge)
    wrapper.unmount()
  })

  it('lists the form workspace domains without clearing a stored assignment on mount', () => {
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain, seo_meta: {} })
    store.editorWorkspace = { custom_domains: ['new.example.test'] }
    const wrapper = shallowMount(FormCustomSeo, {
      global: { renderStubDefaultSlot: true, stubs: { UButton: true } },
    })

    expect(wrapper.getComponent({ name: 'SelectInput' }).props('options')).toEqual([
      { name: 'new.example.test', value: 'new.example.test' },
    ])
    expect(store.content.custom_domain).toBe(domain)
    wrapper.unmount()
  })

  it('only duplicates an existing code block when the workspace can add code', () => {
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain, properties: [{ id: 'existing', type: 'nf-code' }] })
    const blocked = vi.spyOn(store, 'showCustomCodeDisabledAlert').mockImplementation(() => {})
    vi.spyOn(store, 'openSettingsForField').mockImplementation(() => {})

    store.editorWorkspace = { features: [], custom_domains: [domain] }
    store.duplicateField(0)
    expect(store.formBlocks).toHaveLength(1)
    expect(blocked).toHaveBeenCalledOnce()

    store.editorWorkspace = { features: ['form_custom_code'], custom_domains: [domain] }
    store.duplicateField(0)
    expect(store.formBlocks).toHaveLength(2)
    expect(store.formBlocks[1].id).not.toBe('existing')
  })

  it('keeps allowed generated fields and reports when generated code is filtered', () => {
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain, properties: [] })
    store.editorWorkspace = { features: [], custom_domains: [domain] }
    const blocked = vi.spyOn(store, 'showCustomCodeDisabledAlert').mockImplementation(() => {})
    const code = { id: 'code', type: 'nf-code' }
    const email = { id: 'email', type: 'email' }

    expect(store.addGeneratedFields([code, email])).toBe(1)
    expect(store.formBlocks).toEqual([email])
    expect(blocked).toHaveBeenCalledOnce()
    expect(store.addGeneratedFields([code])).toBe(0)

    store.editorWorkspace = { features: ['form_custom_code'], custom_domains: [domain] }
    expect(store.addGeneratedFields([code])).toBe(1)
    expect(store.formBlocks).toEqual([email, code])
  })

  it.each([false, true])('respects hide_docs=%s in the self-hosted custom code warning', (hideDocs) => {
    flags.read.mockImplementation((flag) => flag === 'self_hosted' || (flag === 'branding.hide_docs' && hideDocs))
    useWorkingFormStore().showCustomCodeDisabledAlert()
    const [message, , { actions }] = alertError.mock.lastCall!
    expect(message.includes('technical docs')).toBe(!hideDocs)
    expect(actions.map(action => action.label)).toEqual(hideDocs ? [] : ['View docs'])
  })

  it.each([false, true])('respects the self-hosted opt-in (%s) even with an assigned domain', (optIn) => {
    flags.read.mockImplementation((flag) => flag !== 'custom_code.enable_self_hosted' || optIn)
    const store = useWorkingFormStore()
    store.set({ custom_domain: domain })
    store.editorWorkspace = { features: ['form_custom_code'], custom_domains: [domain] }
    expect(store.isCustomCodeAllowed).toBe(optIn)
  })
})
