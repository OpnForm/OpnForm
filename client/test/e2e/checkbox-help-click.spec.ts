import { expect, test } from '@playwright/test'
import { waitForAnonymousApiBudget, waitForAuthenticatedApiBudget } from './api-budget'

const api = process.env.PLAYWRIGHT_API_BASE_URL || 'http://127.0.0.1:8089'

test('clicking a checkbox or switch help text toggles it, and a link in it does not', async ({ page, request }, testInfo) => {
  await waitForAnonymousApiBudget(request, testInfo)
  const login = await request.post(`${api}/login`, { data: {
    email: 'e2e@example.test', password: 'Abcd@1234', remember: false,
  } })
  expect(login.ok(), await login.text()).toBeTruthy()
  const headers = { Authorization: `Bearer ${(await login.json()).token}`, Accept: 'application/json' }
  await waitForAuthenticatedApiBudget(request, testInfo, headers)
  const workspaces = await request.get(`${api}/open/workspaces`, { headers })
  expect(workspaces.ok()).toBeTruthy()
  const workspaceId = (await workspaces.json())[0].id
  const response = await request.post(`${api}/open/forms`, { headers, data: {
    title: `Checkbox help ${Date.now()}`, workspace_id: workspaceId, visibility: 'public',
    properties: [
      { id: 'box', name: 'I agree', type: 'checkbox', help: '<p>Box help with a <a href="#more">link</a></p>' },
      { id: 'switch', name: 'Send me news', type: 'checkbox', use_toggle_switch: true, help: '<p>Switch help</p>' },
    ],
    language: 'en', theme: 'default', presentation_style: 'classic', width: 'centered',
    size: 'md', border_radius: 'small', no_branding: false, dark_mode: 'light', color: '#3B82F6',
    uppercase_labels: false, transparent_background: false, auto_save: false, auto_focus: false,
    use_captcha: false, settings: { auto_next: false },
  } })
  expect(response.ok(), await response.text()).toBeTruthy()
  const form = (await response.json()).form

  try {
    await page.goto(`/forms/${form.slug}`)
    // SSR renders the controls before Vue attaches their click handlers.
    await page.waitForFunction(() => {
      const root = document.querySelector('#__nuxt') as Element & {
        __vue_app__?: { $nuxt?: { isHydrating: boolean } }
      }
      return root?.__vue_app__?.$nuxt?.isHydrating === false
    })
    const box = page.locator('input[type="checkbox"]#box')
    const toggle = page.getByRole('switch')
    await expect(box).not.toBeChecked()

    await page.getByText('Box help with a').click()
    await expect(box).toBeChecked()
    await page.getByText('Box help with a').click()
    await expect(box).not.toBeChecked()
    await page.getByRole('link', { name: 'link' }).click()
    await expect(page).toHaveURL(/#more$/)
    await expect(box).not.toBeChecked()
    // The label still toggles once, not twice
    await page.getByText('I agree', { exact: true }).click()
    await expect(box).toBeChecked()

    await expect(toggle).toHaveAttribute('aria-checked', 'false')
    await page.getByText('Switch help').click()
    await expect(toggle).toHaveAttribute('aria-checked', 'true')
    await page.getByText('Send me news', { exact: true }).click()
    await expect(toggle).toHaveAttribute('aria-checked', 'false')
  } finally {
    const removed = await request.delete(`${api}/open/forms/${form.slug}`, { headers })
    expect(removed.ok()).toBeTruthy()
  }
})
