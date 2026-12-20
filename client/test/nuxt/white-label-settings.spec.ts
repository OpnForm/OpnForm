import { flushPromises, mount } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { describe, expect, it, vi } from 'vitest'
import WhiteLabel from '~/components/users/settings/WhiteLabel.vue'
import License from '~/components/users/settings/License.vue'

const mocks = vi.hoisted(() => ({ settings: vi.fn(), admin: true }))
vi.mock('~/api', () => ({ brandingApi: { get: mocks.settings }, licenseApi: {} }))
mockNuxtImport('useAlert', () => () => ({}))
mockNuxtImport('useCrisp', () => () => ({}))
mockNuxtImport('useFeatureFlags', () => () => ({}))
mockNuxtImport('useForm', () => () => ({}))
mockNuxtImport('useAppModals', () => () => ({}))
mockNuxtImport('useAuth', () => () => ({ user: () => ({ data: { admin: mocks.admin } }) }))
vi.mock('~/composables/useInstanceLicense', () => ({
  useInstanceLicense: () => ({ canAccessEnterprise: true, isGracePeriod: false }),
}))

const stubs = {
  UAlert: { template: '<div><slot name="description" /><slot name="actions" /></div>' },
  UButton: {
    props: ['label', 'to'],
    template: '<a v-if="to" :href="to">{{ label }}</a><button v-else>{{ label }}<slot /></button>',
  },
  Icon: true,
  BrandingImageInput: true,
  UFormField: true,
  UInput: true,
  USwitch: true,
  USkeleton: true,
}

async function mountWhiteLabel(available: boolean, canManageLicense: boolean) {
  mocks.settings.mockResolvedValueOnce({ available, settings: { name: null } })
  const wrapper = mount(WhiteLabel, { props: { canManageLicense }, global: { stubs } })
  await flushPromises()
  return wrapper
}

describe('self-hosted white label discovery', () => {
  it('links to the public example and lets a license manager reach activation', async () => {
    const wrapper = await mountWhiteLabel(false, true)
    const example = new URL(wrapper.get('a').attributes('href'))
    expect(example.origin + example.pathname + example.hash).toBe('https://opnform.com/enterprise#white-label')
    expect(wrapper.get('a').attributes('target')).toBe('_blank')
    expect(wrapper.get('fieldset').attributes('disabled')).toBeDefined()
    await wrapper.get('button').trigger('click')
    expect(wrapper.emitted('license')).toHaveLength(1)
  })

  it('avoids a link to the missing license tab for instance admins without a workspace admin role', async () => {
    const wrapper = await mountWhiteLabel(false, false)
    expect(wrapper.text()).toContain('Ask a workspace admin')
    expect(wrapper.text()).not.toContain('Manage license')
    expect(wrapper.get('a').text()).toContain('example')
  })

  it('keeps upgrade prompts out of licensed settings', async () => {
    const wrapper = await mountWhiteLabel(true, true)
    expect(wrapper.find('a').exists()).toBe(false)
    expect(wrapper.get('fieldset').attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).toContain('Save changes')
  })

  it.each([true, false])('only links back to branding after activation for instance admins (admin = %s)', async (admin) => {
    mocks.admin = admin
    const wrapper = mount(License, { global: { stubs } })
    const button = wrapper.findAll('button').find(candidate => candidate.text() === 'White label settings')
    expect(Boolean(button)).toBe(admin)
    if (admin) {
      await button!.trigger('click')
      expect(wrapper.emitted('white-label')).toHaveLength(1)
    }
  })
})
