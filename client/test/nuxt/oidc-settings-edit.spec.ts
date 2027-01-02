import { it, expect, vi, afterEach } from 'vitest'
import { mount, flushPromises, enableAutoUnmount } from '@vue/test-utils'
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { ref } from 'vue'
import Oidc from '~/components/workspaces/settings/sso/Oidc.vue'
import SelectInput from '~/components/forms/core/SelectInput.vue'
import Modal from '~/components/workspaces/settings/sso/OidcConnectionModal.vue'

const { patch, get, post, success, failure, warning, invalidateFlags } = vi.hoisted(() => ({
    patch: vi.fn(),
    get: vi.fn(),
    post: vi.fn(),
    success: vi.fn(),
    failure: vi.fn(),
    warning: vi.fn(),
    invalidateFlags: vi.fn(() => Promise.resolve()),
}))
vi.mock('~/lib/utils.js', async (importOriginal) => ({
    ...await importOriginal<typeof import('~/lib/utils.js')>(),
    appUrl: (path: string) => 'https://current.example.com' + path,
}))
vi.mock('~/api/base', () => ({ apiService: { get, patch, post } }))
vi.mock('~/composables/query/useCurrentWorkspace', () => ({
    useCurrentWorkspace: () => ({ current: ref({ id: 42, is_admin: true }) }),
}))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ success, error: failure, warning }) }))
vi.mock('~/composables/useAppModals', () => ({ useAppModals: () => ({}) }))
vi.mock('~/composables/useLicenseUpgradeModal', () => ({
    useLicenseUpgradeModal: () => ({ handleLicenseError: () => false }),
}))
vi.mock('~/composables/usePlanFeatures', () => ({ usePlanFeatures: () => ({ hasFeature: () => true }) }))
vi.mock('~/composables/useFeatureFlag', () => ({ useFeatureFlag: () => true, useFeatureFlags: () => ({ invalidateFlags }) }))
vi.mock('~/composables/query/useAuth', () => ({
    useAuth: () => ({ user: () => ({ data: ref({ email: 'user@company.com' }) }) }),
}))
enableAutoUnmount(afterEach)

const conn = {
    id: 17,
    workspace_id: 42,
    name: 'Original',
    slug: 'co',
    client_id: 'app',
    domain: 'company.com',
    issuer: 'https://example.com',
    enabled: true,
    redirect_url: 'https://app.example.com/auth/co/callback',
    options: { group_role_mappings: [{ idp_group: 'staff', role: 'user' }] },
}

type Mapping = (typeof conn.options.group_role_mappings)[number]
type Connection = Omit<typeof conn, 'options'> & {
    options: { group_role_mappings: Mapping[] | Record<string, Mapping> }
}

const mountPanel = async (connection: Connection = conn) => {
    vi.clearAllMocks()
    get.mockResolvedValue([structuredClone(connection)])
    patch.mockImplementation(async (_url, data) => ({ ...conn, ...data, client_secret: undefined }))
    post.mockImplementation(async (_url, data) => ({ ...conn, ...data, id: 18 }))
    const errors: string[] = []
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    const wrapper = mount(Oidc, {
        global: {
            plugins: [[VueQueryPlugin, { queryClient }]],
            config: { errorHandler: (e: unknown) => errors.push(String(e)) },
            stubs: {
                Icon: true,
                UAlert: true,
                UBadge: { template: '<span><slot/></span>' },
                UIcon: true,
                UButton: {
                    props: ['icon', 'label'],
                    template: '<button :data-icon="icon">{{label}}<slot/></button>',
                },
                UModal: {
                    props: ['open'],
                    template: '<div v-if="open"><slot name="body"/><slot name="footer"/></div>',
                },
                VForm: { template: '<div><slot/></div>' },
                Collapse: { template: '<div><slot/></div>' },
                TextInput: true,
                ToggleSwitchInput: true,
                CopyContent: { props: ['content'], template: '<code>{{ content }}</code>' },
                InputWrapper: { template: '<div><slot/></div>' },
                VSelect: {
                    template: "<button @click=\"$emit('update:modelValue', 'admin')\">Choose Admin</button>",
                },
            },
        },
    })
    await flushPromises()
    const modal = wrapper.getComponent(Modal)
    const click = async (label: string) => {
        await wrapper
            .findAll('button')
            .find((b) => b.text() === label)!
            .trigger('click')
        await flushPromises()
    }
    const edit = async () => {
        await wrapper.get('[data-icon="i-heroicons-pencil"]').trigger('click')
        await flushPromises()
    }
    const form = modal.props('form')
    return { wrapper, modal, form, errors, queryClient, click, edit }
}

