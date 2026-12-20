import { expect, test, type Page } from '@playwright/test'
import { readdirSync } from 'node:fs'
import { getPublicPageLocales, localizedPublicPath } from '../../lib/public-site-routes.js'

test('robots.txt announces the sitemap containing every published feature and translation', async ({ request }) => {
  expect((await request.head('/robots.txt')).status()).toBe(200)
  const robots = await request.get('/robots.txt')
  expect(robots.status()).toBe(200)
  expect(robots.headers()['content-type']).toContain('text/plain')
  const text = await robots.text()
  expect(text).toContain('User-agent: *\nDisallow:\n')
  const sitemap = text.match(/^Sitemap: (https?:\/\/\S+\/sitemap\.xml)$/m)?.[1]
  expect(sitemap).toBeTruthy()

  const response = await request.get('/sitemap.xml')
  expect(response.status()).toBe(200)
  const xml = await response.text()
  const features = [...xml.matchAll(/<loc>([^<]+\/features(?:\/[^<]+)?)<\/loc>/g)].map(match => match[1])
  const expected = getPublicPageLocales('/features').flatMap(({ code }) => {
    const files = readdirSync(code === 'en' ? 'content/features' : `content/features/${code}`)
    const paths = files.filter(file => file.endsWith('.mdx')).map(file => '/features/' + file.slice(0, -4))
    return ['/features', ...paths].map(path => new URL(localizedPublicPath(path, code), sitemap).href)
  })
  expect(features.sort()).toEqual(expected.sort())
})

async function openFeaturePage(page: Page, path = '/features') {
  await page.goto(path)
  await page.waitForFunction(() => {
    const root = document.querySelector('#__nuxt') as Element & {
      __vue_app__?: { $nuxt?: { isHydrating: boolean } }
    }
    return root?.__vue_app__?.$nuxt?.isHydrating === false
  })
}

test('browse compact feature groups, filter by category and reset an empty search', async ({ page }) => {
  await page.setViewportSize({ width: 1512, height: 861 })
  await openFeaturePage(page)

  const directory = page.locator('main > section').first()
  const groups = directory.locator('section')
  const cards = directory.locator('a[href^="/features/"]')
  const search = directory.getByPlaceholder('Search features')
  const category = directory.getByRole('combobox', { name: 'Category' })
  const groupCount = await groups.count()
  expect(groupCount).toBeGreaterThan(1)
  await expect(groups.first().getByRole('heading', { level: 2 })).toHaveText('Form Creation')
  await page.evaluate(() => document.fonts.ready.then(() => undefined))
  await expect(cards.nth(5)).toBeInViewport({ ratio: 1 })
  await expect(cards.first()).not.toContainText('Explore')
  await expect(groups.filter({ hasText: 'Design & Branding' }).getByRole('heading', { name: 'Custom domains' })).toBeVisible()

  await page.evaluate(() => window.scrollTo(0, 4000))
  await expect(category).toBeInViewport()
  await category.click()
  await page.getByRole('option', { name: 'Emails & Alerts', exact: true }).click()
  await expect(groups).toHaveCount(1)
  await expect(groups.getByRole('heading', { level: 2 })).toHaveText('Emails & Alerts')
  await expect(cards.first()).toBeInViewport({ ratio: 1 })
  await search.fill('slack')
  await expect(cards).toHaveCount(1)
  await expect(cards.first()).toContainText('Slack notifications')

  await search.fill('custom domains')
  await expect(cards).toHaveCount(0)
  await directory.getByRole('button', { name: 'All features' }).click()
  await expect(search).toHaveValue('')
  await expect(category).toHaveText('All features')
  await expect(groups).toHaveCount(groupCount)
})

