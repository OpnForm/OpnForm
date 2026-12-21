import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { parseMarkdown } from '@nuxtjs/mdc/runtime'
import { JSDOM } from 'jsdom'
import { beforeAll, describe, expect, it } from 'vitest'
import translatedSlugs from '../../data/public-site/translated-route-slugs.json'
import { evaluate } from '../../lib/formulas/evaluator.js'
import { getPublicPageLocales, hasPublicSiteTranslation, publicSiteLocales } from '../../lib/public-site-routes.js'
import { isMarketingRoute } from '../../lib/marketing-route.js'
import { getSelfHostedPublicRedirect } from '../../lib/self-hosted-public.js'
import { EDITOR_EVENTS, EDITOR_MSG_TYPE } from '../../lib/sdk/editorEmbedBridge.js'

const content = resolve(import.meta.dirname, '../../content/features')
const images = resolve(import.meta.dirname, '../../public/img/pages/features')
const slugsIn = (dir: string) => existsSync(dir)
  ? readdirSync(dir).filter(name => name.endsWith('.mdx')).map(name => name.slice(0, -4)).sort()
  : []

async function readPage(slug: string, locale = 'en') {
  const file = resolve(content, locale === 'en' ? '' : locale, slug + '.mdx')
  const { data, body } = await parseMarkdown(readFileSync(file, 'utf8'))
  const blocks = body.children.filter(node => node.type === 'element')
  const properties = (name: string) => blocks.find(node => node.tag === 'feature-' + name)?.props
  return {
    slug,
    locale,
    data,
    related: JSON.parse(properties('related')?.[':items'] ?? '[]'),
    snippet: JSON.parse(properties('example')?.[':snippet'] ?? 'null'),
    steps: JSON.parse(properties('setup')?.[':steps'] ?? '[]'),
    faq: JSON.parse(properties('questions')?.[':items'] ?? '[]'),
  }
}

const slugs = slugsIn(content)
const translations = Object.entries(translatedSlugs.features)
let pages: Awaited<ReturnType<typeof readPage>>[]

beforeAll(async () => {
  pages = await Promise.all([
    ...slugs.map(slug => readPage(slug)),
    ...translations.flatMap(([locale, list]) => list.map(slug => readPage(slug, locale))),
  ])
}, 30000)

