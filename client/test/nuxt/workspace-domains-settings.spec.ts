import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import WorkspaceSettingsModal from '~/components/workspaces/settings/Modal.vue'

const state = vi.hoisted(() => ({ isAdmin: false }))

mockNuxtImport('useCurrentWorkspace', () => () => ({
  current: ref({ is_admin: state.isAdmin }),
}))
mockNuxtImport('useAppModals', () => () => ({ switchToUserSettings: vi.fn() }))
mockNuxtImport('useFeatureFlag', () => (name: string) => name === 'self_hosted')

describe('self-hosted workspace domains settings', () => {
  it.each([true, false])('sets the visibility of Domains for an admin status of %s', (isAdmin) => {
    state.isAdmin = isAdmin
    const wrapper = mount(WorkspaceSettingsModal, {
      props: { activeTab: 'information' },
      global: {
        stubs: {
          SettingsModal: { template: '<div><slot /></div>' },
          SettingsModalPage: { props: ['label'], template: '<div>{{ label }}</div>' },
        },
      },
    })

    expect(wrapper.text()).toContain('Information')
    expect(wrapper.text().includes('Domains')).toBe(isAdmin)
    wrapper.unmount()
  })
})
