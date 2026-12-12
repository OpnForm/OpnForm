import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia, storeToRefs } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick, readonly } from 'vue'
import FormAnalyticsSettings from '~/components/open/forms/components/form-components/FormAnalyticsSettings.vue'
import { applyEditorSettingsDefaults, initForm, setFormDefaults } from '~/composables/forms/initForm.js'
import { useForm } from '~/composables/useForm'
import { useWorkingFormStore } from '~/stores/working_form'

mockNuxtImport('useCrisp', () => () => ({}))

enableAutoUnmount(afterEach)
afterEach(() => vi.unstubAllGlobals())

function mountSettings() {
  return mount(FormAnalyticsSettings, {
    global: {
      renderStubDefaultSlot: true,
      stubs: { PlanTag: true, UButton: true, UTooltip: true, InputWrapper: true },
    },
  })
}

const emptyAnalytics = { provider: null, tracking_id: null }
const trackingInput = 'input[name="tracking_id"]'

describe('form analytics settings', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.stubGlobal('useWorkingFormStore', useWorkingFormStore)
    vi.stubGlobal('storeToRefs', storeToRefs)
  })

  it('initializes analytics before opening settings on a new guest form', () => {
    expect(initForm({}, true).data().analytics).toEqual(emptyAnalytics)
  })

  it.each([{}, { analytics: null }, { analytics: [] }])('renders an unconfigured form (%j)', (data) => {
    const store = useWorkingFormStore()
    store.set(useForm(data))
    const wrapper = mountSettings()
    expect(wrapper.findAll('[role="radio"]')).toHaveLength(3)
    expect(wrapper.find(trackingInput).exists()).toBe(false)
    expect(store.content.data().analytics).toEqual(emptyAnalytics)
  })

  it('edits a copy of analytics supplied by a read-only template', async () => {
    const analytics = readonly({ provider: 'gtm', tracking_id: 'GTM-TEMPLATE' })
    const store = useWorkingFormStore()
    store.set(useForm({ analytics }))
    const wrapper = mountSettings()
    await wrapper.get(trackingInput).setValue('GTM-EDITED')
    expect(store.content.data().analytics.tracking_id).toBe('GTM-EDITED')
    expect(analytics.tracking_id).toBe('GTM-TEMPLATE')
  })

  it('preserves a partial replacement and only writes to the current form', async () => {
    const store = useWorkingFormStore()
    const first = useForm({ analytics: { provider: 'gtm', tracking_id: 'GTM-FIRST' } })
    store.set(first)
    const wrapper = mountSettings()
    const partial = { tracking_id: 'GTM-SECOND', extra: true }
    store.set(useForm({ analytics: { ...partial } }))
    await nextTick()
    expect(store.content.analytics).toEqual({ provider: null, ...partial })
    expect(wrapper.find(trackingInput).exists()).toBe(false)

    store.set(useForm({ analytics: [] }))
    await nextTick()
    await wrapper.findAll('[role="radio"]').find(option => option.text() === 'Meta Pixel')!.trigger('click')
    await wrapper.get(trackingInput).setValue('123456')
    expect(JSON.parse(JSON.stringify(store.content.data())).analytics).toEqual({
      provider: 'meta_pixel', tracking_id: '123456',
    })
    expect(first.analytics).toEqual({ provider: 'gtm', tracking_id: 'GTM-FIRST' })
  })

  it('handles a reset and an in-place settings replacement while open', async () => {
    const store = useWorkingFormStore()
    store.set(initForm())
    const wrapper = mountSettings()
    store.reset()
    await nextTick()
    expect(wrapper.find('[role="radio"]').exists()).toBe(false)
    store.set(useForm({}))
    await nextTick()
    expect(store.content.analytics).toEqual(emptyAnalytics)
    store.content.analytics = null
    await nextTick()
    expect(store.content.analytics).toEqual(emptyAnalytics)
  })

  it.each(['guest', 'edit'])('includes both values in the %s save and clears them on deselection', async (mode) => {
    const store = useWorkingFormStore()
    const form = mode === 'guest'
      ? initForm({}, true)
      : useForm(applyEditorSettingsDefaults(setFormDefaults({
          id: 1, analytics: { provider: 'gtm', tracking_id: 'GTM-OLD', extra: true },
        })))
    store.set(form)
    const snapshot = JSON.stringify(form.data())
    const wrapper = mountSettings()
    await nextTick()
    expect(JSON.stringify(form.data())).toBe(snapshot)
    if (mode === 'edit') expect(wrapper.get<HTMLInputElement>(trackingInput).element.value).toBe('GTM-OLD')

    const google = wrapper.findAll('[role="radio"]').find(option => option.text() === 'Google Analytics')!
    await google.trigger('click')
    await wrapper.get(trackingInput).setValue('G-EXAMPLE123')
    form.fill(setFormDefaults(form.data()))
    const mutateAsync = vi.fn().mockResolvedValue({})
    await form.mutate({ mutateAsync })
    const extra = mode === 'edit' ? { extra: true } : {}
    expect(mutateAsync.mock.calls[0][0].analytics).toEqual({
      ...extra, provider: 'google_analytics', tracking_id: 'G-EXAMPLE123',
    })

    await google.trigger('click')
    expect(wrapper.find(trackingInput).exists()).toBe(false)
    expect(form.data().analytics).toEqual({ ...extra, ...emptyAnalytics })
  })
})
