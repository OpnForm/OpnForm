import { describe, expect, it } from 'vitest'
import { filterNewFormCustomCode } from '~/lib/forms/custom-code-eligibility.js'

describe('custom code in incoming form definitions', () => {
  const domain = 'forms.example.test'
  const code = { id: 'code', type: 'nf-code', content: '<p>Code</p>' }
  const email = { id: 'email', type: 'email' }
  const form = { custom_domain: domain, custom_code: '<meta name="example">', properties: [code, email] }

  it('removes only custom code for an ineligible workspace', () => {
    expect(filterNewFormCustomCode(form, {
      workspace: { features: ['custom_domain'], custom_domains: [domain] },
      customDomainsEnabled: true,
    })).toEqual({ custom_domain: domain, custom_code: null, properties: [email] })
    expect(form.properties).toEqual([code, email])
  })

  it('keeps eligible custom code intact', () => {
    expect(filterNewFormCustomCode(form, {
      workspace: { features: ['form_custom_code'], custom_domains: [domain] },
      customDomainsEnabled: true,
    })).toBe(form)
  })

  it('does not replace definitions that contain no custom code', () => {
    const regularForm = { properties: [email] }
    expect(filterNewFormCustomCode(regularForm, {})).toBe(regularForm)
  })
})