describe('feature pages', () => {
  it('renders the Markdown component data used for search, demos, guides and FAQs', () => {
    const titles = new Set<string>()
    const descriptions = new Set<string>()
    const scenes = new Set<string>()
    for (const { slug, locale, data, steps, faq } of pages) {
      const file = locale + '/' + slug
      for (const text of [data.title, data.seo.title, data.description, data.category, data.benefit, data.availability, data.demo.toggle]) {
        expect(text, file).toMatch(/\S/)
      }
      expect(data.demo.before, file).not.toEqual(data.demo.after)
      expect(existsSync(resolve(images, data.demo.scene + '.webp')), file).toBe(true)
      const key = locale + '/' + data.seo.title
      expect(titles.has(key), file).toBe(false)
      titles.add(key)
      const description = locale + '/' + data.description
      expect(descriptions.has(description), file).toBe(false)
      descriptions.add(description)
      if (locale === 'en') scenes.add(data.demo.scene)
      expect(steps.length, file).toBeGreaterThan(0)
      for (const { title, text, panel } of steps) {
        expect([title, text, panel.kind, panel.title].every(Boolean), file).toBe(true)
      }
      expect(faq.length, file).toBeGreaterThan(0)
      for (const { question, answer } of faq) {
        expect(question, file).toMatch(/\?$/)
        expect(answer, file).toMatch(/\S/)
      }
    }
    expect(scenes.size).toBeGreaterThanOrEqual(20)
  })

  it('keeps the artwork, examples and related links in sync across languages', () => {
    const originals = new Map(pages.filter(page => page.locale === 'en').map(page => [page.slug, page]))
    for (const { slug, locale, data, related, snippet, faq } of pages) {
      const file = locale + '/' + slug
      const original = originals.get(slug)!
      const { scene, icon, variant, brand } = original.data.demo
      expect(data.demo, file).toMatchObject({ scene, icon, variant, brand })
      expect(related.map(item => item.slug), file).toEqual(original.related.map(item => item.slug))
      if (locale !== 'en') {
        expect(data.description, file).not.toBe(original.data.description)
        const englishQuestions = new Set(original.faq.map(item => item.question))
        for (const item of faq) expect(englishQuestions.has(item.question), file).toBe(false)
      }
      if (!original.snippet) {
        expect(snippet, file).toBeNull()
        continue
      }
      expect(snippet.label, file).toMatch(/\S/)
      expect(snippet.text, file).toMatch(/\S/)
      if (original.snippet.code) {
        expect(snippet.code, file).toBe(true)
        expect(snippet.text, file).toBe(original.snippet.text)
      } else if (locale !== 'en') {
        expect(snippet.text, file).not.toBe(original.snippet.text)
      }
      if (original.snippet.result) {
        expect(snippet.result, file).toBe(original.snippet.result)
        expect(snippet.resultLabel, file).toMatch(/\S/)
      }
    }
  })

  it('shows a read-only API example with the field value inside the submission data', () => {
    const { snippet } = pages.find(page => page.slug === 'rest-api' && page.locale === 'en')!
    expect(snippet.text).toContain('Authorization: Bearer $OPNFORM_TOKEN')
    expect(snippet.text).toContain('base="https://api.opnform.com/open/forms"')
    expect(snippet.text).toContain('$base/$FORM_ID/submissions?status=completed&per_page=1')
    const result = JSON.parse(snippet.result)
    expect(result.data[0]).toMatchObject({
      id: 841,
      completion_time: 47,
      data: { status: 'completed', budget_id: 80000 },
    })
    expect(result.meta).toMatchObject({ current_page: 1, last_page: 2 })
  })

  it('keeps the original query when paging through completed responses in every locale', () => {
    for (const { locale, faq } of pages.filter(page => page.slug === 'rest-api')) {
      const pagination = faq.find(item => item.answer.includes('meta.last_page'))
      expect(pagination?.answer, locale).toContain('&page=2')
      expect(pagination?.answer, locale).toContain('per_page')
      expect(pagination?.answer, locale).toContain('status')
    }
  })

  it('identifies both controls that can expose a full response in a selective notification', () => {
    const guides = ['telegram-notifications', 'slack-notifications', 'discord-notifications', 'confirmation-emails', 'custom-email-design']
    for (const { locale, slug, steps } of pages.filter(page => guides.includes(page.slug))) {
      const instructions = steps.map(({ text }) => text).join(' ')
      expect(instructions, locale + '/' + slug).toContain('Include submission data')
      expect(instructions, locale + '/' + slug).toContain('Edit Submission Link')
    }
  })

  it('uses the webhook field object format for the team name', () => {
    const { snippet } = pages.find(page => page.locale === 'en' && page.slug === 'webhooks')!
    const payload = JSON.parse(snippet.text)
    expect(payload).toMatchObject({
      form_id: expect.any(Number),
      submission_id: expect.any(Number),
      data: { team_id: { name: 'Team', type: 'text', value: 'North Star' } },
    })
  })

  it('uses the editor bridge event for an update to an existing form', () => {
    const { snippet } = pages.find(page => page.locale === 'en' && page.slug === 'embedded-form-builder')!
    expect(JSON.parse(snippet.text)).toMatchObject({
      type: EDITOR_MSG_TYPE,
      event: EDITOR_EVENTS.FORM_SAVED,
      payload: {
        form: { id: expect.any(Number), slug: expect.any(String), title: expect.any(String), visibility: 'draft' },
        isNew: false,
      },
    })
  })

  const example = (slug: string) => pages.find(page => page.locale === 'en' && page.slug === slug)!.snippet.text

  it('shows the SDK booking confirmation once even when neither submit event has an ID', () => {
    const { window } = new JSDOM(
      '<iframe src="https://opnform.com/forms/show-booking"></iframe><p hidden id="booking-confirmation"></p>',
      { url: 'https://venue.example.test/', runScripts: 'outside-only' },
    )
    try {
      window.eval(readFileSync(resolve(import.meta.dirname, '../../public/widgets/opnform-sdk.js'), 'utf8'))
      window.opnform.init({ autoResize: false })
      window.eval(example('javascript-sdk'))
      const message = (data: object) => window.dispatchEvent(new window.MessageEvent('message', {
        origin: 'https://opnform.com',
        source: window.document.querySelector('iframe')!.contentWindow,
        data,
      }))
      const notice = window.document.getElementById('booking-confirmation')!
      const event = { type: 'opnform:event', formSlug: 'show-booking' }
      message({ ...event, event: 'submitStart', payload: {} })
      expect(notice.hidden).toBe(true)
      message({ type: 'form-submitted', form: { slug: 'show-booking' } })
      expect(notice.hidden).toBe(false)
      notice.hidden = true
      message({ ...event, event: 'submit', payload: { submissionId: null } })
      expect(notice.hidden).toBe(true)
    } finally {
      window.close()
    }
  })

  it('points the HTML examples at the bundled widgets and supplies their required form links', () => {
    const inline = JSDOM.fragment(example('embed-forms'))
    const frame = inline.querySelector('iframe')!
    expect(frame.src).toBe('https://opnform.com/forms/' + frame.id)
    expect(frame.nextElementSibling?.getAttribute('src')).toBe('https://opnform.com/widgets/opnform-sdk.min.js')

    const popup = JSDOM.fragment(example('popup-forms')).querySelector('script')!
    expect(popup.src).toBe('https://opnform.com/widgets/embed-min.js')
    expect(JSON.parse(popup.dataset.nf!)).toMatchObject({
      formurl: 'https://opnform.com/forms/tea-samples',
      position: 'right',
      width: '420',
    })
  })

  it('runs the published formula examples with an empty discount and scores at the cutoffs', () => {
    const price = example('form-calculations')
    expect(evaluate(price, { quantity: 6, discount: '' })).toBe(90)
    expect(evaluate(price, { quantity: 5 })).toBe(75)
    expect(evaluate(price, { quantity: 5, discount: 5 })).toBe(70)

    const level = example('lead-scoring-and-quizzes')
    expect([null, 0, 5, 6, 8, 9, 10].map(score => evaluate(level, { score })))
      .toEqual(['', 1, 1, 2, 2, 2, 3])
  })

  it('links each feature from another page and avoids broken or circular self-recommendations', () => {
    const incoming = new Set<string>()
    for (const { slug, related, locale } of pages) {
      const targets = new Set()
      for (const item of related) {
        expect(slugs, slug).toContain(item.slug)
        expect(item.slug, slug).not.toBe(slug)
        expect(targets.has(item.slug), slug).toBe(false)
        expect(item.reason, slug).toMatch(/\S/)
        targets.add(item.slug)
        if (locale === 'en') incoming.add(item.slug)
      }
    }
    expect(slugs.filter(slug => !incoming.has(slug))).toEqual([])
  })

  it('publishes a localized index and alternate links only for translations on disk', () => {
    const locales = publicSiteLocales.filter(locale => locale.coverage === 'full').map(locale => locale.code)
    for (const [locale] of translations) expect(locales).toContain(locale)
    for (const locale of locales.filter(code => code !== 'en')) {
      const translated = slugsIn(resolve(content, locale))
      expect(hasPublicSiteTranslation('/features', locale)).toBe(translated.length > 0)
      expect(slugs.filter(slug => hasPublicSiteTranslation('/features/' + slug, locale))).toEqual(translated)
      expect(translated.filter(slug => !slugs.includes(slug))).toEqual([])
    }
    expect(getPublicPageLocales('/features/unknown').map(locale => locale.code)).toEqual(['en'])
  })

  it('exposes feature pages on the marketing site and redirects self-hosted visitors', () => {
    for (const path of ['/features', '/features/conditional-logic', '/fr/features/custom-domains']) {
      expect(isMarketingRoute({ path })).toBe(true)
      expect(getSelfHostedPublicRedirect(path)).toMatch('https://opnform.com' + path + '?')
    }
    expect(isMarketingRoute({ path: '/features/conditional-logic/edit' })).toBe(false)
  })
})
