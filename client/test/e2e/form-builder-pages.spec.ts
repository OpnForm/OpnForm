import { expect, test, type Page } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { localizedPublicPath, publicSiteLocales } from '../../lib/public-site-routes.js'

async function openBuilderPage(page: Page, path: string) {
  await page.goto(path)
  await page.waitForFunction(() => {
    const root = document.querySelector('#__nuxt') as Element & {
      __vue_app__?: { $nuxt?: { isHydrating: boolean } }
    }
    return root?.__vue_app__?.$nuxt?.isHydrating === false
  })
}

test.describe('localized form builder pages without JavaScript', () => {
  test.use({ javaScriptEnabled: false })
  const locales = publicSiteLocales.filter(locale => locale.coverage === 'full')

  for (const [slug, topic] of [['open-source-form-builder', 'Open'], ['self-hosted-form-builder', 'Self']]) {
    test(`serves the localized heading, FAQ and language links for ${slug}`, async ({ page }) => {
      for (const { code, language } of locales) {
        const path = localizedPublicPath(`/${slug}`, code)
        const file = new URL(`../../i18n/lang/site/${code}.json`, import.meta.url)
        const copy = JSON.parse(readFileSync(file, 'utf8')).publicSite
        const response = await page.goto(path, { waitUntil: 'domcontentloaded' })
        expect(response?.status(), path).toBe(200)
        await expect(page.locator('html')).toHaveAttribute('lang', language)
        const heading = [copy[`pillar${topic}Heading`], copy[`pillar${topic}Accent`]].join(' ')
        await expect(page.locator('h1')).toHaveText(heading)
        await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', new RegExp(`${path}$`))
        await expect(page.locator('link[hreflang]')).toHaveCount(locales.length)
        await expect(page.locator('footer a[hreflang]')).toHaveCount(locales.length - 1)
        const showcase = page.locator(topic === 'Open' ? '#product-showcase' : '#features')
        for (const [label, feature] of [['pillarNoCode', 'no-code-form-builder'], ['unlimitedSubmissions079c80', 'unlimited-submissions']]) {
          const card = showcase.getByRole('link').filter({ has: page.getByRole('heading', { name: copy[label], exact: true }) })
          await expect(card).toHaveAttribute('href', localizedPublicPath('/features/' + feature, code))
        }
        await expect(page.locator('button[aria-controls*="-faq-"]').first()).toHaveText(
          topic === 'Open' ? copy.pillarSourceQuestion : copy.pillarHostFreeQuestion,
        )
      }
    })
  }
})

test('try the open-source editor in French, then change language without losing the section', async ({ page }) => {
  await openBuilderPage(page, '/fr/open-source-form-builder?ref=demo')
  const demo = page.locator('#editor-demo')
  await demo.getByRole('button', { name: 'Ajouter le champ Entreprise' }).click()
  await expect(demo.getByText('Atelier Nord')).toBeVisible()
  await demo.getByRole('button', { name: 'Style', exact: true }).click()
  await demo.getByRole('button', { name: 'Violet' }).click()
  await demo.getByRole('button', { name: 'Équipe', exact: true }).click()
  await demo.getByRole('button', { name: 'Envoyer la réponse de test' }).click()
  const response = demo.getByRole('listitem').filter({ hasText: 'Marie Dubois' })
  await expect(response).toContainText('Atelier Nord')
  await expect(response).toContainText('Équipe')
  await demo.locator('#registration-responses').getByRole('button', { name: 'Retour au formulaire' }).click()
  await expect(demo.getByRole('button', { name: 'Violet' })).toHaveAttribute('aria-pressed', 'true')

  await page.locator('#source').getByRole('button', { name: 'Export' }).click()
  await expect(page.locator('#source')).toContainText('FormSubmissionExport.php')
  await page.locator('#compare-builders').getByRole('button', { name: /HeyForm/ }).click()
  await expect(page.locator('#compare-builders').getByRole('columnheader', { name: 'HeyForm' })).toBeVisible()

  await page.locator('a[href="#data-residency"]').first().click()
  await page.locator('footer summary').click()
  const portuguese = page.locator('footer a[hreflang="pt-BR"]')
  await expect(portuguese).toHaveAttribute('href', '/pt/open-source-form-builder?ref=demo#data-residency')
  await portuguese.click()
  await expect(page.locator('html')).toHaveAttribute('lang', 'pt-BR')
  await expect(page.locator('h1')).toHaveText('Seus formulários com código aberto.')
  await expect(page.locator('#data-residency a[href="/pt/self-hosted-form-builder"]')).toBeVisible()
})

test('compare self-hosted editions on mobile and choose a plan', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 })
  await page.addInitScript(() => Object.defineProperty(navigator, 'clipboard', { value: undefined }))
  await openBuilderPage(page, '/self-hosted-form-builder')
  const docker = page.locator('#docker')
  await docker.getByRole('button', { name: 'Copy' }).click()
  await expect(docker.getByRole('textbox')).toHaveValue((await docker.locator('code').allTextContents()).join('\n'))
  await docker.getByRole('button', { name: 'Storage', exact: true }).click()
  await expect(docker.getByRole('heading')).toHaveText('Keep responses on your infrastructure')
  await docker.getByRole('button', { name: 'Access', exact: true }).click()
  await expect(docker).toContainText('OIDC')

  const comparison = page.locator('#compare-editions')
  await comparison.getByRole('combobox').selectOption({ label: 'Cloud' })
  await expect(comparison.getByRole('columnheader', { name: 'Cloud' })).toBeVisible()
  await expect(comparison.getByRole('columnheader', { name: 'Enterprise' })).toHaveCount(0)

  const editions = page.locator('#editions')
  await editions.locator('summary').click()
  await expect(editions.getByText('We recommend Community')).toBeVisible()
  await editions.getByRole('button', { name: '3 or more' }).click()
  await expect(editions.getByText('We recommend Enterprise')).toBeVisible()
  await editions.getByRole('button', { name: '1–2' }).click()
  await editions.getByRole('checkbox').click()
  await expect(editions.getByText('We recommend Enterprise')).toBeVisible()
  await editions.getByRole('button', { name: /included features/ }).first().click()
  await expect(editions.getByText('Up to 2 users across the instance')).toBeVisible()
  await expect(page.evaluate(() => document.documentElement.scrollWidth)).resolves.toBe(375)
})