test('find the form API and password protection without account settings', async ({ page }) => {
  await openFeaturePage(page)
  const directory = page.locator('main > section').first()
  const search = directory.getByPlaceholder('Search features')
  const results = directory.locator('a[href^="/features/"]')

  await search.fill('password')
  await expect(results).toHaveCount(1)
  await expect(results).toHaveAttribute('href', '/features/password-protection')
  await search.fill('account registration')
  await expect(results).toHaveCount(0)
  await search.fill('API')
  await expect(results).toHaveCount(1)
  await expect(results).toHaveAttribute('href', '/features/rest-api')
  await search.fill('OpnForm API')
  await results.click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('OpnForm REST API')
  await expect(page.locator('#setup')).toContainText('POST /open/forms')
})

test('the localized no-code guide starts with choices available to a guest', async ({ page }) => {
  await openFeaturePage(page, '/fr/features/no-code-form-builder')
  const instructions = await page.locator('#setup article').first().innerText()
  await page.locator('main a[href="/fr/forms/create/guest"]').first().click()

  const classic = page.getByTestId('form-style-classic')
  await expect(classic).toContainText('Classique')
  await classic.click()
  const contact = page.getByTestId('form-base-simple-contact')
  await expect(contact).toContainText('Formulaire de contact')
  await contact.click()
  await expect(page.locator('#form-editor')).toContainText('Message')
  expect(instructions).toContain('Classique')
  expect(instructions).toContain('Formulaire de contact')
})

test('find a feature, try the example and follow a recommendation', async ({ page }) => {
  await openFeaturePage(page)
  const main = page.getByRole('main')
  await main.getByPlaceholder('Search features').fill('conditional logic')
  await main.locator('a[href="/features/conditional-logic"]').click()

  const demo = main.getByRole('switch')
  await expect(demo).toHaveAttribute('aria-checked', 'true')
  await demo.click()
  await expect(demo).toHaveAttribute('aria-checked', 'false')
  await expect(main.getByText('Everyone sees the school group question.')).toBeVisible()
  await demo.press('Space')
  await expect(demo).toHaveAttribute('aria-checked', 'true')

  await main.locator('a[href="#setup"]').click()
  await expect(main.locator('#setup article')).toHaveCount(3)
  await main.locator('.feature-content summary').first().click()
  await expect(main.locator('.feature-content details[open] p')).toBeVisible()
  await main.locator('.feature-content a[href="/features/conditional-integrations"]').click()
  await expect(main.getByRole('heading', { level: 1 })).toHaveText('Conditional integrations')
  await expect(main.locator('.feature-content details[open]')).toHaveCount(0)
})

test('localized feature navigation stays in the selected language on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 })
  await openFeaturePage(page, '/features/custom-domains')
  await page.locator('footer summary[aria-label="Language"]').click()
  await page.locator('footer a[href="/fr/features/custom-domains"]').click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Domaines personnalisés')
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr')
  await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', /\/fr\/features\/custom-domains$/)
  await page.locator('.feature-content a[href="/fr/features/custom-smtp"]').click()
  await expect(page.locator('main h1')).toContainText('SMTP')
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr')
  await expect(page.locator('footer')).toContainText('Conçu en Europe.')
  await expect(page.locator('main section').first()).toBeInViewport()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
})

test('copy only the command from a translated API example and follow its next step', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.addInitScript(() => {
    let text = ''
    Object.defineProperty(navigator, 'clipboard', {
      value: {
        writeText: async (value: string) => { text = value },
        readText: async () => text,
      },
    })
  })
  await openFeaturePage(page, '/fr/features')
  const main = page.getByRole('main')
  await main.getByPlaceholder('Rechercher une fonctionnalité').fill('API')
  await main.locator('a[href="/fr/features/rest-api"]').click()
  await expect(main.locator('h1')).toHaveText('API REST d’OpnForm')
  const example = main.locator('.feature-content figure').filter({ hasText: 'cURL' })
  await example.getByRole('button', { name: 'Copier' }).click()
  await expect(example.getByRole('button', { name: 'Copié' })).toBeVisible()
  const command = await page.evaluate(() => navigator.clipboard.readText())
  expect(command).toContain('Bearer $OPNFORM_TOKEN')
  expect(command).toContain('$FORM_ID/submissions?status=completed&per_page=1')
  expect(command).not.toContain('budget_id')
  await expect(example).toContainText('80000')
  await expect(main.locator('.feature-content li').filter({ hasText: 'CRM' })).toBeVisible()
  await page.setViewportSize({ width: 320, height: 812 })
  await main.locator('.feature-content summary').last().click()
  await expect(main.locator('details[open]')).toContainText('/open/forms/{id}/submissions/{submission_id}')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
  await main.locator('.feature-content a[href="/fr/features/webhooks"]').click()
  await expect(main.locator('h1')).toContainText('Webhooks')
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr')
  await main.locator('.feature-content figure').getByRole('button', { name: 'Copier' }).click()
  const payload = await page.evaluate(() => navigator.clipboard.readText())
  expect(JSON.parse(payload).data.team_id.value).toBe('North Star')
})

