import { describe, expect, it } from 'vitest'
import { getPublicCustomCodeAccess } from '~/lib/forms/public-custom-code.js'

describe('public form custom code', () => {
  it.each([
    ['primary origin', { host: 'app.example.test', formDomain: 'app.example.test' }, false, false],
    ['assigned custom origin', { formDomain: 'FORMS.EXAMPLE.TEST' }, true, true],
    ['another custom origin', { host: 'other.example.test' }, true, false],
    ['form with no assigned domain', { formDomain: null }, true, false],
    ['cloud custom domains disabled', { customDomainsEnabled: false }, false, false],
    ['self-hosted opt-in disabled', { selfHosted: true }, false, false],
    ['self-hosted opt-in enabled', { selfHosted: true, selfHostedOptIn: true }, true, true],
  ])('controls execution on %s', (_label, overrides, workspace, form) => {
    expect(getPublicCustomCodeAccess({
      host: 'forms.example.test',
      appHost: 'app.example.test',
      formDomain: 'forms.example.test',
      customDomainsEnabled: true,
      selfHosted: false,
      selfHostedOptIn: false,
      ...overrides,
    })).toEqual({ workspace, form })
  })
})
