import { expect, test } from '@playwright/test'
import { waitForAnonymousApiBudget, waitForAuthenticatedApiBudget } from './api-budget'

const api = process.env.PLAYWRIGHT_API_BASE_URL || 'http://127.0.0.1:8089'

for (const [device, viewport] of [
  ['desktop', { width: 1280, height: 800 }],
  ['phone', { width: 390, height: 844 }],
] as const) {
  test(`a long workspace name keeps the user menu reachable on ${device}`, async ({ page, request }, testInfo) => {
    await waitForAnonymousApiBudget(request, testInfo)
    const login = await request.post(`${api}/login`, { data: {
      email: 'e2e@example.test', password: 'Abcd@1234', remember: false,
    } })
    expect(login.ok(), await login.text()).toBeTruthy()
    const token = (await login.json()).token
    const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
    await waitForAuthenticatedApiBudget(request, testInfo, headers)
    const workspaces = await request.get(`${api}/open/workspaces`, { headers })
    expect(workspaces.ok()).toBeTruthy()
    const workspace = (await workspaces.json())[0]
    const rename = (name: string) => request.put(`${api}/open/workspaces/${workspace.id}`, {
      headers, data: { name, emoji: workspace.icon },
    })

    try {
      const renamed = await rename('A workspace name that is much too long to fit in the sidebar header')
      expect(renamed.ok(), await renamed.text()).toBeTruthy()
      // Logging out revokes the browser's token, so it gets its own and this one restores the name.
      const browserLogin = await request.post(`${api}/login`, { data: {
        email: 'e2e@example.test', password: 'Abcd@1234', remember: false,
      } })
      expect(browserLogin.ok(), await browserLogin.text()).toBeTruthy()
      await page.setViewportSize(viewport)
      await page.context().addCookies([{
        name: 'opnform_token', value: (await browserLogin.json()).token, url: testInfo.project.use.baseURL as string,
      }])
      await page.goto('/home')
      await expect(page.getByTestId('home-page')).toBeVisible()

      const sidebar = (await page.locator('aside').first().boundingBox())!
      const userMenu = page.getByRole('button', { name: 'User menu' })
      const box = (await userMenu.boundingBox())!
      expect(box.x + box.width).toBeLessThanOrEqual(sidebar.x + sidebar.width)
      // The avatar keeps its size rather than being squeezed by the name.
      const avatar = (await userMenu.locator('img').boundingBox())!
      expect(avatar.width).toBeCloseTo(avatar.height, 0)
      if (device === 'phone') {
        await expect(page.getByRole('button', { name: 'Workspace menu' })).toBeInViewport({ ratio: 1 })
      }

      // A click before hydration opens nothing, so retry until the menu shows.
      const logout = page.getByText('Logout', { exact: true })
      await expect(async () => {
        await userMenu.click()
        await expect(logout).toBeVisible({ timeout: 1_000 })
      }).toPass()
      await logout.click()
      await expect(page).toHaveURL(/\/login$/, { timeout: 20_000 })
    } finally {
      const restored = await rename(workspace.name)
      expect(restored.ok(), await restored.text()).toBeTruthy()
    }
  })
}

test('a long form title keeps the menu button on screen on a phone', async ({ page, request }, testInfo) => {
  await waitForAnonymousApiBudget(request, testInfo)
  const login = await request.post(`${api}/login`, { data: {
    email: 'e2e@example.test', password: 'Abcd@1234', remember: false,
  } })
  expect(login.ok(), await login.text()).toBeTruthy()
  const token = (await login.json()).token
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' }
  await waitForAuthenticatedApiBudget(request, testInfo, headers)
  const workspaces = await request.get(`${api}/open/workspaces`, { headers })
  expect(workspaces.ok()).toBeTruthy()
  const response = await request.post(`${api}/open/forms`, { headers, data: {
    title: `A form title that is much too long to fit on one line ${Date.now()}`,
    workspace_id: (await workspaces.json())[0].id, visibility: 'public',
    properties: [{ id: 'answer', name: 'Answer', type: 'text' }],
    language: 'en', theme: 'default', presentation_style: 'classic', width: 'centered',
    size: 'md', border_radius: 'small', no_branding: false, dark_mode: 'light', color: '#3B82F6',
    uppercase_labels: false, transparent_background: false, auto_save: false, auto_focus: false,
    use_captcha: false, settings: {},
  } })
  expect(response.ok(), await response.text()).toBeTruthy()
  const form = (await response.json()).form

  try {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.context().addCookies([{ name: 'opnform_token', value: token, url: testInfo.project.use.baseURL as string }])
    await page.goto(`/forms/${form.slug}/show/submissions`)
    await expect(page.locator('aside h1')).toHaveText(form.title)
    const menu = page.locator('aside').getByRole('button').last()
    await expect(menu).toBeInViewport({ ratio: 1 })
    await expect(async () => {
      await menu.click()
      await expect(page.locator('aside nav')).toBeVisible({ timeout: 1_000 })
    }).toPass()
  } finally {
    const removed = await request.delete(`${api}/open/forms/${form.id}`, { headers })
    expect(removed.ok(), await removed.text()).toBeTruthy()
  }
})
