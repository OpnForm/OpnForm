import { afterEach, describe, expect, it, vi } from 'vitest'
import { computed, ref } from 'vue'
import { useInstanceBranding } from '../../composables/useInstanceBranding.js'

afterEach(() => vi.unstubAllGlobals())

describe('instance branding', () => {
  it('updates signed-in views and preserves the scope of Docker defaults on license removal', () => {
    const flags = ref({ self_hosted: true, branding: { name: 'Acme', logo_url: 'https://acme.test/logo.png' } })
    vi.stubGlobal('useState', () => flags)
    vi.stubGlobal('computed', computed)
    vi.stubGlobal('useSelfHostedPresentation', () => ({ name: 'Legacy', logoUrl: 'https://legacy.test/logo.png' }))
    const { branding, appName, withAppName, instanceName, instanceLogoUrl } = useInstanceBranding()
    expect(appName.value).toBe('Acme')
    expect(withAppName('Welcome to OpnForm')).toBe('Welcome to Acme')
    expect(instanceLogoUrl.value).toBe('https://acme.test/logo.png')
    flags.value.branding = { name: '', logo_url: '' }
    expect(instanceName.value).toBe('Legacy')
    expect(instanceLogoUrl.value).toBe('https://legacy.test/logo.png')
    expect(appName.value).toBe('OpnForm')
    flags.value = { self_hosted: false, branding: { name: 'Ignored', logo_url: 'https://acme.test/logo.png' } }
    expect(appName.value).toBe('OpnForm')
    expect(withAppName('Welcome to OpnForm')).toBe('Welcome to OpnForm')
    expect(branding.value).toEqual({})
  })
})