it('edits an existing connection via the real modal and query', async () => {
    const { wrapper, modal, form, errors, queryClient, click, edit } = await mountPanel()
    await edit()
    form.name = 'Updated'
    await click('Choose Admin')
    expect(
        queryClient.getQueryData<(typeof conn)[]>(['oidc-connections', 42])?.[0].options
            .group_role_mappings[0].role,
    ).toBe('user')
    await click('Update')

    expect(errors).toStrictEqual([])
    expect(patch).toHaveBeenCalledTimes(1)
    expect(invalidateFlags).toHaveBeenCalledOnce()
    expect(patch.mock.calls[0][0]).toBe('/open/workspaces/42/oidc-connections/17')
    expect(patch.mock.calls[0][1]).not.toHaveProperty('workspaceId')
    expect(patch.mock.calls[0][1]).not.toHaveProperty('connectionId')
    expect(patch.mock.calls[0][1]).not.toHaveProperty('client_secret')
    expect(patch.mock.calls[0][1].options.group_role_mappings[0].role).toBe('admin')
    expect(modal.props('modelValue')).toBe(false)
    expect(success).toHaveBeenCalledOnce()
    expect(queryClient.getQueryData(['oidc-connections', 42, 17])).toMatchObject({ name: 'Updated' })
    expect(wrapper.text()).toContain('Updated')
})

it('creates a connection', async () => {
    const { click, errors } = await mountPanel()
    await click('Add Connection')
    await click('Create')
    expect(errors).toStrictEqual([])
    expect(post).toHaveBeenCalledOnce()
    expect(invalidateFlags).toHaveBeenCalledOnce()
    expect(patch).not.toHaveBeenCalled()
})

it('sends a replacement only when filled', async () => {
    const { form, click, edit } = await mountPanel()
    await edit()
    form.client_secret = 'test-replacement'
    await click('Update')
    expect(patch.mock.calls[0][1].client_secret).toBe('test-replacement')
})

it('keeps form open on validation and allows a second attempt', async () => {
    const { modal, form, click, edit } = await mountPanel()
    await edit()
    form.client_secret = '   '
    patch.mockRejectedValueOnce({ response: { status: 422 }, data: { errors: { name: ['Invalid name'] } } })
    await click('Update')
    expect(modal.props('modelValue')).toBe(true)
    expect(form.errors.has('name')).toBe(true)
    expect(form.busy).toBe(false)
    expect(patch.mock.calls[0][1]).not.toHaveProperty('client_secret')
    form.name = 'New name'
    await click('Update')
    expect(modal.props('modelValue')).toBe(false)
    expect(patch.mock.calls).toHaveLength(2)
})

it('leaves cached mappings intact on cancel', async () => {
    const { form, click, edit, queryClient } = await mountPanel()
    await edit()
    await click('Choose Admin')
    expect(form.options.group_role_mappings[0].role).toBe('admin')
    await click('Cancel')
    expect(
        queryClient.getQueryData<(typeof conn)[]>(['oidc-connections', 42])?.[0].options
            .group_role_mappings[0].role,
    ).toBe('user')
    await edit()
    expect(form.options.group_role_mappings[0].role).toBe('user')
})

it('offers the workspace roles and defaults a new mapping to User', async () => {
    const { wrapper, form, click, edit } = await mountPanel()
    await edit()
    expect(wrapper.getComponent(SelectInput).props('options')).toEqual([
        { value: 'user', name: 'User' },
        { value: 'admin', name: 'Admin' },
        { value: 'readonly', name: 'Read Only' },
    ])
    await click('Add Mapping')
    expect(form.options.group_role_mappings[1]).toEqual({ idp_group: '', role: 'user' })
})

it('does not send duplicate updates while the first one is pending', async () => {
    const { wrapper, click, edit, modal } = await mountPanel()
    await edit()
    let finish: (value: typeof conn) => void
    patch.mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
    await click('Update')
    expect(modal.props('isBusy')).toBe(true)
    expect(wrapper.find('[inert]').exists()).toBe(true)
    expect(wrapper.findAll('button').find(b => b.text() === 'Cancel')!.attributes('disabled')).toBeDefined()
    modal.vm.$emit('save')
    await flushPromises()
    expect(patch).toHaveBeenCalledOnce()
    finish!(conn)
    await flushPromises()
    expect(modal.props('modelValue')).toBe(false)
})

