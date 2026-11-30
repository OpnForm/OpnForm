import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { abuseReportSlug, getFormAnswerPath, localizeAbuseReport } from '../../lib/forms/abuse-report.js'
import { getFieldOptions } from '../../lib/forms/field-options.js'
import { getLiveDemoScenario } from '../../data/live-demo-scenarios.js'
import { localizePublicDemo } from '../../data/localize-public-demo.js'
import { configurePublicSiteRoutes, getPublicLegalRedirect, hasPublicSiteTranslation, isIndexablePublicSitePath, localizedPublicPath, matchPublicBrowserLocale, publicSiteLocales } from '../../lib/public-site-routes.js'

function readSiteCopy(locale: string) {
  const path = resolve(import.meta.dirname, '../../i18n/lang/site', `${locale}.json`)
  return JSON.parse(readFileSync(path, 'utf8')).publicSite as Record<string, string>
}

describe('public site localization', () => {
  it('registers the public showcase and account routes in all seven languages', () => {
    const translated = ['/', '/pricing', '/login', '/forms/create/guest', '/enterprise', '/integrations/:slug()', '/opnform-vs-typeform']
    const unlocalized = ['/forms/:slug()', '/forms/:slug()/edit', '/templates', '/templates/:slug()', '/home', '/admin']
    const legal = ['/privacy-policy', '/terms-conditions']
    const pages = [...translated, ...unlocalized, ...legal].map(path => ({ path, meta: { i18n: undefined } }))
    configurePublicSiteRoutes(pages)
    expect(pages.map(page => page.meta.i18n)).toEqual([
      ...translated.map(() => ({ locales: publicSiteLocales.map(item => item.code) })),
      ...unlocalized.map(() => false),
      ...legal.map(() => ({ locales: ['en'] })),
    ])
  })

  it('only advertises localized alternatives for published pages', () => {
    expect(hasPublicSiteTranslation('/fr/integrations/stripe?utm_source=test', 'fr')).toBe(true)
    expect(hasPublicSiteTranslation('/fr/integrations/not-published', 'fr')).toBe(false)
    expect(hasPublicSiteTranslation('/templates/sample', 'fr')).toBe(false)
    expect(isIndexablePublicSitePath('/fr/register')).toBe(false)
    expect(hasPublicSiteTranslation('/fr/pricing', 'de')).toBe(true)
    expect(hasPublicSiteTranslation('/fr/integrations/stripe', 'de')).toBe(true)
    expect(hasPublicSiteTranslation('/fr/integrations/not-published', 'de')).toBe(false)
    expect(hasPublicSiteTranslation('/templates/sample', 'pt')).toBe(false)
    expect(localizedPublicPath('/fr?ref=abc#faq', 'pt')).toBe('/pt?ref=abc#faq')
  })

  it('matches browser preferences in order using only public site languages', () => {
    expect(matchPublicBrowserLocale(['ja-JP', 'fr-CA', 'de-DE'])?.code).toBe('fr')
    expect(matchPublicBrowserLocale(['pt-BR', 'en'])?.code).toBe('pt')
    expect(matchPublicBrowserLocale(['en-GB', 'fr'])?.code).toBe('en')
    expect(matchPublicBrowserLocale(['ja-JP', 'ru-RU'])).toBeNull()
    expect(matchPublicBrowserLocale([])).toBeNull()
  })

  it('keeps a matching, nonempty public translation for every message', () => {
    const english = readSiteCopy('en')
    const keys = Object.keys(english).sort()
    const variables = (message: string) => message.match(/\{(?:[a-zA-Z_]\w*|\d+)\}/g)?.sort() ?? []
    for (const { code } of publicSiteLocales.filter(locale => locale.code !== 'en')) {
      const dictionary = readSiteCopy(code)
      expect(Object.keys(dictionary).sort(), code).toEqual(keys)
      for (const key of keys) {
        expect(dictionary[key].trim(), `${code}:${key}`).toBeTruthy()
        expect(variables(dictionary[key]), `${code}:${key}`).toEqual(variables(english[key]))
      }
    }
  })

  it('keeps HTML out of the public catalogs so the dev compiler can load them', () => {
    for (const { code } of publicSiteLocales) {
      const messagesWithMarkup = Object.entries(readSiteCopy(code))
        .filter(([, message]) => /<\/?[a-zA-Z][^>]*>/.test(message))
        .map(([key]) => key)
      expect(messagesWithMarkup, code).toEqual([])
    }
  })

  it('keeps English as the sole legal variant and redirects former localized URLs', () => {
    expect(hasPublicSiteTranslation('/privacy-policy', 'en')).toBe(true)
    expect(hasPublicSiteTranslation('/fr/privacy-policy', 'fr')).toBe(false)
    expect(getPublicLegalRedirect('/fr/privacy-policy?ref=example#privacy')).toBe('/privacy-policy?ref=example#privacy')
    expect(getPublicLegalRedirect('/pt/terms-conditions')).toBe('/terms-conditions')
    expect(getPublicLegalRedirect('/terms-conditions')).toBeNull()
    expect(getPublicLegalRedirect('/fr/pricing')).toBeNull()
  })

  it('uses the same translated choice for demo prefills, conditions and labels', () => {
    const german = readSiteCopy('de')
    const scenario = getLiveDemoScenario({ variant: 'comparison', competitorName: 'Typeform' })
    const copy = (key: string) => german[key]
    const result = localizePublicDemo(scenario, 'de', copy, key => Object.hasOwn(german, key))
    const choice = german.publicDemo_options_inbound_leads
    const choiceField = result.form.properties.find(field => field.id === 'typeform_use_case')
    const followUp = result.form.properties.find(field => field.id === 'typeform_email')
    const controls = result.form.properties.find(field => field.id === 'typeform_controls')

    expect(choiceField?.prefill).toBe(choice)
    expect(getFieldOptions(choiceField).map(option => option.value)).toContain(choice)
    expect(followUp?.logic?.conditions.children[0].value.value).toBe(choice)
    expect(controls?.prefill).toContain(german.publicDemo_options_send_data_to_a_webhook)
  })

  it('keeps the submitted reason and field ID for a translated abuse report', () => {
    const fieldId = 'c8ba4e9e-aedc-48d2-bf18-9f09c7f8955f'
    const form = {
      slug: abuseReportSlug,
      language: 'en',
      properties: [{
        id: fieldId,
        type: 'multi_select',
        multi_select: { options: [{ name: 'Phishing', value: 'Phishing' }] },
      }],
    }
    const result = localizeAbuseReport(form)
    expect(result.language).toBe('fr')
    expect(result.properties[0].id).toBe(fieldId)
    expect(getFieldOptions(result.properties[0])).toEqual([
      { name: 'Hameçonnage', value: 'Phishing', image: null },
    ])
    expect(form.properties[0].multi_select.options[0].name).toBe('Phishing')
    const otherForm = { ...form, slug: 'a-customer-form' }
    expect(localizeAbuseReport(otherForm)).toBe(otherForm)
  })

  it('passes the website language to the abuse report answer only', () => {
    expect(getFormAnswerPath({ slug: abuseReportSlug, language: 'pt' })).toBe(`/forms/${abuseReportSlug}/answer?lang=pt-BR`)
    expect(getFormAnswerPath({ slug: abuseReportSlug, language: 'en' })).toBe(`/forms/${abuseReportSlug}/answer`)
    expect(getFormAnswerPath({ slug: 'respondent-form', language: 'pt' })).toBe('/forms/respondent-form/answer')
  })
})