test('offers manual selection of a localized AI prompt if automatic copying is unavailable', async ({ page }) => {
  await page.addInitScript(() => Object.defineProperty(navigator, 'clipboard', { value: undefined }))
  await openFeaturePage(page, '/es/features/ai-form-builder')
  const example = page.locator('.feature-content figure').filter({ hasText: 'globo' })
  await example.getByRole('button', { name: 'Copiar' }).click()
  await expect(example.getByRole('status')).toContainText('manualmente')
  expect(await page.evaluate(() => window.getSelection()?.toString())).toContain('vuelo en globo')
  await expect(page.locator('.feature-content a[href="/es/ai-form-builder"]')).toBeVisible()
})

test('displays the two embed examples as copyable text without running them', async ({ page }) => {
  for (const [slug, widget] of [['embed-forms', 'opnform-sdk.min.js'], ['popup-forms', 'embed-min.js']]) {
    await openFeaturePage(page, '/fr/features/' + slug)
    const figure = page.locator('.feature-content figure:has(code)')
    await expect(figure.getByRole('button', { name: 'Copier' })).toBeVisible()
    await expect(figure.locator('code')).toContainText('https://opnform.com/widgets/' + widget)
    await expect(figure.locator('code')).toContainText('</script>')
    await expect(page.locator('.nf-main, iframe[src*="/forms/"], script[src*="/widgets/' + widget + '"]')).toHaveCount(0)
  }
})

for (const path of ['/fr', '/fr/features/rest-api']) {
  test(`localizes the page, application and pricing offer metadata on ${path}`, async ({ page }) => {
    await openFeaturePage(page, path)
    const scripts = await page.locator('head script[type="application/ld+json"]').allTextContents()
    const graph = scripts.flatMap(script => JSON.parse(script)['@graph'] ?? [])
    const description = await page.locator('meta[name="description"]').getAttribute('content')
    expect(graph.find(node => node['@type'] === 'SoftwareApplication')).toMatchObject({
      description,
      offers: { name: 'Gratuit', url: 'https://opnform.com/fr/pricing' },
    })
    expect(graph.find(node => node['@type'] === 'WebPage')).toMatchObject({
      url: `https://opnform.com${path}`, description, inLanguage: 'fr',
    })
  })
}

test('switches languages on the API page and returns to a localized directory', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 812 })
  await openFeaturePage(page, '/pt/features/rest-api')
  await expect(page.locator('link[hreflang="pt-BR"]')).toHaveAttribute('href', /\/pt\/features\/rest-api$/)
  await page.locator('footer summary').filter({ hasText: 'Português' }).click()
  await page.locator('footer a[href="/nl/features/rest-api"]').click()
  await expect(page.locator('html')).toHaveAttribute('lang', 'nl')
  await expect(page.locator('main h1')).toHaveText('REST-API van OpnForm')
  await page.locator('main a[href="/nl/features"]').first().click()
  await expect(page.locator('main h1')).toContainText('functies')
  await expect(page.locator('main a[href="/nl/features/password-protection"]')).toBeVisible()
  await expect(page.locator('main a[href^="/features/"]')).toHaveCount(0)
  await page.evaluate(() => document.fonts.ready.then(() => undefined))
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
})