it('keeps unsaved changes visible and reports an API error', async () => {
    const { modal, form, click, edit } = await mountPanel()
    await edit()
    form.name = 'Unsaved name'
    patch.mockRejectedValueOnce({ response: { status: 500, _data: { message: 'Save failed' } } })
    await click('Update')
    expect(failure).toHaveBeenCalledWith('Save failed')
    expect(success).not.toHaveBeenCalled()
    expect(modal.props('modelValue')).toBe(true)
    expect(form.name).toBe('Unsaved name')
    expect(form.busy).toBe(false)
})

it('keeps the existing app base when changing the slug and saves the displayed callback', async () => {
    const { wrapper, form, click, edit } = await mountPanel({
        ...conn, redirect_url: 'https://forms.example.com/base/auth/co/callback',
    })
    await edit()
    form.slug = 'renamed'
    await flushPromises()
    expect(wrapper.get('code').text()).toBe('https://forms.example.com/base/auth/renamed/callback')
    await click('Update')
    expect(patch.mock.calls[0][1].redirect_path).toBe('https://forms.example.com/base/auth/renamed/callback')
})

it('preserves a custom callback unless a slug change requires an explicit refresh', async () => {
    const custom = 'https://gateway.example.com/custom'
    const { wrapper, form, click, edit } = await mountPanel({ ...conn, redirect_url: custom })
    await edit()
    expect(wrapper.get('code').text()).toBe(custom)
    form.slug = 'different'
    await flushPromises()
    expect(wrapper.text()).toContain('custom redirect URI')
    await click('Update')
    expect(patch).not.toHaveBeenCalled()
    await click('Use current app URL')
    form.slug = 'final-slug'
    await flushPromises()
    expect(wrapper.get('code').text()).toBe('https://current.example.com/auth/final-slug/callback')
    await click('Update')
    expect(patch.mock.calls[0][1].redirect_path).toBe('https://current.example.com/auth/final-slug/callback')
})

it('opens and edits a mapping with a sparse key from a previous server', async () => {
    const { click, edit } = await mountPanel({
        ...conn, options: { group_role_mappings: { 2: { idp_group: 'team', role: 'user' } } },
    })
    await edit()
    await click('Choose Admin')
    await click('Update')
    expect(patch.mock.calls[0][1].options.group_role_mappings).toEqual([{ idp_group: 'team', role: 'admin' }])
})

it('loads the TXT record on demand and updates the card after successful verification', async () => {
    const { click, wrapper, queryClient, errors } = await mountPanel()
    const base = '/open/workspaces/42/oidc-connections/17'
    expect(wrapper.text()).toContain('Domain verification required')
    expect(get).toHaveBeenCalledOnce()
    get.mockResolvedValueOnce({
        domain_verified_at: null,
        challenge: { host: '_opnform-verification.company.com', value: 'opnform-verification=proof' },
    })
    await click('Show TXT record')
    expect(get).toHaveBeenLastCalledWith(base + '/domain-verification')
    expect(wrapper.findAll('code').map(node => node.text())).toEqual([
        '_opnform-verification.company.com', 'opnform-verification=proof',
    ])

    post.mockRejectedValueOnce({ response: { _data: { message: 'TXT record missing' } } })
    await click('Verify domain')
    expect(failure).toHaveBeenCalledWith('TXT record missing')
    expect(invalidateFlags).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Domain verification required')

    const verified = { ...conn, domain_verified_at: '2027-01-01T10:00:00Z' }
    post.mockResolvedValueOnce(verified)
    await click('Verify domain')
    expect(post).toHaveBeenLastCalledWith(base + '/verify-domain')
    expect(queryClient.getQueryData(['oidc-connections', 42, 17])).toEqual(verified)
    expect(invalidateFlags).toHaveBeenCalledOnce()
    expect(wrapper.text()).toContain('Domain verified')
    expect(wrapper.text()).not.toContain('Verify domain')
    expect(wrapper.text()).not.toContain('opnform-verification')
    expect(success).toHaveBeenCalledOnce()
    expect(errors).toStrictEqual([])
})

it('keeps a successful edit visible if refreshing the login flags fails', async () => {
    const { click, edit, form, wrapper, modal } = await mountPanel()
    await edit()
    form.name = 'Saved settings'
    invalidateFlags.mockRejectedValueOnce(new Error('Refresh failed'))
    await click('Update')
    expect(warning).toHaveBeenCalledOnce()
    expect(failure).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Saved settings')
    expect(modal.props('modelValue')).toBe(false)
})
