import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { afterEach, expect, it, vi } from 'vitest'
import { reactive, ref } from 'vue'
import CreateForm from '~/pages/forms/create/index.vue'

const mocks = vi.hoisted(() => ({ workspace: null, store: null, loading: null, error: null }))

mockNuxtImport('useCurrentWorkspace', () => () => ({ current: mocks.workspace, isLoading: mocks.loading, isError: mocks.error }))
mockNuxtImport('usePlanFeatures', () => () => ({ hasFeature: () => false }))
mockNuxtImport('useOpnSeoMeta', () => () => {})
mockNuxtImport('useFormsList', () => () => {})
mockNuxtImport('useFeatureFlag', () => flag => flag === 'custom_domains')
mockNuxtImport('useForm', () => data => ({ ...data, data: () => data }))
vi.mock('~/composables/forms/initForm.js', () => ({ initForm: data => ({ data: () => ({ ...data, properties: [] }) }) }))
vi.mock('vue-router', async importOriginal => ({ ...await importOriginal(), onBeforeRouteLeave: vi.fn() }))
vi.mock('~/stores/working_form', () => ({ useWorkingFormStore: () => mocks.store }))

afterEach(() => {
  localStorage.removeItem('importedFormData')
  window.onbeforeunload = null
})

it('waits for the destination workspace before consuming an import with eligible custom code', async () => {
  mocks.workspace = ref(null)
  mocks.loading = ref(true)
  mocks.error = ref(false)
  mocks.store = reactive({ content: ref(null) })
  const domain = 'forms.example.test'
  const code = { id: 'code', type: 'nf-code', content: '<p>Code</p>' }
  localStorage.setItem('importedFormData', JSON.stringify({
    custom_domain: domain,
    properties: [code],
  }))

  const wrapper = await mountSuspended(CreateForm, {
    shallow: true,
    global: {
      stubs: {
        VTransition: { template: '<div><slot /></div>' },
        NuxtLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
      },
    },
  })

  try {
    expect(wrapper.get('[role="status"]').text()).toContain('Loading your workspace')
    expect(mocks.store.content).toBeNull()
    expect(localStorage.getItem('importedFormData')).not.toBeNull()

    mocks.loading.value = false
    mocks.error.value = true
    await vi.waitFor(() => expect(wrapper.get('[role="alert"]').text()).toContain('could not be loaded'))
    expect(localStorage.getItem('importedFormData')).not.toBeNull()

    mocks.error.value = false
    await vi.waitFor(() => expect(wrapper.get('[role="alert"]').text()).toContain('Select or create a workspace'))
    expect(wrapper.get('[role="alert"] a[href="/home"]').text()).toBe('Back to workspaces')
    expect(localStorage.getItem('importedFormData')).not.toBeNull()

    mocks.workspace.value = { id: 12, features: ['form_custom_code'], custom_domains: [domain] }
    await vi.waitFor(() => expect(mocks.store.content?.properties).toEqual([code]))
    expect(mocks.store.content.workspace_id).toBe(12)
    expect(localStorage.getItem('importedFormData')).toBeNull()
  } finally {
    wrapper.unmount()
  }
})

it.each(['read', 'remove'])('initializes the editor when storage denies %s access', async (operation) => {
  mocks.workspace = ref({ id: 12, features: [], custom_domains: [] })
  mocks.loading = ref(false)
  mocks.error = ref(false)
  mocks.store = reactive({ content: ref(null) })
  const denied = () => { throw new DOMException('Storage is disabled', 'SecurityError') }
  if (operation === 'read') {
    vi.spyOn(window, 'localStorage', 'get').mockImplementation(denied)
  } else {
    localStorage.setItem('importedFormData', JSON.stringify({ title: 'Imported' }))
    vi.spyOn(Storage.prototype, 'removeItem').mockImplementation(denied)
  }

  try {
    const wrapper = await mountSuspended(CreateForm, { shallow: true })
    expect(mocks.store.content.workspace_id).toBe(12)
    if (operation === 'remove') expect(mocks.store.content.title).toBe('Imported')
    wrapper.unmount()
  } finally {
    vi.restoreAllMocks()
  }
})
