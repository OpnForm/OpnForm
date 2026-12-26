import { expect, test, type APIRequestContext, type Page } from "@playwright/test"
import { createHmac } from "node:crypto"
import { createServer } from "node:http"
import { waitForAnonymousApiBudget, waitForAuthenticatedApiBudget } from "./api-budget"
import { hash } from "../../lib/utils.js"

test.setTimeout(240_000)

const API_BASE_URL = process.env.PLAYWRIGHT_API_BASE_URL || "http://127.0.0.1:8089"
const seededUser = {
  email: "e2e@example.test",
  password: "Abcd@1234",
}
const browserLogsByTest = new Map<string, string[]>()

function uniqueEmail(prefix = "playwright") {
  return `${prefix}+${Date.now()}${Math.random().toString(36).slice(2, 8)}@gmail.com`
}

function uniqueTitle(prefix = "Playwright Form") {
  return `${prefix} ${Date.now()} ${Math.random().toString(36).slice(2, 6)}`
}

function buildFormPayload(workspaceId: number, title: string, presentationStyle: "classic" | "focused" = "classic") {
  return {
    title,
    visibility: "public",
    workspace_id: workspaceId,
    properties: [
      {
        type: "nf-text",
        content: `<h1>${title}</h1><p>Please fill out this form.</p>`,
        name: "Title",
        id: "default_title",
      },
      {
        name: "Name",
        type: "text",
        hidden: false,
        required: true,
        placeholder: "Enter your full name",
        id: "default_name",
      },
      {
        name: "Email",
        type: "email",
        hidden: false,
        placeholder: "Enter your email address",
        id: "default_email",
      },
      {
        name: "Message",
        type: "text",
        hidden: false,
        multi_lines: true,
        placeholder: "Type your message here",
        id: "default_message",
      },
    ],
    language: "en",
    font_family: null,
    theme: "default",
    presentation_style: presentationStyle,
    width: "centered",
    size: presentationStyle === "focused" ? "lg" : "md",
    layout_rtl: false,
    border_radius: "small",
    dark_mode: "light",
    color: "#3B82F6",
    uppercase_labels: false,
    no_branding: false,
    transparent_background: false,
    submit_button_text: null,
    re_fillable: false,
    re_fill_button_text: "Fill Again",
    pdf_download_enabled: false,
    pdf_download_button_text: null,
    submitted_text: "Amazing, we saved your answers. Thank you for your time and have a great day!",
    redirect_url: null,
    max_submissions_count: null,
    max_submissions_reached_text: "This form has reached the maximum number of submissions.",
    editable_submissions: false,
    editable_submissions_button_text: "Edit submission",
    confetti_on_submission: false,
    show_progress_bar: false,
    auto_save: true,
    auto_focus: true,
    enable_partial_submissions: false,
    enable_ip_tracking: false,
    can_be_indexed: true,
    password: null,
    use_captcha: false,
    captcha_provider: "recaptcha",
    seo_meta: {},
    settings: presentationStyle === "focused" ? { navigation_arrows: true, auto_next: true } : {},
    analytics: [],
    tags: [],
    computed_variables: [],
  }
}

function buildOptionList(optionNames: string[]) {
  return optionNames.map((name) => ({ id: name, name }))
}

function buildTextField(id: string, name: string, overrides: Record<string, unknown> = {}) {
  return {
    id,
    name,
    type: "text",
    hidden: false,
    required: false,
    ...overrides,
  }
}

function buildEmailField(id: string, name: string, overrides: Record<string, unknown> = {}) {
  return {
    id,
    name,
    type: "email",
    hidden: false,
    required: false,
    ...overrides,
  }
}

function buildCheckboxField(id: string, name: string, overrides: Record<string, unknown> = {}) {
  return {
    id,
    name,
    type: "checkbox",
    hidden: false,
    required: false,
    ...overrides,
  }
}

function buildSelectField(id: string, name: string, options: string[], overrides: Record<string, unknown> = {}) {
  return {
    id,
    name,
    type: "select",
    hidden: false,
    required: false,
    allow_creation: false,
    without_dropdown: true,
    use_focused_selector: false,
    select: {
      options: buildOptionList(options),
    },
    ...overrides,
  }
}

function buildMultiSelectField(id: string, name: string, options: string[], overrides: Record<string, unknown> = {}) {
  return {
    id,
    name,
    type: "multi_select",
    hidden: false,
    required: false,
    allow_creation: false,
    without_dropdown: true,
    use_focused_selector: false,
    multi_select: {
      options: buildOptionList(options),
    },
    ...overrides,
  }
}

function buildPageBreak(id: string, nextText: string, previousText: string) {
  return {
    id,
    name: "Page Break",
    type: "nf-page-break",
    next_btn_text: nextText,
    previous_btn_text: previousText,
  }
}

// SSR inputs are actionable before Vue attaches their event handlers.
async function waitForHydration(page: Page) {
  await page.waitForFunction(() => {
    const root = document.querySelector('#__nuxt') as Element & {
      __vue_app__?: { $nuxt?: { isHydrating: boolean } }
    }
    return root?.__vue_app__?.$nuxt?.isHydrating === false
  })
}

async function gotoPageWithRetry(page: Page, path: string, readyCheck: () => Promise<void>, attempts = 8) {
  let lastError: unknown

  for (let attempt = 1; attempt <= attempts; attempt += 1) {
    try {
      const response = await page.goto(path, { waitUntil: "commit", timeout: 10_000 })
      expect(response?.status(), `unexpected status for ${path} on attempt ${attempt}`).toBeLessThan(500)
      await readyCheck()
      await waitForHydration(page)
      if (process.env.PLAYWRIGHT_DEV_SERVER === "1") {
        await page.waitForTimeout(5000)
      }
      return
    } catch (error) {
      lastError = error
      if (attempt === attempts) {
        break
      }

      await page.waitForTimeout(1500 + attempt * 500)
    }
  }

  throw lastError
}

async function openLogin(page: Page) {
  await gotoPageWithRetry(page, "/login", async () => {
    await expect(page.getByTestId("login-page")).toBeVisible({ timeout: 15_000 })
    await expect(page.locator('input[name="email"]')).toBeEnabled({ timeout: 15_000 })
    await expect(page.locator('input[name="password"]')).toBeEnabled({ timeout: 15_000 })
  })
}

async function openRegister(page: Page) {
  await gotoPageWithRetry(page, "/register", async () => {
    await expect(page.getByTestId("register-page")).toBeVisible({ timeout: 15_000 })
    await expect(page.locator('input[name="name"]')).toBeEnabled({ timeout: 15_000 })
    await expect(page.locator('input[name="email"]')).toBeEnabled({ timeout: 15_000 })
    await expect(page.locator('input[name="password"]')).toBeEnabled({ timeout: 15_000 })
  })
}

async function selectHearAboutUs(page: Page) {
  const select = page.getByRole("button", { name: "How did you hear about us?", exact: true })

  await expect(async () => {
    await select.click()
    await expect(select).toHaveAttribute("aria-expanded", "true")
  }).toPass({ timeout: 15_000 })

  await page.getByRole("option", { name: "Friend or Colleague", exact: true }).click()
}

async function registerUi(page: Page, email: string) {
  await openRegister(page)
  await selectHearAboutUs(page)
  await page.locator('input[name="name"]').fill("Playwright User")
  await page.locator('input[name="email"]').fill(email)
  await page.locator('input[name="password"]').fill("Abcd@1234")
  await page.locator('input[name="password_confirmation"]').fill("Abcd@1234")
  await page.locator('input[name="agree_terms"]').check({ force: true })

  // The preceding public SSR cases can exhaust the shared anonymous API bucket.
  // Honor the real server limit rather than disabling it for browser tests.
  for (let attempt = 0; attempt < 2; attempt += 1) {
    const [response] = await Promise.all([
      page.waitForResponse(response => response.url() === `${API_BASE_URL}/register` && response.request().method() === 'POST'),
      page.getByRole("button", { name: "Create account", exact: true }).click(),
    ])
    if (response.status() !== 429 || attempt === 1) {
      expect(response.ok()).toBeTruthy()
      break
    }
    const retryAfter = Number(response.headers()['retry-after'])
    expect(retryAfter).toBeGreaterThan(0)
    expect(retryAfter).toBeLessThanOrEqual(60)
    await new Promise(resolve => setTimeout(resolve, retryAfter * 1000 + 250))
  }
  await expect(page).toHaveURL(/\/forms\/create$/, { timeout: 30_000 })
}

async function dismissBlockingModals(page: Page) {
  const noThanksButton = page.getByRole("button", { name: "No thanks", exact: true })
  if (await noThanksButton.isVisible().catch(() => false)) {
    await noThanksButton.click()
  }
}

async function loginUi(page: Page, email = seededUser.email, password = seededUser.password) {
  await openLogin(page)
  await page.locator('input[name="email"]').fill(email)
  await page.locator('input[name="password"]').fill(password)

  await page.getByRole("button", { name: /log in to continue/i }).click()
  await expect(page).toHaveURL(/\/home$/, { timeout: 20_000 })
  await dismissBlockingModals(page)
  await expect(page.getByTestId("home-page")).toBeVisible()
}

async function logoutUi(page: Page) {
  await page.getByRole("button", { name: "User menu" }).click()
  await page.getByText("Logout", { exact: true }).click()
  await expect(page).toHaveURL(/\/login$/, { timeout: 20_000 })
}

async function renameEditorTitle(page: Page, title: string) {
  const titleWrapper = page.locator("#form-editor-title")
  await titleWrapper.click()
  const input = titleWrapper.locator("input")
  await expect(input).toBeVisible()
  await input.fill(title)
  await input.blur()
}

async function createFormThroughUi(page: Page, options: { title: string, style: "classic" | "focused" }) {
  await page.goto("/forms/create")
  await expect(page.getByText("Choose a form style")).toBeVisible()

  await page.getByTestId(options.style === "classic" ? "form-style-classic" : "form-style-focused").click()
  await expect(page.getByText("How do you want to start?")).toBeVisible()
  await page.getByTestId("form-base-simple-contact").click()

  await expect(page.locator("#form-editor")).toBeVisible()
  await renameEditorTitle(page, options.title)

  await page.getByTestId("save-form-button").click()
  await expect(page).toHaveURL(/\/forms\/.+\/show\/share/, { timeout: 30_000 })
  await dismissBlockingModals(page)
  await expect(page.getByRole("heading", { name: options.title, exact: true })).toBeVisible()
}

async function apiLogin(request: APIRequestContext) {
  const response = await request.post(`${API_BASE_URL}/login`, {
    data: {
      email: seededUser.email,
      password: seededUser.password,
      remember: false,
    },
    headers: {
      Accept: "application/json",
    },
  })

  expect(response.ok()).toBeTruthy()
  const data = await response.json()
  return data.token as string
}

function totpCode(base32Secret: string) {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567"
  const bits = base32Secret.replace(/=+$/, "").toUpperCase().split("")
    .map(char => alphabet.indexOf(char).toString(2).padStart(5, "0")).join("")
  const key = Buffer.from(bits.match(/.{8}/g)!.map(byte => parseInt(byte, 2)))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)))
  const digest = createHmac("sha1", key).update(counter).digest()
  const offset = digest[digest.length - 1] & 0x0f
  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, "0")
}

async function apiEnableTwoFactor(request: APIRequestContext, email: string, password: string) {
  const headers = { Accept: "application/json" }
  const login = await request.post(`${API_BASE_URL}/login`, { data: { email, password, remember: false }, headers })
  expect(login.ok()).toBeTruthy()
  const auth = { ...headers, Authorization: `Bearer ${(await login.json()).token}` }

  const enable = await request.post(`${API_BASE_URL}/settings/two-factor/enable`, { headers: auth })
  expect(enable.ok()).toBeTruthy()
  const { secret } = await enable.json()

  const confirm = await request.post(`${API_BASE_URL}/settings/two-factor/confirm`, {
    data: { code: totpCode(secret) },
    headers: auth,
  })
  expect(confirm.ok()).toBeTruthy()
  return (await confirm.json()).recovery_codes as { code: string }[]
}

async function apiWorkspaceId(request: APIRequestContext, token: string) {
  const response = await request.get(`${API_BASE_URL}/open/workspaces`, {
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
  })

  expect(response.ok()).toBeTruthy()
  const data = await response.json()
  return data[0].id as number
}

async function apiCreateForm(request: APIRequestContext, options: {
  title?: string,
  presentationStyle?: "classic" | "focused",
  payloadOverrides?: Record<string, unknown>,
} = {}) {
  const token = await apiLogin(request)
  const workspaceId = await apiWorkspaceId(request, token)
  const title = options.title || uniqueTitle()
  let lastFailure: { status: number, body: string } | null = null

  for (let attempt = 1; attempt <= 3; attempt += 1) {
    const response = await request.post(`${API_BASE_URL}/open/forms`, {
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
      data: {
        ...buildFormPayload(workspaceId, title, options.presentationStyle || "classic"),
        ...(options.payloadOverrides || {}),
      },
    })

    if (response.ok()) {
      const data = await response.json()
      return data.form as { id: number, slug: string, share_url: string, title: string }
    }

    lastFailure = {
      status: response.status(),
      body: await response.text(),
    }

    if (attempt < 3) {
      await new Promise((resolve) => setTimeout(resolve, attempt * 500))
    }
  }

  throw new Error(`Failed to create form via API (${lastFailure?.status}): ${lastFailure?.body}`)
}

async function apiListSubmissions(request: APIRequestContext, token: string, slug: string) {
  const response = await request.get(`${API_BASE_URL}/open/forms/${slug}/submissions`, {
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
  })

  expect(response.ok()).toBeTruthy()
  return response.json()
}

async function submitPublicForm(page: Page, slug: string, visitorName = "Playwright Visitor") {
  const visitorEmail = uniqueEmail("visitor")

  await openPublicForm(page, slug)
  await fillFieldInput(page, "default_name", visitorName)
  await fillFieldInput(page, "default_email", visitorEmail)
  await fillFieldInput(page, "default_message", "Playwright public submission")

  await page.getByRole("button", { name: /submit/i }).click()
  await expect(page.getByText("Amazing, we saved your answers. Thank you for your time and have a great day!")).toBeVisible()
  return { visitorName, visitorEmail }
}

async function openPublicForm(page: Page, slug: string) {
  await gotoPageWithRetry(page, `/forms/${slug}`, async () => {
    await expect(page.getByTestId("public-form-page")).toBeVisible()
  })
  await page.waitForLoadState("networkidle")
}

async function expectSubmissionSuccess(page: Page) {
  await expect(page.getByText("Amazing, we saved your answers. Thank you for your time and have a great day!")).toBeVisible()
}

function getOpenFormField(page: Page, fieldId: string) {
  return page.getByTestId(`open-form-field-${fieldId}`)
}

async function expectFieldError(page: Page, fieldId: string, message: string | RegExp) {
  const exact = typeof message === "string"
  const fieldMessage = getOpenFormField(page, fieldId).getByText(message, { exact })
  if (await fieldMessage.count()) {
    await expect(fieldMessage.first()).toBeVisible()
    return
  }

  await expect(page.locator("li").filter({ hasText: message }).first()).toBeVisible()
}

async function fillFieldInput(page: Page, fieldId: string, value: string) {
  const input = getOpenFormField(page, fieldId).locator("input, textarea").first()
  await input.click()
  await input.fill("")
  if (value) {
    await input.pressSequentially(value)
  }
  await input.blur()
}

async function fillLabeledInput(page: Page, label: string, value: string) {
  const input = page.getByLabel(label).first()
  await input.click()
  await input.fill("")
  if (value) {
    await input.pressSequentially(value)
  }
  await input.blur()
}

async function checkFieldCheckbox(page: Page, fieldId: string) {
  await getOpenFormField(page, fieldId).locator('input[type="checkbox"]').check({ force: true })
}

async function selectFlatOption(page: Page, fieldId: string, optionName: string, role: "radio" | "checkbox") {
  await getOpenFormField(page, fieldId).getByRole(role, { name: optionName, exact: true }).click()
}

let apiBudgetToken: string | undefined

test.beforeEach(async ({ page, request }, testInfo) => {
  await waitForAnonymousApiBudget(request, testInfo)
  apiBudgetToken ??= await apiLogin(request)
  await waitForAuthenticatedApiBudget(request, testInfo, { Authorization: `Bearer ${apiBudgetToken}` })
  const browserLogs: string[] = []
  browserLogsByTest.set(testInfo.testId, browserLogs)

  page.on("console", (message) => {
    browserLogs.push(`[console:${message.type()}] ${message.text()}`)
  })

  page.on("pageerror", (error) => {
    browserLogs.push(`[pageerror] ${error.stack || error.message}`)
  })

  page.on("requestfailed", (request) => {
    browserLogs.push(
      `[requestfailed] ${request.method()} ${request.url()} :: ${request.failure()?.errorText || "unknown"}`,
    )
  })
})

test.afterEach(async ({}, testInfo) => {
  const browserLogs = browserLogsByTest.get(testInfo.testId) || []

  if (testInfo.status !== testInfo.expectedStatus && browserLogs.length > 0) {
    await testInfo.attach("browser-logs", {
      body: browserLogs.join("\n"),
      contentType: "text/plain",
    })
  }

  browserLogsByTest.delete(testInfo.testId)
})

test("register succeeds and lands in the form creation flow", async ({ page }) => {
  await registerUi(page, uniqueEmail("register"))

  await expect(page).toHaveURL(/\/forms\/create$/, { timeout: 20_000 })
  await expect(page.getByText("Choose a form style")).toBeVisible()
})

test("login succeeds for the seeded user", async ({ page }) => {
  await loginUi(page)
  await expect(page.getByTestId("home-page").getByRole("link", { name: "Create Form" }).first()).toBeVisible()
})

test("MCP authorization uses the application name in the page and tab titles", async ({ page }) => {
  await loginUi(page)
  await page.goto("/mcp/authorize")
  await expect(page.getByText("This authorization request is invalid or has expired.")).toBeVisible()
  await expect(page.getByRole("heading", { name: "Connecting your OpnForm account" })).toBeVisible()
  await expect(page).toHaveTitle("Connect your OpnForm account - OpnForm")
  await expect(page.locator('meta[property="og:title"]')).toHaveAttribute("content", "Connect your OpnForm account")
})

test("invalid login stays on the login page", async ({ page }) => {
  await openLogin(page)
  await page.locator('input[name="email"]').fill(seededUser.email)
  await page.locator('input[name="password"]').fill("wrong-password")

  await page.getByRole("button", { name: /log in to continue/i }).click()
  await expect(page).toHaveURL(/\/login$/)
  await expect(page.getByText(/credentials/i)).toBeVisible()
})

test("password login with two-factor authentication shows a single verification modal", async ({ page, request }) => {
  const email = uniqueEmail("two-factor")
  await registerUi(page, email)
  const recoveryCodes = await apiEnableTwoFactor(request, email, "Abcd@1234")
  await page.context().clearCookies()
  await page.evaluate(() => localStorage.clear())

  await openLogin(page)
  await page.locator('input[name="email"]').fill(email)
  await page.locator('input[name="password"]').fill("Abcd@1234")
  await page.getByRole("button", { name: /log in to continue/i }).click()

  // The login form and the Google One Tap component share the pending 2FA state:
  // only one of them may answer a password login, or a second modal covers the first.
  await expect(page.getByRole("heading", { name: "Two-Factor Authentication" })).toBeVisible()
  const modal = page.getByRole("dialog")
  await expect(modal).toHaveCount(1)

  await modal.getByRole("button", { name: "Use recovery code instead" }).click()
  await modal.getByPlaceholder("Enter recovery code").fill(recoveryCodes[0].code)
  await modal.getByRole("button", { name: "Verify Recovery Code" }).click()
  await expect(page).toHaveURL(/\/home$/, { timeout: 20_000 })
})

test("logout clears auth and protected routes redirect to login", async ({ page }) => {
  await loginUi(page)
  await logoutUi(page)

  await page.goto("/home")
  await expect(page).toHaveURL(/\/login$/, { timeout: 20_000 })
})

test("classic form creation works end to end", async ({ page }) => {
  await loginUi(page)

  const title = uniqueTitle("Classic Form")
  await createFormThroughUi(page, { title, style: "classic" })

  const shareValue = page.getByTestId("copy-content-value").first()
  await expect(shareValue).toContainText("/forms/")

  const slug = new URL(page.url()).pathname.split("/")[2]
  await openPublicForm(page, slug)
  const submitButton = page.getByRole("button", { name: "Submit", exact: true })
  await expect(submitButton).toHaveCSS("background-color", "rgb(37, 99, 235)")
  await expect(submitButton).toHaveCSS("color", "rgb(255, 255, 255)")
})

test("focused form creation works end to end", async ({ page }) => {
  await loginUi(page)

  const title = uniqueTitle("Focused Form")
  await createFormThroughUi(page, { title, style: "focused" })

  const shareValue = page.getByTestId("copy-content-value").first()
  await expect(shareValue).toContainText("/forms/")
})

test("public form pages render the expected fields", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Public Fields") })

  await page.goto(`/forms/${form.slug}`)
  await expect(page.getByTestId("public-form-page")).toBeVisible()
  await expect(page.getByLabel("Name")).toBeVisible()
  await expect(page.getByLabel("Email")).toBeVisible()
  await expect(page.getByLabel("Message")).toBeVisible()
})

test("public site switches between English and French while forms keep their own language", async ({ page, request }) => {
  await page.goto("/pricing?utm_source=localization")
  await expect(page.locator("html")).toHaveAttribute("lang", "en")
  const footer = page.locator("footer")
  await footer.getByLabel("Language", { exact: true }).click()
  await footer.getByRole("link", { name: "Français", exact: true }).click()
  await expect(page).toHaveURL(/\/fr\/pricing\?utm_source=localization$/)
  await expect(page.getByRole("heading", { level: 1 })).toContainText("Des tarifs simples")
  await expect(page.locator("html")).toHaveAttribute("lang", "fr")
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", /\/fr\/pricing$/)
  await expect(page.locator('link[rel="alternate"][hreflang="en"]')).toHaveAttribute("href", /\/pricing$/)
  await expect(page.locator('link[rel="alternate"][hreflang="fr"]')).toHaveAttribute("href", /\/fr\/pricing$/)
  await expect(page.getByRole("link", { name: "Connexion", exact: true }).first()).toHaveAttribute("href", "/fr/login")
  await expect(page.locator("nav").getByLabel("Langue", { exact: true })).toHaveCount(0)
  await expect(footer.getByRole("link", { name: "Modèles", exact: true })).toHaveAttribute("href", "/templates")
  await footer.getByLabel("Langue", { exact: true }).click()
  await expect(footer.getByRole("link", { name: "English", exact: true })).toContainText("🇺🇸")
  await expect(footer.getByRole("link", { name: "English", exact: true })).toHaveAttribute(
    "href",
    "/pricing?utm_source=localization",
  )

  const form = await apiCreateForm(request, { payloadOverrides: { language: "de" } })
  await page.goto(`/forms/${form.slug}`)
  await expect(page.getByTestId("public-form-page")).toBeVisible()
  await expect(page.locator("html")).toHaveAttribute("lang", "de")
  await expect(page).toHaveURL(new RegExp(`/forms/${form.slug}$`))
  await expect(page.locator('link[rel="alternate"][hreflang]')).toHaveCount(0)
})

test("the Enterprise hosting link keeps the selected section across reloads and language changes", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/enterprise?utm_source=hosting")
  await waitForHydration(page)
  await page.getByRole("link", { name: "Hébergement en France" }).click()
  await expect(page).toHaveURL(/\/fr\/enterprise\?utm_source=hosting#data-residency$/)
  const section = page.locator("#data-residency")
  await expect(section.getByRole("heading", { level: 2 })).toBeInViewport()
  await expect(section).toContainText("Scaleway")
  await expect(section).toContainText("AES-256")

  await page.reload()
  await waitForHydration(page)
  const footer = page.locator("footer")
  await footer.getByLabel("Langue", { exact: true }).click()
  const english = footer.getByRole("link", { name: "English", exact: true })
  await expect(english).toHaveAttribute("href", "/enterprise?utm_source=hosting#data-residency")
  await english.click()
  await expect(page).toHaveURL(/\/enterprise\?utm_source=hosting#data-residency$/)
  await expect(section.getByRole("heading", { level: 2 })).toContainText("hosted in France")
  await expect(section.getByRole("heading", { level: 2 })).toBeInViewport()
})

test("the mobile public menu respects feature flags and keyboard navigation", async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 844 })
  await page.goto("/fr")
  await waitForHydration(page)
  const nav = page.locator("nav").first()
  const optionalLinks = nav.locator('a[href="/fr/pricing"]:visible, a[href="/fr/ai-form-builder"]:visible')
  // Exercise both configurations without requiring OpenAI or billing credentials in CI.
  const setFeatures = (enabled: boolean) => page.evaluate((enabled) => {
    const root = document.querySelector("#__nuxt") as Element & {
      __vue_app__: { $nuxt: { payload: { state: Record<string, { ai_features: boolean, billing: { enabled: boolean } }> } } }
    }
    const flags = root.__vue_app__.$nuxt.payload.state["$sfeatureFlags"]
    flags.ai_features = enabled
    flags.billing.enabled = enabled
  }, enabled)
  await setFeatures(true)
  await expect(optionalLinks).toHaveCount(2)
  await page.setViewportSize({ width: 320, height: 844 })
  const menu = nav.getByRole("button", { name: "Menu principal" })
  await menu.focus()
  await page.keyboard.press("Enter")
  await expect(menu).toHaveAttribute("aria-expanded", "true")
  await expect(optionalLinks).toHaveCount(2)
  await setFeatures(false)
  await expect(optionalLinks).toHaveCount(0)
  await page.keyboard.press("Escape")
  await expect(menu).toBeFocused()
  await expect(menu).toHaveAttribute("aria-expanded", "false")
  await menu.click()
  await nav.getByRole("link", { name: "Connexion", exact: true }).focus()
  await expect(menu).toHaveAttribute("aria-expanded", "true")
  await page.keyboard.press("Tab")
  await expect(menu).toHaveAttribute("aria-expanded", "false")
  await expect(menu).not.toBeFocused()
  await menu.click()
  await nav.getByRole("link", { name: "Entreprise", exact: true }).click()
  await expect(page).toHaveURL(/\/fr\/enterprise$/)
  await expect(menu).toHaveAttribute("aria-expanded", "false")
})

test("mobile pricing expands each plan independently", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 })
  await page.goto("/fr/pricing")
  await waitForHydration(page)
  const cards = page.getByRole("article").filter({ has: page.getByRole("button", { name: "Toutes les fonctionnalités" }) })
  await expect(cards).toHaveCount(4)
  const free = page.getByRole("article").filter({ has: page.getByRole("heading", { name: "Gratuit", exact: true }) })
  const features = free.getByRole("listitem")
  await expect(features).toHaveCount(3)
  await free.getByRole("button", { name: "Toutes les fonctionnalités" }).click()
  await expect(features.nth(3)).toBeVisible()
  await expect(cards).toHaveCount(3)
  await free.getByRole("button", { name: "Voir moins" }).click()
  await expect(features).toHaveCount(3)
  await page.getByRole("link", { name: "Comparer les offres", exact: true }).click()
  await expect(page.getByRole("table", { name: "Comparer les offres" })).toBeInViewport()
})

test("mobile comparisons keep both products visible and announce the selected volume", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 })
  await page.goto("/fr/opnform-vs-typeform")
  await waitForHydration(page)
  const tables = page.getByRole("table")
  await expect(tables).toHaveCount(2)
  for (const table of await tables.all()) {
    await table.getByRole("row").last().scrollIntoViewIfNeeded()
    const headings = table.getByRole("columnheader")
    await expect(headings).toHaveCount(2)
    for (const header of await headings.all()) await expect(header).toBeInViewport({ ratio: 1 })
  }
  const slider = page.getByRole("slider")
  await slider.press("Home")
  await expect(slider).toHaveAttribute("aria-valuetext", "100")
  await slider.press("ArrowRight")
  await expect(slider).toHaveAttribute("aria-valuetext", "250")
  await expect(page.locator("output")).toHaveText("250")
})

test("mobile open-source comparison switches products without moving the first column", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 })
  await page.emulateMedia({ reducedMotion: "no-preference" })
  await page.goto("/fr/open-source-form-builder")
  await waitForHydration(page)
  await expect(page.getByRole("heading", { level: 1 })).toHaveAccessibleName("Vos formulaires en open source.")
  const hero = page.locator("main > section").first()
  await expect(hero.getByRole("link", { name: /GitHub/ })).toHaveAttribute("href", "https://github.com/OpnForm/OpnForm")
  await expect(page.locator("#product-showcase a[href='/fr/features/no-code-form-builder']")).toBeVisible()
  await expect(page.locator("main picture img[src$='/paris.svg']")).toHaveCount(1)
  await expect(page.locator("main a[href='/fr/forms/create/guest']").first()).toBeVisible()
  await page.locator("main a[href='#data-residency']").click()
  const hosting = page.locator("#data-residency")
  await expect(hosting).toBeInViewport()
  await expect(hosting).toContainText("Scaleway")
  await expect(hosting.locator("a[href='/fr/self-hosted-form-builder']")).toBeVisible()
  await expect.poll(() => hosting.locator("picture img").evaluate((el: HTMLImageElement) => el.currentSrc)).toContain("paris.svg#pulse")

  const comparison = page.locator("#compare-builders")
  const table = comparison.getByRole("table")
  const selector = comparison.getByRole("combobox", { name: /Comparer avec/ })
  const licenses = table.getByRole("row").nth(1).getByRole("cell")
  await expect(licenses.first()).toHaveAccessibleName("OpnForm AGPLv3")
  await expect(licenses.last()).toHaveAccessibleName("Formbricks AGPLv3")
  await selector.focus()
  await selector.selectOption({ label: "LimeSurvey" })
  await expect(selector).toBeFocused()
  await expect(table.getByRole("columnheader")).toHaveCount(2)
  await expect(licenses).toHaveCount(2)
  await expect(licenses.first()).toHaveAccessibleName("OpnForm AGPLv3")
  await expect(licenses.last()).toHaveAccessibleName("LimeSurvey GPLv2+")
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320)

  await page.setViewportSize({ width: 1280, height: 900 })
  await expect(selector).toBeHidden()
  await expect(comparison.getByRole("button", { name: /LimeSurvey/ })).toHaveAttribute("aria-pressed", "true")
  await expect(licenses.last()).toHaveAccessibleName("GPLv2+")
  await comparison.getByRole("button", { name: /HeyForm/ }).click()
  await expect(table.getByRole("columnheader", { name: "HeyForm" })).toBeVisible()
  await expect(licenses.last()).toHaveAccessibleName("AGPLv3")
})

test("signed-in visitors hydrate both public builder pages and get the workspace creation links", async ({ page }) => {
  await loginUi(page)
  const hydrationErrors: string[] = []
  page.on("console", message => {
    if (/hydration.*mismatch/i.test(message.text())) hydrationErrors.push(message.text())
  })

  await page.goto("/fr/open-source-form-builder")
  await waitForHydration(page)
  await expect(page.locator("main > section a[href='/forms/create']")).toHaveCount(2)
  await page.goto("/fr/self-hosted-form-builder")
  await waitForHydration(page)
  await expect(page.getByRole("button", { name: "Copier", exact: true })).toBeVisible()
  expect(hydrationErrors).toEqual([])
})

test("the self-hosting hero copies only the Docker commands and handles a blocked clipboard", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 })
  await page.goto("/fr/self-hosted-form-builder")
  await waitForHydration(page)
  await expect(page.getByRole("heading", { level: 1 })).toHaveAccessibleName("Vos formulaires. Vos serveurs.")
  const hero = page.locator("main > section").first()
  const commands = [
    "git clone https://github.com/OpnForm/OpnForm.git",
    "cd OpnForm",
    "chmod +x scripts/docker-setup.sh",
    "./scripts/docker-setup.sh",
  ]
  await expect(hero.locator("code")).toHaveText(commands)
  await page.evaluate(() => {
    Object.defineProperty(navigator, "clipboard", {
      value: {
        writeText: async () => { throw new Error("Permission denied") },
      },
    })
  })
  const copy = hero.getByRole("button", { name: "Copier" })
  await copy.click()
  const manual = hero.getByRole("textbox", { name: /manuellement/ })
  await expect(manual).toHaveValue(commands.join("\n"))
  await page.evaluate(() => {
    navigator.clipboard.writeText = async value => { document.body.dataset.copied = value }
  })
  await copy.click()
  await expect(page.locator("body")).toHaveAttribute("data-copied", commands.join("\n"))
  await expect(hero.getByRole("button", { name: "Copié" })).toBeVisible()
  await expect(manual).toHaveCount(0)
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320)
})

test("self-hosting compares editions and links to the localized license on mobile", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "reduce" })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/self-hosted-form-builder")
  await waitForHydration(page)
  await page.getByRole("link", { name: "Comparer les éditions" }).click()
  const comparison = page.locator("#compare-editions")
  await expect(comparison).toBeInViewport()
  const table = comparison.getByRole("table")
  const selector = comparison.getByRole("combobox")
  await expect(selector.locator("option:checked")).toHaveText("Enterprise")
  const identity = table.getByRole("row").filter({ has: page.getByRole("rowheader", { name: "SSO", exact: true }) })
  await expect(identity.getByRole("cell").last()).toHaveAccessibleName(/Enterprise .*SAML/)
  await selector.selectOption({ label: "Cloud" })
  await expect(identity.getByRole("cell").last()).toHaveAccessibleName("Cloud Selon l’offre Cloud")
  await expect(page.locator("#editions a[href='/fr/self-hosted-form-builder/license']")).toBeVisible()
  const plan = page.locator("#editions article").first()
  const features = plan.getByRole("button", { name: /fonctionnalités incluses/ })
  await expect(plan.getByRole("list")).toHaveCount(0)
  await features.click()
  await expect(features).toHaveAttribute("aria-expanded", "true")
  await expect(plan.getByRole("list")).toBeVisible()
  await features.click()
  await expect(features).toHaveAttribute("aria-expanded", "false")
  const map = page.locator("#data-residency picture img")
  await map.scrollIntoViewIfNeeded()
  await expect.poll(() => map.evaluate((el: HTMLImageElement) => el.currentSrc)).toMatch(/paris\.svg$/)
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390)
  await page.setViewportSize({ width: 1280, height: 900 })
  await expect(features).toBeVisible()
  await features.click()
  await expect(plan.getByRole("list")).toBeVisible()
})

test("signed-in pricing opens the selected plan and billing period", async ({ page }) => {
  await loginUi(page)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/pricing")
  await waitForHydration(page)
  const modal = page.getByRole("dialog")
  for (const [plan, period] of [["Business", "Mensuel"], ["Enterprise", "Annuel"], ["Pro", "Mensuel"]]) {
    await page.getByRole("button", { name: period, exact: true }).click()
    await page.getByRole("button", { name: "Choisir l’offre " + plan, exact: true }).click()
    await expect(modal.getByRole("heading", { level: 1 })).toHaveText("Passer à l’offre " + plan)
    await expect(modal.getByRole("button", { name: period, exact: true })).toHaveAttribute("aria-pressed", "true")
    await page.keyboard.press("Escape")
    await expect(modal).toBeHidden()
  }
})

test("mobile pricing keeps every plan and its price visible without horizontal scrolling", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/pricing#feature-comparison")
  await waitForHydration(page)
  const table = page.getByRole("table", { name: "Comparer les offres" })
  const headers = table.getByRole("columnheader")
  await expect(headers).toHaveCount(4)
  await expect(table).toContainText("Prix par mois, facturation annuelle.")
  await expect(page.getByRole("link", { name: "Voir les tarifs", exact: true })).toHaveCount(0)
  await expect(page.locator("img[src$='product-cover-half.webp']")).toBeHidden()

  for (const width of [390, 320]) {
    await page.setViewportSize({ width, height: 844 })
    await table.getByRole("row", { name: /Hébergement en France/ }).scrollIntoViewIfNeeded()
    for (const header of await headers.all()) {
      await expect(header).toBeInViewport({ ratio: 1 })
      const price = header.locator("div").last()
      expect(await price.evaluate(el => el.scrollWidth <= el.clientWidth && el.offsetHeight <= parseFloat(getComputedStyle(el).lineHeight))).toBe(true)
    }
  }

  await page.getByRole("button", { name: "Mensuel", exact: true }).click()
  await expect(table).toContainText("Tarifs mensuels.")
  await expect(headers.last()).toContainText("250")
  await page.getByRole("button", { name: "Annuel", exact: true }).click()
  await expect(headers.last()).toContainText("220")
})

test("the mobile home keeps sharing cards compact and restores illustrations on wider screens", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr")
  const heading = page.getByRole("heading", { name: "Partager par lien", exact: true })
  await expect(heading).toBeVisible()
  expect(await heading.evaluate(el => {
    const icon = el.previousElementSibling!.getBoundingClientRect()
    const title = el.getBoundingClientRect()
    return icon.width > 0 && icon.right < title.left && icon.bottom > title.top && title.bottom > icon.top
  })).toBe(true)
  const decorations = page.locator("img[src$='product-cover-half.webp'], img[src$='/welcome/Graphic.svg']")
  await expect(decorations).toHaveCount(2)
  for (const image of await decorations.all()) await expect(image).toBeHidden()
  const illustrations = page.locator("article img[src*='/welcome/team-']")
  await expect(illustrations).toHaveCount(5)
  for (const image of await illustrations.all()) {
    await image.scrollIntoViewIfNeeded()
    await expect(image).toBeVisible()
    expect(await image.evaluate(el => {
      const card = el.closest("article")!.getBoundingClientRect()
      const img = el.getBoundingClientRect()
      return Math.min(img.left - card.left, card.right - img.right)
    })).toBeGreaterThanOrEqual(16)
  }
  await page.setViewportSize({ width: 1280, height: 800 })
  for (const image of await decorations.all()) await expect(image).toBeVisible()
})

const customerRequestTemplate = {
  id: 1, name: "Customer request", slug: "customer-request", image_url: "/img/logo.svg",
  short_description: "Tell us what you need.", industries: ["business_forms"], types: ["contact_forms"],
  structure: { title: "Customer request", properties: [] },
}

test("the public template catalog stays within the mobile viewport while its cards load", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 760 })
  const hydrationErrors: string[] = []
  page.on("console", message => {
    if (/hydration.*mismatch/i.test(message.text())) hydrationErrors.push(message.text())
  })
  const template = customerRequestTemplate
  for (const path of ["/templates", "/fr/industry"]) {
    let release!: () => void
    const pending = new Promise<void>(resolve => { release = resolve })
    const endpoint = /\/templates(?:\?|$)/
    await page.route(endpoint, async route => {
      if (route.request().isNavigationRequest()) return route.continue()
      await pending
      await route.fulfill({ json: [template] })
    })
    await page.goto(path)
    await waitForHydration(page)
    const grid = page.locator('.grid[aria-busy="true"]').first()
    await expect(grid).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320)
    release()
    const result = page.getByRole("link", { name: template.name, exact: true })
    await expect(result).toHaveAttribute("href", "/templates/customer-request")
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320)
    if (path === "/templates") {
      const search = page.getByLabel("Search templates")
      await search.fill("zzzzz")
      await expect(page.getByText("No templates found.")).toBeVisible()
      await expect(result).toHaveCount(0)
      await search.clear()
      await expect(result).toBeVisible()
    }
    await page.unroute(endpoint)
  }
  expect(hydrationErrors).toEqual([])
})

test("template covers and related cards switch aspect ratio together", async ({ page }) => {
  const template = customerRequestTemplate
  const related = { ...template, id: 2, name: "Feedback", slug: "feedback" }
  await page.route(/\/templates(?:\?|$)/, route => route.request().isNavigationRequest()
    ? route.continue()
    : route.fulfill({ json: [template, related] }))
  await page.route("**/templates/customer-request", route =>
    route.fulfill({ json: { ...template, related_templates: [related.slug] } }))
  await page.goto("/templates")
  await waitForHydration(page)
  await page.getByRole("link", { name: template.name, exact: true }).click()
  await page.waitForURL("**/templates/customer-request")
  const cover = page.getByAltText("Template cover image")
  const card = page.getByRole("link", { name: related.name, exact: true }).locator("img")
  for (const width of [320, 640, 1280]) {
    await page.setViewportSize({ width, height: 844 })
    for (const image of [cover, card]) {
      await expect(image).toBeVisible()
      const ratio = await image.evaluate(el => el.clientWidth / el.clientHeight)
      expect(ratio).toBeCloseTo(width < 640 ? 16 / 9 : 4 / 3, 1)
    }
  }
})

test("the AI landing pages link to localized ChatGPT examples and MCP connections", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 760 })
  for (const route of ["/fr/integrations", "/fr/ai-form-builder"]) {
    await page.goto(route)
    await waitForHydration(page)
    const promo = page.getByRole("complementary").filter({ hasText: "OpnForm pour ChatGPT" })
    await expect(promo.getByRole("link", { name: /via MCP/ })).toHaveAttribute("href", "/fr/mcp")
    await expect(promo.getByRole("link", { name: "OpnForm pour ChatGPT" })).toHaveAttribute("href", "/fr/form-builder-for-chatgpt")
  }
  const video = page.locator("video")
  await expect(video).toHaveAttribute("poster", /demo\.svg$/)
  await expect(video).toHaveJSProperty("paused", true)
  await expect(video).toHaveAttribute("preload", "none")
  await page.getByRole("link", { name: "OpnForm pour ChatGPT" }).first().click()
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("Créez des formulaires dans ChatGPT")
  await waitForHydration(page)
  await expect(page.getByText("Inscription à l’atelier")).toBeVisible()
  const examples = page.locator("#form-examples")
  for (const [tab, title] of [["Avis", "Vos premiers pas"], ["Contact", "Lancer un projet"], ["Inscription", "Repas de quartier"]]) {
    await examples.getByRole("tab", { name: tab }).click()
    await expect(examples.getByRole("tabpanel")).toContainText(title)
  }
  await expect(page.getByRole("link", { name: /via MCP/ })).toHaveAttribute("href", "/fr/mcp#connect")
  await expect(page.getByRole("button", { name: /Faut-il un compte OpnForm/ })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320)
})

test("the mobile MCP demo reserves the same space while typing and after rendering the form", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 540 })
  await page.emulateMedia({ reducedMotion: "no-preference" })
  await page.goto("/fr/mcp")
  const demo = page.getByRole("figure", { name: "Votre assistant IA" })
  await waitForHydration(page)
  await page.evaluate(() => document.fonts.ready)
  const height = await demo.evaluate(el => el.offsetHeight)
  await demo.scrollIntoViewIfNeeded()
  for (const status of ["Lecture en cours", "Création en cours", "Prêt"]) {
    await expect(demo.getByText(status, { exact: true })).toBeVisible()
    expect(await demo.evaluate(el => el.offsetHeight)).toBe(height)
  }
  await expect(page.getByRole("link", { name: "Découvrir le plugin ChatGPT" })).toHaveAttribute("href", "/fr/form-builder-for-chatgpt")
})

test("mobile feature cards keep their icons alongside titles and stack them on larger screens", async ({ page }) => {
  for (const [path, title] of [
    ["/fr/enterprise", "Contrôle d’accès"],
    ["/fr/mcp", "ChatGPT"],
    ["/fr/pricing", "Licence Enterprise"],
  ]) {
    await page.setViewportSize({ width: 320, height: 844 })
    await page.goto(path)
    await waitForHydration(page)
    await page.evaluate(() => document.fonts.ready)
    const heading = page.getByRole("article").getByRole("heading", { name: title, exact: true })
    await expect(heading).toBeVisible()
    const arrangement = () => heading.evaluate(el => {
      const icon = el.previousElementSibling!.getBoundingClientRect()
      const title = el.getBoundingClientRect()
      if (!icon.width) return "hidden"
      if (icon.bottom <= title.top) return "stacked"
      const aligned = Math.abs((icon.top + icon.bottom) - (title.top + title.bottom)) < 2
      return aligned && icon.right < title.left ? "inline" : "overlap"
    })
    await expect.poll(arrangement).toBe("inline")
    await page.setViewportSize({ width: 1280, height: 880 })
    await expect.poll(arrangement).toBe("stacked")
  }
})

test("pricing opens support from both the license card and FAQ", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/pricing")
  await waitForHydration(page)
  let opened = 0
  await page.exposeFunction("recordChatOpen", () => { opened++ })
  await page.evaluate(() => {
    const open = (window as Window & { recordChatOpen: () => void }).recordChatOpen
    Object.assign(window, { Crisp: { chat: { show: () => {}, open } } })
  })
  await expect(page.getByRole("link", { name: "Acheter une licence", exact: true })).toHaveAttribute("href", "/fr/self-hosted-form-builder/license")
  await page.getByRole("button", { name: "Facturation et achats", exact: true }).click()
  await expect.poll(() => opened).toBe(1)
  await page.getByRole("button", { name: "Contactez-nous", exact: true }).click()
  await expect.poll(() => opened).toBe(2)
})

test("the localized white-label example compares brands on all three screens", async ({ page }) => {
  await page.goto("/fr/enterprise#white-label")
  await waitForHydration(page)
  const demo = page.locator("#white-label")
  const example = demo.locator("[aria-live=polite]")
  const choose = (name: string) => demo.getByRole("button", { name, exact: true }).click()
  await expect(example).toContainText("Connectez-vous à Atelier Forms")
  await choose("OpnForm")
  await expect(example).toContainText("Connectez-vous à OpnForm")
  await choose("Tableau de bord")
  await expect(example).toContainText("Feuille de route")
  await choose("Atelier Forms")
  await expect(example).not.toContainText("Feuille de route")
  await expect(example).toContainText("Assistance")
  await choose("Invitation")
  await expect(example).toContainText("Rejoignez Design Studio sur Atelier Forms")
  await choose("OpnForm")
  await expect(example).toContainText("Rejoignez Design Studio sur OpnForm")
  await expect(demo.getByRole("link", { name: /licence Enterprise/ })).toHaveAttribute("href", "/fr/self-hosted-form-builder/license")
})

test("pricing distinguishes form branding from the self-hosted white-label app", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto("/fr/pricing#self-hosted")
  await waitForHydration(page)
  const comparison = page.locator("#feature-comparison")
  await expect(comparison.getByRole("row", { name: /Retirer la mention OpnForm/ }).getByRole("cell", { name: /Inclus/ })).toHaveCount(3)
  await expect(comparison.getByRole("row", { name: /Option d’hébergement en marque blanche/ }).getByRole("cell", { name: /Inclus/ })).toHaveCount(1)
  const plans = page.locator("#self-hosted")
  await expect(plans.getByRole("link", { name: /démo en marque blanche/ })).toHaveAttribute("href", "/fr/enterprise#white-label")
  await page.getByRole("button", { name: /Puis-je mettre toute l’application/ }).click()
  await expect(page.getByText(/un administrateur de l’instance/)).toBeVisible()
  await plans.getByRole("link", { name: "Acheter une licence" }).click()
  await expect(page.locator("#included").getByRole("link", { name: "Application en marque blanche" })).toHaveAttribute("href", "/fr/enterprise#white-label")
})

test("a self-hosted license shows the selected price and submits the matching period", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  const orders: unknown[] = []
  let release!: () => void
  const pending = new Promise<void>(resolve => { release = resolve })
  await page.route("**/licenses/create", async route => {
    orders.push(route.request().postDataJSON())
    await pending
    await route.fulfill({ status: 422, json: { errors: { billingEmail: ["Vérifiez votre adresse e-mail."] } } })
  })
  await page.goto("/fr/self-hosted/license?ref=pricing")
  await expect(page).toHaveURL(/\/fr\/self-hosted-form-builder\/license\?ref=pricing$/)
  await waitForHydration(page)
  const checkout = page.locator("#license")
  const submit = checkout.getByRole("button", { name: "Continuer vers Stripe" })
  await expect(submit).toBeInViewport()
  await expect(submit).toBeDisabled()
  const email = "billing@example.test"
  await checkout.getByRole("textbox").fill(email)
  for (const [name, period, price] of [["Annuel", "yearly", "167"], ["Mensuel", "monthly", "199"]]) {
    const selector = checkout.getByRole("button", { name, exact: true })
    await selector.click()
    await expect(selector).toHaveAttribute("aria-pressed", "true")
    await expect(checkout.locator('[aria-live="polite"]').first()).toContainText(price)
    await submit.click()
    if (period === "yearly") {
      await expect(checkout.getByRole("button", { name: "Mensuel", exact: true })).toBeDisabled()
      await expect(checkout.getByRole("textbox")).toBeDisabled()
      release()
    }
    await expect(submit).toBeEnabled()
    await expect(checkout).toContainText("Vérifiez votre adresse e-mail.")
    expect(orders.at(-1)).toEqual({ billingEmail: email, plan: "self_hosted", period })
  }
  expect(orders).toHaveLength(2)
  await page.getByRole("link", { name: "Acheter une licence", exact: true }).click()
  await expect(checkout).toBeInViewport()
})

test("Cloud hosting is included across plans and explained on the financial and comparison pages", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 })
  await page.goto("/fr/pricing#data-residency")
  const hosting = page.getByRole("row", { name: /Hébergement en France/ })
  await expect(hosting).toBeInViewport()
  const included = hosting.getByRole("cell", { name: /Inclus/ })
  await expect(included).toHaveCount(4)
  for (const cell of await included.all()) await expect(cell).toBeInViewport({ ratio: 1 })
  const question = page.getByRole("button", { name: /hébergement dans l’UE/i })
  await expect(question).toHaveAttribute("aria-expanded", "true")
  await expect(page.getByText(/Avec toutes les offres OpnForm Cloud/)).toBeVisible()

  await page.emulateMedia({ reducedMotion: "reduce" })
  await page.goto("/fr/industry#data-residency")
  const section = page.locator("#data-residency")
  await expect(section).toContainText("justificatifs de revenus")
  await expect(section).toContainText("AES-256")
  await expect(section.locator("picture img")).toHaveJSProperty(
    "currentSrc",
    new URL("/img/pages/enterprise/paris.svg", page.url()).href,
  )

  await page.goto("/fr/opnform-vs-typeform#data-residency")
  await expect(section).toContainText("Scaleway")
  await section.getByRole("link", { name: "Hébergement en France (UE)" }).click()
  await expect(page).toHaveURL(/\/fr\/enterprise#data-residency$/)
  await expect(section.getByRole("heading", { level: 2 })).toBeInViewport()
})

test("the English home suggests a supported browser language and remembers the choice", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 900 })
  await page.addInitScript(() => {
    Object.defineProperty(navigator, "languages", {
      get: () => sessionStorage.getItem("prefer-german") ? ["de-DE"] : ["ja-JP", "fr-CA", "de-DE"],
    })
  })

  await page.goto("/?utm_source=language-suggestion#live-demo")
  const suggestion = page.getByRole("link", { name: "Continuer en français" })
  await expect(suggestion).toBeVisible()
  await expect(page.locator("html")).toHaveAttribute("lang", "en")
  await expect(suggestion).toHaveAttribute("href", "/fr?utm_source=language-suggestion#live-demo")
  await suggestion.click()
  await expect(page).toHaveURL(/\/fr\?utm_source=language-suggestion#live-demo$/)
  await expect(page.locator("html")).toHaveAttribute("lang", "fr")
  await expect.poll(() => page.evaluate(() => localStorage.getItem("opnform:public-language"))).toBe("fr")

  await page.evaluate(() => sessionStorage.setItem("prefer-german", "1"))
  await page.goto("/")
  await expect(suggestion).toBeVisible()
  const card = suggestion.locator("..")
  await expect(card).toHaveCSS("position", "fixed")
  await expect(card).toBeInViewport({ ratio: 1 })

  await page.getByRole("button", { name: "Fermer la suggestion de langue" }).click()
  await expect(suggestion).toHaveCount(0)
  const until = await page.evaluate(() => Number(localStorage.getItem("opnform:language-suggestion-dismissed-until")))
  expect(Math.abs(until - Date.now() - 7 * 86400000)).toBeLessThan(5000)
  expect(await page.evaluate(() => localStorage.getItem("opnform:public-language"))).toBe("fr")

  await page.clock.install({ time: until - 86400000 })
  await page.reload()
  await page.waitForFunction(() => "__vue_app__" in document.getElementById("__nuxt")!)
  await page.clock.fastForward(1500)
  await expect(suggestion).not.toBeVisible()
  await page.clock.fastForward(86400000)
  await page.reload()
  await expect(suggestion).toBeVisible()
})

test("the language prompt stays during interaction and fades without saving a choice", async ({ page }) => {
  await page.addInitScript(() => {
    Object.defineProperty(navigator, "languages", { get: () => ["de-DE"] })
  })
  await page.clock.install()
  await page.goto("/")
  const link = page.getByRole("link", { name: "Weiter auf Deutsch" })
  await expect(link).toBeVisible()
  await expect(link).toContainText("🇩🇪")
  await link.hover()
  await page.clock.fastForward(21_000)
  await expect(link).toBeVisible()
  await link.focus()
  await page.mouse.move(0, 0)
  await page.clock.fastForward(21_000)
  await expect(link).toBeVisible()
  await link.blur()
  await page.clock.fastForward(19_000)
  await expect(link).toBeVisible()
  await page.clock.fastForward(1100)
  await expect(link).toHaveCount(0)
  expect(await page.evaluate(() => localStorage.getItem("opnform:public-language"))).toBeNull()
  expect(await page.evaluate(() => localStorage.getItem("opnform:language-suggestion-dismissed-until"))).toBeNull()
})

test("the footer remembers English and explicit public URLs keep their language", async ({ page }) => {
  await page.addInitScript(() => {
    Object.defineProperty(navigator, "languages", { get: () => ["fr-FR"] })
  })

  await page.goto("/pricing")
  await expect(page.locator("html")).toHaveAttribute("lang", "en")
  await expect(page.getByRole("link", { name: "Continuer en français" })).toHaveCount(0)
  await page.goto("/de/pricing")
  await expect(page.locator("html")).toHaveAttribute("lang", "de")
  await expect(page.getByRole("link", { name: "Continuer en français" })).toHaveCount(0)

  await page.goto("/fr")
  await page.waitForFunction(() => "__vue_app__" in document.getElementById("__nuxt")!)
  const footer = page.locator("footer")
  await footer.getByLabel("Langue", { exact: true }).click()
  await footer.getByRole("link", { name: "English", exact: true }).click()
  await expect(page).toHaveURL(/\/$/)
  await expect(page.locator("html")).toHaveAttribute("lang", "en")
  await expect.poll(() => page.evaluate(() => localStorage.getItem("opnform:public-language"))).toBe("en")
  await expect(page.getByRole("link", { name: "Continuer en français" })).toHaveCount(0)
})

test("Google Forms import from a French comparison keeps the localized sign-in and import destination", async ({ page }) => {
  await page.goto("/fr/opnform-vs-googleforms")
  await page.waitForFunction(() => "__vue_app__" in document.getElementById("__nuxt")!)
  await page.getByRole("link", { name: "Importer un formulaire Google Forms", exact: true }).first().click()
  await expect(page).toHaveURL(/\/fr\/login$/)
  await page.waitForFunction(() => "__vue_app__" in document.getElementById("__nuxt")!)
  await page.getByLabel("Adresse e-mail", { exact: true }).fill(seededUser.email)
  await page.getByLabel("Mot de passe", { exact: true }).fill(seededUser.password)
  await page.getByRole("button", { name: "Connectez-vous pour continuer", exact: true }).click()
  await expect(page).toHaveURL(/\/forms\/create\?import=google_forms$/)
})

test("Google signup resumes a pending import and clears the intended URL", async ({ page, request }) => {
  const token = await apiLogin(request)
  await page.goto("/forms/create?import=google_forms&login_locale=fr")
  await expect(page).toHaveURL(/\/fr\/login$/)
  await page.evaluate(() => {
    localStorage.setItem("opnform:oauth-state:google-test-state", JSON.stringify({
      provider: "google",
      expiresAt: Date.now() + 60_000,
      locale: "fr",
    }))
  })

  const origin = new URL(page.url()).origin
  await page.route(`${API_BASE_URL}/oauth/google/callback`, route => route.fulfill({
    headers: { "access-control-allow-origin": origin, "access-control-allow-credentials": "true" },
    json: { token, expires_in: 300, new_user: true },
  }))
  await page.goto("/oauth/google/callback?state=google-test-state&code=google-test-code")
  await expect(page).toHaveURL(/\/forms\/create\?import=google_forms$/)
  const cookies = await page.context().cookies()
  expect(cookies.some(cookie => cookie.name === "intended_url")).toBe(false)
})

test("a French guest stays on the localized route when the form preview opens", async ({ page }) => {
  await page.goto("/fr/forms/create/guest")
  await page.getByTestId("form-style-classic").click()
  await page.getByTestId("form-base-simple-contact").click()
  await expect(page.locator(".open-complete-form")).toBeVisible()
  await expect(page).toHaveURL(/\/fr\/forms\/create\/guest$/)
  await expect(page.locator("html")).toHaveAttribute("lang", "fr")
})

test("a missing localized integration declares the language of the error page", async ({ page }) => {
  const response = await page.goto("/de/integrations/missing-guide")
  expect(response?.status()).toBe(404)
  await expect(page.locator("html")).toHaveAttribute("lang", "de")
  await expect(page.getByRole("heading", { level: 1 })).toContainText("Seite nicht gefunden")
})

test("a French guest can return to the localized home page from the mobile editor fallback", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 900 })
  await page.goto("/fr/forms/create/guest")
  await expect(page.getByRole("dialog")).toBeVisible()
  await page.keyboard.press("Escape")
  await expect(page.getByText("Pour créer un formulaire, ouvrez cette page", { exact: false })).toBeVisible()
  await page.getByRole("link", { name: "Retour à l’accueil", exact: true }).click()
  await expect(page).toHaveURL(/\/fr$/)
})

test("French marketing copy stays localized through the interactive home demo", async ({ page }) => {
  test.setTimeout(35_000)
  await page.goto("/fr")
  await expect(page.getByRole("heading", { level: 1 })).toContainText("Vos formulaires, à votre image.")
  await expect(page.getByRole("heading", { name: "Ces équipes utilisent OpnForm" })).toBeVisible()
  await expect(page.getByRole("link", { name: /Plus de 3\s000 étoiles sur GitHub/ })).toBeVisible()

  const demo = page.getByTestId("live-demo")
  await expect(async () => {
    await demo.evaluate(element => element.scrollIntoView({ block: "center" }))
    await expect(demo.getByRole("heading", { name: "Essayez OpnForm" })).toBeVisible({ timeout: 1000 })
  }).toPass({ timeout: 10_000 })
  const next = demo.getByRole("button", { name: "Suivant", exact: true })
  const advance = async () => {
    await expect(next).toHaveCount(1)
    await next.click()
  }

  await advance()
  await expect(demo.getByText("Comment vous appelez-vous ?", { exact: true })).toBeVisible()
  await advance()
  await expect(demo.getByText("Quelle note donnez-vous à cette démo ?", { exact: true })).toBeVisible()
  await demo.getByRole("button", { name: /5/ }).click()
  await expect(demo.getByText("À quoi vous servirait ce formulaire ?", { exact: true })).toBeVisible()
  await demo.getByText("Avis des clients", { exact: true }).click()
  await expect(demo.getByText("Laissez-nous un commentaire", { exact: true })).toBeVisible()
  await advance()
  await demo.getByText("Oui, afficher la question suivante", { exact: true }).click()
  await expect(demo.getByText("À quelle adresse peut-on vous recontacter ?", { exact: true })).toBeVisible()
  await advance()
  await expect(demo.getByText("Merci, Alex Morgan.")).toBeVisible()
  await demo.getByRole("button", { name: "Envoyer la réponse de test" }).click()
  await expect(demo.getByRole("heading", { name: "Démo terminée" })).toBeVisible()

  await page.getByRole("button", { name: "Des champs adaptés à vos besoins" }).click()
  await expect(page.getByText("Recueillez des réponses plus précises")).toBeVisible()
  await expect(page.locator('img[src="/img/pages/welcome/feature-5.png"]')).toBeVisible()
})

test("French sign-in returns French validation for an unknown account", async ({ page }) => {
  await gotoPageWithRetry(page, "/fr/login", async () => {
    await expect(page.getByTestId("login-page")).toBeVisible()
  })
  await page.waitForFunction(() => {
    const root = document.getElementById("__nuxt")
    return root && "__vue_app__" in root
  })
  await page.getByLabel("Adresse e-mail").fill(uniqueEmail("french-login"))
  await page.getByLabel("Mot de passe", { exact: true }).fill("Abcd@1234")
  await page.getByRole("button", { name: "Connectez-vous pour continuer" }).click()
  await expect(page.getByText("Adresse e-mail ou mot de passe incorrect.", { exact: true })).toBeVisible()
})

test("share page displays the public form URL", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Share URL") })

  await loginUi(page)
  await page.goto(`/forms/${form.slug}/show/share`)

  const shareValue = page.getByTestId("copy-content-value").first()
  await expect(shareValue).toContainText(form.slug)
  await expect(page.getByTestId("copy-content-button").first()).toBeVisible()
})

test("editing an existing form title persists after save", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Editable Form") })
  const updatedTitle = uniqueTitle("Updated Form")

  await loginUi(page)
  await page.goto(`/forms/${form.slug}/edit`)
  await expect(page.locator("#form-editor")).toBeVisible()

  await renameEditorTitle(page, updatedTitle)

  await page.getByTestId("save-form-button").click()
  await expect(page.getByTestId("form-save-status")).toHaveText("All changes saved", { timeout: 30_000 })
  await expect(page).toHaveURL(new RegExp(`/forms/${form.slug}/edit$`))
  await page.reload()
  await expect(page.locator("#form-editor-title")).toHaveText(updatedTitle)
})

test("editor undo and redo preserve a renamed form through save", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("History Original") })
  const updatedTitle = uniqueTitle("History Edited")
  await loginUi(page)
  await page.goto(`/forms/${form.slug}/edit`)
  await expect(page.locator("#form-editor")).toBeVisible()
  // UndoRedo clears the initial mounted state after 500 ms.
  await page.waitForTimeout(650)
  const undo = page.locator("#form-editor button").filter({ has: page.locator('[class*="undo"]') }).first()
  const redo = page.locator("#form-editor button").filter({ has: page.locator('[class*="redo"]') }).first()
  await expect(undo).toBeDisabled()
  await renameEditorTitle(page, updatedTitle)
  await expect(undo).toBeEnabled()
  await undo.click()
  await expect(page.locator("#form-editor-title")).toHaveText(form.title)
  await expect(redo).toBeEnabled()
  await redo.click()
  await expect(page.locator("#form-editor-title")).toHaveText(updatedTitle)
  await page.getByTestId("save-form-button").click()
  await expect(page.getByTestId("form-save-status")).toHaveText("All changes saved", { timeout: 30_000 })
  await expect(page).toHaveURL(new RegExp(`/forms/${form.slug}/edit$`))
  await page.reload()
  await expect(page.locator("#form-editor-title")).toHaveText(updatedTitle)
})

test("calendar selection and clear preserve the submitted day", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Calendar Compatibility"),
    payloadOverrides: { properties: [{ id: "appointment", name: "Appointment", type: "date", required: true, date_format: "yyyy-MM-dd" }] },
  })
  await openPublicForm(page, form.slug)
  const trigger = page.getByRole("button", { name: "Appointment — Select date", exact: true })
  const clear = page.getByRole("button", { name: "Appointment — Clear date", exact: true })
  await trigger.click()
  await expect(trigger).toHaveAttribute("aria-expanded", "true")
  await expect(trigger).toHaveCSS("border-top-color", "rgba(0, 0, 0, 0)")
  const day = page.locator(".vc-day:not(.is-not-in-month)").filter({ has: page.locator(".vc-day-content").filter({ hasText: /^15$/ }) }).first()
  const selectedDay = (await day.getAttribute("class"))?.match(/(?:^|\s)id-(\d{4}-\d{2}-\d{2})(?:\s|$)/)?.[1]
  expect(selectedDay).toBeTruthy()
  await day.getByRole("button").click()
  await expect(page.getByRole("button", { name: `Appointment — Selected date: ${selectedDay}`, exact: true })).toBeVisible()
  await clear.click()
  await expect(trigger).toHaveAttribute("aria-expanded", "false")
  await expect(page.locator(".vc-container")).toBeHidden()
  await trigger.click()
  await expect(trigger).toHaveAttribute("aria-expanded", "true")
  await day.getByRole("button").click()
  for (const key of ["Enter", "Space"]) {
    await clear.press(key)
    await expect(trigger).toHaveAttribute("aria-expanded", "false")
    await expect(page.locator(".vc-container")).toBeHidden()
    await trigger.click()
    await expect(trigger).toHaveAttribute("aria-expanded", "true")
    await day.getByRole("button").click()
  }
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)
  const token = await apiLogin(request)
  const submissions = await apiListSubmissions(request, token, form.slug)
  expect(submissions.data[0].data.appointment.slice(0, 10)).toBe(selectedDay)
})

test("a hidden field label still names the public slider", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Hidden Slider Label"),
    payloadOverrides: {
      properties: [{ id: "urgency", name: "How urgent is it?", type: "slider", hide_field_name: true }],
    },
  })
  await openPublicForm(page, form.slug)

  const slider = page.getByRole("slider", { name: "How urgent is it?", exact: true })
  await expect(slider).toBeVisible()
  await expect(page.locator('label[for="urgency"]')).toHaveClass("sr-only")
})

test("a required public radio group describes the error on the focused choice", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Required Radio"),
    payloadOverrides: {
      properties: [{
        id: "region",
        name: "Region",
        type: "select",
        required: true,
        without_dropdown: true,
        help: "Choose your region.",
        select: { options: buildOptionList(["North", "South"]) },
      }],
    },
  })
  await openPublicForm(page, form.slug)

  const group = page.getByRole("radiogroup", { name: "Region", exact: true })
  const north = group.getByRole("radio", { name: "North", exact: true })
  const south = group.getByRole("radio", { name: "South", exact: true })
  await expect(group).toHaveAccessibleDescription("Choose your region.")
  await expect(north).not.toHaveAttribute("aria-describedby")

  await page.getByRole("button", { name: "Submit", exact: true }).press("Enter")
  await expect(north).toBeFocused()
  await expect(group).toHaveAttribute("aria-invalid", "true")
  await expect(north).toHaveAccessibleDescription("Choose your region. This field is required.")
  await north.press("ArrowDown")
  await expect(south).toBeFocused()
  await expect(south).toHaveAccessibleDescription("Choose your region. This field is required.")

  await south.press("Space")
  await expect(south).toBeChecked()
  await expect(group).not.toHaveAttribute("aria-invalid")
  await expect(group).toHaveAccessibleDescription("Choose your region.")
  await expect(south).not.toHaveAttribute("aria-describedby")

  await page.getByRole("button", { name: "Submit", exact: true }).press("Enter")
  await expect(page.getByText("Amazing, we saved your answers.", { exact: false }).first()).toBeVisible()
})

test("public dropdown links its help and error and the selected scale value has contrast", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Accessible Dropdown"),
    payloadOverrides: {
      color: "#3B82F6",
      properties: [
        {
          id: "department",
          name: "Department",
          type: "select",
          required: true,
          help: "Choose the department where you live.",
          select: { options: buildOptionList(["North", "South", "East", "West", "Central"]) },
        },
        {
          id: "satisfaction",
          name: "Satisfaction",
          type: "scale",
          scale_min_value: 1,
          scale_max_value: 5,
          scale_step_value: 1,
        },
      ],
    },
  })
  await openPublicForm(page, form.slug)

  const trigger = page.getByRole("button", { name: "Department", exact: true })
  await expect(trigger).toHaveAccessibleDescription("Choose the department where you live.")
  await page.getByRole("button", { name: /submit/i }).click()
  await expect(trigger).toBeFocused()
  await expect(trigger).toHaveAttribute("aria-invalid", "true")
  await expect(trigger).toHaveAccessibleDescription(/Choose the department where you live.*required/)

  await page.mouse.move(0, 0)
  await trigger.press("Enter")
  const listbox = page.getByRole("listbox", { name: "Department", exact: true })
  const search = page.getByRole("combobox", { name: "Search", exact: true })
  await expect(search).toBeFocused()
  await search.fill("South")
  await page.keyboard.press("Tab")
  await expect(page.getByRole("button", { name: "Clear search — Department" })).toBeFocused()
  await page.keyboard.press("Escape")
  await expect(trigger).toBeFocused()
  await expect(listbox).toBeHidden()

  await trigger.press("Enter")
  await expect(search).toHaveValue("")
  await search.fill("North")
  await expect(listbox.getByRole("option")).toHaveCount(1)
  await search.press("ArrowDown")
  await expect(search).toHaveAttribute("aria-activedescendant", /-option-0$/)
  await expect(listbox.getByRole("option", { name: "North", exact: true })).toBeVisible()
  await search.press("Enter")
  await expect(trigger).toBeFocused()
  await expect(trigger).not.toHaveAttribute("aria-invalid", "true")
  await expect(trigger).toHaveAccessibleDescription(/Choose the department where you live.*North/)

  const rating = page.getByRole("radio", { name: "3", exact: true })
  await rating.click()
  await expect(rating).toBeChecked()
  await expect(rating).toHaveCSS("color", "rgb(0, 0, 0)")
  await expect(rating).toHaveCSS("background-color", "rgb(59, 130, 246)")
})

for (const deferredFonts of [false, true]) {
  test(`font picker opens from Design and applies a font${deferredFonts ? " after a delayed response" : ""}`, async ({ page, request }) => {
    const form = await apiCreateForm(request, { title: uniqueTitle("Font Picker") })
    let releaseFonts = () => {}
    let fontsRequested = false
    const pendingFonts = new Promise<void>(resolve => { releaseFonts = resolve })
    await page.route("**/fonts", async route => {
      fontsRequested = true
      if (deferredFonts) await pendingFonts
      return route.fulfill({ json: ["Roboto", "Open Sans"] })
    })
    // The test covers the picker and applied font style without requiring a CDN connection.
    await page.route("https://fonts.googleapis.com/**", route => route.fulfill({ contentType: 'text/css', body: '' }))

    const token = await apiLogin(request)
    const baseURL = test.info().project.use.baseURL
    if (!baseURL) throw new Error("Playwright baseURL is required")
    await page.context().addCookies([{ name: "opnform_token", value: token, url: baseURL }])
    await page.goto(`/forms/${form.slug}/edit`)
    await expect(page.locator("#form-editor")).toBeVisible()

    // Exercise the enabled UI without requiring a Google Fonts API key in CI.
    await page.evaluate(() => {
      // Nuxt 4 keeps the hydrated payload on the app rather than window.__NUXT__.
      const root = document.querySelector('#__nuxt') as Element & {
        __vue_app__: { $nuxt: { payload: { state: Record<string, { services: { google: { fonts: boolean } } }> } } }
      }
      root.__vue_app__.$nuxt.payload.state["$sfeatureFlags"].services.google.fonts = true
    })

    const pageErrors: string[] = []
    page.on("pageerror", error => pageErrors.push(error.message))
    page.on("console", message => { if (message.type() === 'error') pageErrors.push(message.text()) })

    await page.getByText("Design", { exact: true }).click()
    const fontFamily = page.getByText("Font Family", { exact: true }).locator("..")
    await fontFamily.getByRole("button").click()
    if (deferredFonts) {
      await expect.poll(() => fontsRequested).toBe(true)
      await expect(page.getByText("The quick brown fox jumped over the lazy dog")).toHaveCount(0)
      releaseFonts()
    }
    await expect(page.getByText("The quick brown fox jumped over the lazy dog").first()).toBeVisible()
    await page.getByText("Roboto", { exact: true }).last().click()
    await page.getByRole("button", { name: "Apply", exact: true }).click()

    await expect(fontFamily.getByRole("button")).toContainText("Roboto")
    await expect(fontFamily.getByRole("button").getByText("Roboto", { exact: true })).toHaveCSS('font-family', 'Roboto')
    await expect(page.locator(".form-editor-preview .open-complete-form")).toHaveCSS("--font-family", "Roboto")
    await fontFamily.getByRole("button").click()
    await expect(page.getByText("The quick brown fox jumped over the lazy dog").first()).toBeVisible()
    expect(pageErrors).toEqual([])
  })
}

test("form save errors open the invalid field section and computed variable", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Save Error Form"),
    payloadOverrides: {
      properties: [
        {
          type: "nf-text",
          content: "<h1>Save error form</h1>",
          name: "Title",
          id: "save_error_title",
        },
        buildTextField("contact_name", "Contact name"),
        buildSelectField("problematic-dropdown", "Problematic dropdown", ["Temporary option"]),
      ],
      computed_variables: [{
        id: "cv_order_total",
        name: "Order total",
        formula: "1 + 1",
        result_type: "number",
      }],
    },
  })

  await loginUi(page)
  let saveAttempt = 0
  await page.route("**/open/forms/*", async (route) => {
    if (route.request().method() !== "PUT") {
      await route.continue()
      return
    }

    saveAttempt += 1

    const responseBody = saveAttempt === 1
      ? {
          message: "At least one option is required. (and 1 more error)",
          errors: {
            "properties.2.select.options": ["At least one option is required."],
            properties: ["One or more properties have validation errors."],
          },
        }
      : saveAttempt === 2
        ? {
            message: "The logic actions for Problematic dropdown are not valid. (and 1 more error)",
            errors: {
              "properties.2.logic": ["The logic actions for Problematic dropdown are not valid."],
              properties: ["One or more properties have validation errors."],
            },
          }
        : {
            message: "The formula is required. (and 1 more error)",
            errors: {
              "computed_variables.0.formula": ["The formula is required."],
              computed_variables: ["One or more computed variables have validation errors."],
            },
          }

    await route.fulfill({
      status: 422,
      contentType: "application/json",
      body: JSON.stringify(responseBody),
    })
  })

  await page.goto(`/forms/${form.slug}/edit`)
  await expect(page.locator("#form-editor")).toBeVisible()
  await page.getByTestId("save-form-button").click()

  const errorModal = page.getByTestId("form-save-error-modal")
  await expect(errorModal).toBeVisible()
  await expect(page.getByText("Fix 1 field before saving", { exact: true })).toBeVisible()
  await expect(errorModal).toContainText("Problematic dropdown")
  await expect(errorModal).toContainText("At least one option is required.")
  await expect(errorModal).not.toContainText("One or more properties have validation errors.")
  await expect(errorModal).not.toContainText("and 1 more error")

  await page.getByTestId("edit-form-field-problematic-dropdown").click()

  await expect(errorModal).toBeHidden()
  const fieldSettings = page.getByTestId("form-field-settings")
  await expect(fieldSettings).toBeVisible()
  await expect(fieldSettings).toBeFocused()
  await expect(fieldSettings).toContainText("Select Options")

  await page.getByTestId("save-form-button").click()
  await expect(errorModal).toBeVisible()
  await expect(errorModal).toContainText("The logic actions for Problematic dropdown are not valid.")
  await page.getByTestId("edit-form-field-problematic-dropdown").click()

  await expect(errorModal).toBeHidden()
  await expect(fieldSettings).toContainText("When following condition(s) are true")

  await page.getByTestId("save-form-button").click()
  await expect(errorModal).toBeVisible()
  await expect(page.getByText("Fix 1 variable before saving", { exact: true })).toBeVisible()
  await expect(errorModal).toContainText("Order total")
  await expect(errorModal).toContainText("The formula is required.")
  await page.getByTestId("edit-computed-variable-cv_order_total").click()

  const variableModal = page.getByTestId("computed-variable-modal")
  await expect(variableModal).toBeVisible()
  await expect(variableModal.getByText("Edit Variable", { exact: true })).toBeVisible()
  await expect(variableModal.getByPlaceholder("e.g., Total Price, Dog Age")).toHaveValue("Order total")
})

test("public submissions are accepted and visible in the submissions dashboard", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Submission Form") })
  const { visitorName, visitorEmail } = await submitPublicForm(page, form.slug)

  await loginUi(page)
  await page.goto(`/forms/${form.slug}/show/submissions`)

  await expect(page.getByTestId("form-submissions-page")).toBeVisible()
  await expect(page.getByText(visitorName)).toBeVisible()
  await expect(page.getByText(visitorEmail)).toBeVisible()
})

test("public submission preserves the redirect URL saved by the editor", async ({ page, request }, testInfo) => {
  const destination = "https://destination.example.test/receipt?source=form&copy;=receipt"
  const form = await apiCreateForm(request, {
    title: "Redirect regression fixture",
    payloadOverrides: { redirect_url: destination.replaceAll("&", "&amp;") },
  })
  await page.route(destination, (route) => route.fulfill({
    contentType: "text/html",
    body: "<h1>Test receipt</h1>",
  }))
  let redirectData: { redirect?: boolean, redirect_url?: string } | undefined
  await page.route(`**/forms/${form.slug}/answer`, async (route) => {
    if (route.request().method() !== "POST") {
      return route.continue()
    }

    // Capture the real API response before the browser leaves the form.
    const response = await route.fetch()
    const { redirect, redirect_url } = await response.json()
    redirectData = { redirect, redirect_url }
    await route.fulfill({ response })
  })

  await openPublicForm(page, form.slug)
  await fillFieldInput(page, "default_name", "Synthetic visitor")
  const responsePromise = page.waitForResponse((response) =>
    response.url().endsWith(`/forms/${form.slug}/answer`) && response.request().method() === "POST",
  )
  await page.getByRole("button", { name: "Submit", exact: true }).click()
  const response = await responsePromise

  const token = await apiLogin(request)
  await expect.poll(async () => {
    const submissions = await apiListSubmissions(request, token, form.slug)
    return submissions.data.map((record: { data: Record<string, unknown> }) => record.data.default_name)
  }).toEqual(["Synthetic visitor"])
  await testInfo.attach("submission-and-redirect", {
    contentType: "application/json",
    body: JSON.stringify({ status: response.status(), saved: 1, ...redirectData, page: page.url() }, null, 2),
  })
  expect(response.status()).toBe(200)
  expect(redirectData).toEqual({ redirect: true, redirect_url: destination })
  await expect(page).toHaveURL(destination)
  await expect(page.getByRole("heading", { name: "Test receipt" })).toBeVisible()
})

test("public form URL attribution is stored separately from submitted answers", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Attributed Submission") })
  const visitorName = `Attributed Visitor ${Date.now()}`
  const visitorEmail = uniqueEmail("attributed")

  await gotoPageWithRetry(
    page,
    `/forms/${form.slug}?utm_source=playwright&utm_campaign=e2e&gclid=browser-click&email=must-not-track`,
    async () => {
      await expect(page.getByTestId("public-form-page")).toBeVisible()
    },
  )
  await fillFieldInput(page, "default_name", visitorName)
  await fillFieldInput(page, "default_email", visitorEmail)
  await fillFieldInput(page, "default_message", "Attribution browser test")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)

  const token = await apiLogin(request)
  const submissionsResponse = await request.get(
    `${API_BASE_URL}/open/forms/${form.slug}/submissions`,
    {
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${token}`,
      },
    },
  )

  expect(submissionsResponse.ok()).toBeTruthy()
  const submissions = await submissionsResponse.json()
  const submission = submissions.data.find((record: {
    data: Record<string, unknown>,
  }) => record.data.default_name === visitorName)

  expect(submission).toBeTruthy()
  expect(submission.data).not.toHaveProperty("tracking_parameters")
  expect(submission.meta).toEqual({
    attribution: {
      utm_source: "playwright",
      utm_campaign: "e2e",
      gclid: "browser-click",
    },
  })

  await loginUi(page)
  await page.goto(`/forms/${form.slug}/show/submissions`)
  await expect(page.getByTestId("form-submissions-page")).toBeVisible()
  await page.getByRole("button", { name: "Columns", exact: true }).click()

  const columnsDialog = page.getByRole("dialog", { name: "Columns" })
  await expect(columnsDialog.getByText("utm_source", { exact: true })).toHaveCount(0)
  await columnsDialog.getByRole("button", { name: /Attribution & tracking/ }).click()
  await expect(columnsDialog.getByText("utm_source", { exact: true })).toBeVisible()
  await columnsDialog.getByRole("button", { name: "Show detected", exact: true }).click()

  const attributedRow = page.getByRole("row").filter({ hasText: visitorName })
  await expect(attributedRow).toContainText("playwright")
  await expect(attributedRow).toContainText("e2e")
  await expect(attributedRow).toContainText("browser-click")

  await columnsDialog.getByRole("button", { name: "Hide URL parameters", exact: true }).click()
  await expect(page.getByRole("columnheader", { name: "utm_source", exact: true })).toHaveCount(0)
  await expect(page.getByRole("columnheader", { name: "utm_campaign", exact: true })).toHaveCount(0)
  await expect(page.getByRole("columnheader", { name: "gclid", exact: true })).toHaveCount(0)
})

test("SDK parent attribution is captured before an embedded auto-submit", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("SDK Auto Submit Attribution"),
    payloadOverrides: {
      properties: [
        {
          type: "nf-text",
          content: "<h1>SDK auto-submit attribution</h1>",
          name: "Title",
          id: "default_title",
        },
        buildTextField("sdk_auto_name", "Name"),
      ],
    },
  })
  const token = await apiLogin(request)
  const iframeUrl = `/forms/${form.slug}?auto_submit=true&sdk_auto_name=Auto%20SDK`

  await page.goto("/?utm_source=sdk-parent&utm_campaign=auto-submit")
  await page.setContent(`
    <!doctype html>
    <html>
      <body>
        <iframe id="${form.slug}" src="${iframeUrl}"></iframe>
        <script>
          setTimeout(() => {
            const sdk = document.createElement('script')
            sdk.src = '/widgets/opnform-sdk.js'
            sdk.onload = () => window.opnform.init({ autoResize: false, preventRedirect: true })
            document.body.appendChild(sdk)
          }, 750)
        </script>
      </body>
    </html>
  `)

  let submission: { meta?: { attribution?: Record<string, string> } } | undefined
  await expect.poll(async () => {
    const submissions = await apiListSubmissions(request, token, form.slug)
    submission = submissions.data.find((record: { data: Record<string, unknown> }) => (
      record.data.sdk_auto_name === "Auto SDK"
    ))
    return submission
  }, { timeout: 20_000 }).toBeTruthy()

  expect(submission?.meta?.attribution).toEqual({
    utm_source: "sdk-parent",
    utm_campaign: "auto-submit",
  })
})

test("popup embed falls back to valid parent attribution when its form URL value is empty", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Popup Attribution") })
  const formUrl = `/forms/${form.slug}?utm_source=`
  const widgetData = JSON.stringify({ formurl: formUrl }).replaceAll('"', '&quot;')

  await page.goto("/?utm_source=popup-parent&utm_campaign=popup-test")
  await page.setContent(`
    <!doctype html>
    <html>
      <body>
        <script data-nf="${widgetData}" src="/widgets/embed.js"></script>
      </body>
    </html>
  `)
  await page.locator(".nf-emoji").click()

  const popupUrl = new URL(await page.locator(".nf-popup iframe").getAttribute("src") || "", page.url())
  expect(popupUrl.searchParams.get("utm_source")).toBe("popup-parent")
  expect(popupUrl.searchParams.get("utm_campaign")).toBe("popup-test")
})

test("classic public form submits successfully with mixed field components", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Mixed Components"),
    payloadOverrides: {
      properties: [
        {
          type: "nf-text",
          content: "<h1>Mixed components</h1><p>Fill every field.</p>",
          name: "Title",
          id: crypto.randomUUID(),
        },
        buildTextField("full_name", "Full name", { required: true }),
        buildEmailField("contact_email", "Contact email", { required: true }),
        buildCheckboxField("accept_terms", "Accept terms", { required: true }),
        buildSelectField("plan", "Plan", ["Starter", "Growth", "Enterprise"], { required: true }),
        buildMultiSelectField("channels", "Preferred channels", ["Email", "Phone", "Slack"], { required: true }),
      ],
    },
  })

  await openPublicForm(page, form.slug)
  await fillFieldInput(page, "full_name", "Ada Lovelace")
  await fillFieldInput(page, "contact_email", uniqueEmail("mixed"))
  await checkFieldCheckbox(page, "accept_terms")
  await selectFlatOption(page, "plan", "Growth", "radio")
  await selectFlatOption(page, "channels", "Email", "checkbox")
  await selectFlatOption(page, "channels", "Slack", "checkbox")
  await page.getByRole("button", { name: /submit/i }).click()

  await expectSubmissionSuccess(page)
})

for (const reducedMotion of ["no-preference", "reduce"] as const) {
  test(`classic multi-page public form navigates across pages and submits (motion: ${reducedMotion})`, async ({ page, request }) => {
    await page.emulateMedia({ reducedMotion })
    await page.addInitScript(() => {
      const events: string[] = []
      Object.assign(window, { classicPageFadeEvents: events })
      for (const type of ["animationstart", "animationend"]) {
        document.addEventListener(type, (event) => {
          if ((event as AnimationEvent).animationName.startsWith("classic-page-enter")) events.push(type)
        })
      }
    })

    const form = await apiCreateForm(request, {
      title: uniqueTitle("Multi Page"),
      payloadOverrides: {
        re_fillable: true,
        properties: [
          buildTextField("first_name", "First name", { required: true }),
          ...Array.from({ length: 12 }, (_, index) => buildTextField(`optional_${index}`, `Optional field ${index + 1}`)),
          buildPageBreak("page_break_1", "Continue", "Back"),
          buildTextField("company_name", "Company name", { required: true }),
          buildPageBreak("page_break_2", "Next step", "Previous step"),
          buildEmailField("work_email", "Work email", { required: true }),
        ],
      },
    })

    await openPublicForm(page, form.slug)
    await expect(page.getByLabel("First name")).toBeVisible()
    const fields = page.locator(".form-group > .grid")
    await expect(fields).toHaveCSS("animation-name", "none")
    const fades = await page.evaluateHandle(() => (window as Window & { classicPageFadeEvents: string[] }).classicPageFadeEvents)
    const expectFades = (events: string[]) => expect.poll(() => fades.jsonValue()).toEqual(events)
    await expectFades([])
    const continueButton = page.getByRole("button", { name: "Continue", exact: true })
    await continueButton.scrollIntoViewIfNeeded()
    await expect(page.getByLabel("First name")).not.toBeInViewport()
    await continueButton.click()
    await expect(
      getOpenFormField(page, "first_name").getByText("This field is required.", { exact: true }),
    ).toBeInViewport()
    await expect(fields).toHaveCSS("animation-name", "none")
    await expectFades([])

    await fillFieldInput(page, "first_name", "Grace")
    await continueButton.click()

    await expect(page.getByLabel("Company name")).toBeVisible()
    await expect(page.getByLabel("First name")).toHaveCount(0)
    const animated = reducedMotion === "no-preference"
    const finishedFade = ["animationstart", "animationend"]
    const expectedFades = animated ? [...finishedFade] : []
    await expectFades(expectedFades)

    await fillFieldInput(page, "company_name", "Analytical Engines Inc")
    await page.getByRole("button", { name: "Back", exact: true }).click()
    await expect(page.getByLabel("First name")).toHaveValue("Grace")
    await expect(page.getByLabel("Company name")).toHaveCount(0)
    if (animated) expectedFades.push(...finishedFade)
    await expectFades(expectedFades)

    if (animated) {
      // Reverse direction as soon as the next page starts fading in.
      await page.evaluate(() => {
        const goBack = (event: AnimationEvent) => {
          if (!event.animationName.startsWith("classic-page-enter")) return
          document.removeEventListener("animationstart", goBack)
          Array.from(document.querySelectorAll("button")).find((button) => button.textContent?.trim() === "Back")?.click()
        }
        document.addEventListener("animationstart", goBack)
      })
      await continueButton.click()
      expectedFades.push("animationstart", ...finishedFade)
      await expectFades(expectedFades)
      await expect(page.getByLabel("First name")).toHaveValue("Grace")
      await expect(page.getByLabel("Company name")).toHaveCount(0)
    }

    await continueButton.click()
    await expect(page.getByLabel("Company name")).toHaveValue("Analytical Engines Inc")
    if (animated) expectedFades.push(...finishedFade)
    await expectFades(expectedFades)
    await page.getByRole("button", { name: "Next step", exact: true }).click()

    await expect(page.getByLabel("Work email")).toBeVisible()
    await fillFieldInput(page, "work_email", uniqueEmail("multipage"))
    if (animated) expectedFades.push(...finishedFade)
    await expectFades(expectedFades)
    if (!animated) {
      await expect(fields).toHaveCSS("animation-name", "none")
      await page.emulateMedia({ reducedMotion: "no-preference" })
      await expect(fields).toHaveCSS("animation-name", "none")
    }
    await page.getByRole("button", { name: /submit/i }).click()

    await expectSubmissionSuccess(page)
    await expect(fields).toHaveCount(0)
    await page.getByRole("button", { name: "Fill Again", exact: true }).click()
    await expect(page.getByLabel("First name")).toHaveValue("")
    await expect(fields).toHaveCSS("animation-name", "none")
    // Give the browser a frame to start any unexpected animation on the reset page.
    await page.evaluate(() => new Promise<void>((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve()))))
    await expectFades(expectedFades)
  })
}

test("public form surfaces required and invalid email validation errors", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Validation"),
    payloadOverrides: {
      properties: [
        buildTextField("required_name", "Required name", { required: true }),
        buildEmailField("required_email", "Required email", { required: true }),
      ],
    },
  })

  await openPublicForm(page, form.slug)
  await page.getByRole("button", { name: /submit/i }).click()
  await expectFieldError(page, "required_name", "The Required name field is required.")
  await expectFieldError(page, "required_email", "The Required email field is required.")

  await fillFieldInput(page, "required_name", "Validation User")
  await fillFieldInput(page, "required_email", "not-an-email")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectFieldError(page, "required_email", /valid email address/i)
})

for (const toggle of [false, true]) {
  for (const prefill of ["", "true", "false"]) {
    const checked = prefill === "true"
    test(`public form initial visibility with ${toggle ? "toggle" : "checkbox"} and ${prefill || "empty"} prefill`, async ({ page, request, browser }) => {
      const form = await apiCreateForm(request, {
        title: uniqueTitle("Initial Visibility"),
        payloadOverrides: {
          auto_save: false,
          properties: [
            buildCheckboxField("include_files", "Include files", { use_toggle_switch: toggle }),
            {
              id: "attachments",
              name: "Attach files (optional)",
              type: "files",
              hidden: false,
              required: false,
              logic: {
                conditions: {
                  identifier: "include_files",
                  value: {
                    operator: "is_not_checked",
                    property_meta: { id: "include_files", type: "checkbox" },
                  },
                },
                actions: ["hide-block"],
              },
            },
            buildTextField("internal", "Internal field", { hidden: true }),
          ],
        },
      })
      const path = `/forms/${form.slug}${prefill ? `?include_files=${prefill}` : ""}`
      const response = await request.get(path)
      expect(response.ok()).toBeTruthy()
      const html = await response.text()
      expect(html.includes('data-testid="open-form-field-attachments"')).toBe(checked)
      expect(html).not.toContain('data-testid="open-form-field-internal"')

      // Inspect the actual first paint without allowing hydration to hide a wrong SSR field.
      const context = await browser.newContext({ javaScriptEnabled: false })
      try {
        const firstRender = await context.newPage()
        await firstRender.goto(new URL(path, response.url()).href)
        await expect(firstRender.getByLabel("Include files", { exact: true })).toBeVisible()
        await expect(getOpenFormField(firstRender, "attachments")).toHaveCount(checked ? 1 : 0)
        await expect(getOpenFormField(firstRender, "internal")).toHaveCount(0)
      } finally {
        await context.close()
      }

      await openPublicForm(page, `${form.slug}${prefill ? `?include_files=${prefill}` : ""}`)
      await page.waitForLoadState("networkidle")
      const control = page.getByRole(toggle ? "switch" : "checkbox", { name: "Include files", exact: true })
      await expect(control).toBeChecked({ checked })
      await expect(getOpenFormField(page, "attachments")).toHaveCount(checked ? 1 : 0)
      await control.click()
      await expect(getOpenFormField(page, "attachments")).toHaveCount(checked ? 0 : 1)
      await control.click()
      await expect(getOpenFormField(page, "attachments")).toHaveCount(checked ? 1 : 0)
      await expect(getOpenFormField(page, "internal")).toHaveCount(0)
    })
  }
}

for (const toggle of [false, true]) {
  test(`initialized ${toggle ? "toggle" : "checkbox"} preserves required validation and submitted answers`, async ({ page, request }) => {
    const form = await apiCreateForm(request, {
      payloadOverrides: {
        auto_save: false,
        properties: [
          buildCheckboxField("consent", "Consent", { required: true, use_toggle_switch: toggle }),
          buildCheckboxField("optional", "Optional checkbox"),
          buildCheckboxField("internal", "Internal checkbox", { hidden: true, required: true }),
          buildTextField("details", "Details", {
            required: true,
            logic: {
              conditions: { identifier: "consent", value: {
                operator: "is_not_checked", property_meta: { id: "consent", type: "checkbox" },
              } },
              actions: ["hide-block"],
            },
          }),
        ],
      },
    })
    await openPublicForm(page, form.slug)
    await page.waitForLoadState("networkidle")
    await expect(getOpenFormField(page, "details")).toHaveCount(0)
    await page.getByRole("button", { name: /submit/i }).click()
    await expectFieldError(page, "consent", /Consent.*accepted/)

    const control = page.getByRole(toggle ? "switch" : "checkbox", { name: "Consent", exact: true })
    await control.focus()
    await control.press("Space")
    await expect(control).toBeChecked()
    await expect(getOpenFormField(page, "details")).toBeVisible()
    await page.getByRole("button", { name: /submit/i }).click()
    await expectFieldError(page, "details", /Details.*required/)
    await fillFieldInput(page, "details", "Preserved answer")
    await page.getByRole("button", { name: /submit/i }).click()
    await expectSubmissionSuccess(page)

    const submissions = await apiListSubmissions(request, await apiLogin(request), form.slug)
    expect(submissions.data).toHaveLength(1)
    expect(submissions.data[0].data).toMatchObject({ consent: true, optional: false, details: "Preserved answer" })
  })
}

for (const checked of [false, true]) {
  test(`checkbox initialization preserves ${checked ? "a checked" : "an unchecked"} draft, autosave and other answers`, async ({ page, request }, testInfo) => {
    const form = await apiCreateForm(request, {
      payloadOverrides: {
        auto_save: true,
        properties: [
          buildCheckboxField("include_files", "Include files", { prefill: !checked }),
          buildTextField("feedback", "Feedback", { prefill: "Configured answer" }),
          buildTextField("details", "Details", {
            logic: { conditions: { identifier: "include_files", value: {
              operator: "is_not_checked", property_meta: { id: "include_files", type: "checkbox" },
            } }, actions: ["hide-block"] },
          }),
        ],
      },
    })
    const definition = await request.get(`${API_BASE_URL}/forms/${form.slug}`)
    const publicForm = await definition.json()
    const url = new URL(`/forms/${form.slug}`, testInfo.project.use.baseURL as string).href
    const key = `${publicForm.form_pending_submission_key}-${hash(url)}`
    await page.addInitScript(({ key, checked }) => {
      if (localStorage.getItem(key) === null) {
        localStorage.setItem(key, JSON.stringify({ include_files: checked, feedback: "Saved answer" }))
      }
    }, { key, checked })
    await openPublicForm(page, form.slug)
    await page.waitForLoadState("networkidle")
    const control = page.getByRole("checkbox", { name: "Include files", exact: true })
    await expect(control).toBeChecked({ checked })
    await expect(page.getByLabel("Feedback", { exact: true })).toHaveValue("Saved answer")
    await expect(getOpenFormField(page, "details")).toHaveCount(checked ? 1 : 0)
    await fillFieldInput(page, "feedback", "Updated answer")
    await control.click()
    await expect.poll(async () => page.evaluate((key) => JSON.parse(localStorage.getItem(key) || "{}"), key))
      .toMatchObject({ include_files: !checked, feedback: "Updated answer" })
    await page.reload()
    await page.waitForLoadState("networkidle")
    await expect(control).toBeChecked({ checked: !checked })
    await expect(page.getByLabel("Feedback", { exact: true })).toHaveValue("Updated answer")
    await expect(getOpenFormField(page, "details")).toHaveCount(checked ? 0 : 1)
    await page.getByRole("button", { name: /submit/i }).click()
    await expectSubmissionSuccess(page)
    const submissions = await apiListSubmissions(request, await apiLogin(request), form.slug)
    expect(submissions.data[0].data).toMatchObject({ include_files: !checked, feedback: "Updated answer" })
    await expect.poll(async () => page.evaluate((key) => localStorage.getItem(key), key)).toBeNull()
  })
}

for (const required of [false, true]) {
  test(`focused ${required ? "required Yes" : "optional No"} checkbox stays unanswered and submits the selected value`, async ({ page, request }) => {
    const form = await apiCreateForm(request, {
      presentationStyle: "focused",
      payloadOverrides: {
        auto_save: false,
        settings: { navigation_arrows: true, auto_next: false },
        properties: [buildCheckboxField("choice", "Your choice", { required })],
      },
    })
    await openPublicForm(page, form.slug)
    await page.waitForLoadState("networkidle")
    const yes = page.getByRole("option", { name: /Yes/i })
    const no = page.getByRole("option", { name: /No/i })
    await expect(yes).toHaveAttribute("aria-selected", "false")
    await expect(no).toHaveAttribute("aria-selected", "false")
    if (required) {
      const validation = page.waitForResponse((response) => response.url().endsWith(`/forms/${form.slug}/answer`))
      await page.getByRole("button", { name: /submit/i }).click()
      expect((await validation).status()).toBe(422)
      await expect(yes).toHaveAttribute("aria-selected", "false")
      await expect(no).toHaveAttribute("aria-selected", "false")
    }
    await (required ? yes : no).click()
    await expect(required ? yes : no).toHaveAttribute("aria-selected", "true")
    await page.getByRole("button", { name: /submit/i }).click()
    await expectSubmissionSuccess(page)
    const submissions = await apiListSubmissions(request, await apiLogin(request), form.slug)
    expect(submissions.data[0].data.choice).toBe(required)
  })
}

test("checkbox initialization preserves answers when editing a stored submission", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    payloadOverrides: {
      auto_save: false,
      editable_submissions: true,
      properties: [
        buildCheckboxField("choice", "Your choice"),
        buildTextField("feedback", "Feedback", { required: true }),
      ],
    },
  })
  await openPublicForm(page, form.slug)
  await page.waitForLoadState("networkidle")
  await fillFieldInput(page, "feedback", "Original answer")
  const submitted = page.waitForResponse((response) => response.url().endsWith(`/forms/${form.slug}/answer`))
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)
  const { submission_id: submissionId } = await (await submitted).json()
  expect(submissionId).toBeTruthy()

  await openPublicForm(page, `${form.slug}?submission_id=${submissionId}`)
  await page.waitForLoadState("networkidle")
  await expect(page.getByRole("checkbox", { name: "Your choice", exact: true })).not.toBeChecked()
  await expect(page.getByLabel("Feedback", { exact: true })).toHaveValue("Original answer")
  await page.getByRole("checkbox", { name: "Your choice", exact: true }).check()
  await fillFieldInput(page, "feedback", "Edited answer")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)
  const submissions = await apiListSubmissions(request, await apiLogin(request), form.slug)
  expect(submissions.data).toHaveLength(1)
  expect(submissions.data[0].data).toMatchObject({ choice: true, feedback: "Edited answer" })
})

test("public form logic reveals and requires follow-up details conditionally", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Conditional Logic"),
    payloadOverrides: {
      properties: [
        buildMultiSelectField("support_need", "Support need", ["General question", "Need follow-up"], { required: true }),
        buildSelectField("follow_up_details", "Follow-up details", ["Call me", "Email me"], {
          hidden: true,
          required: false,
          logic: {
            conditions: {
              operatorIdentifier: "and",
              children: [
                {
                  identifier: "support_need",
                  value: {
                    operator: "contains",
                    property_meta: {
                      id: "support_need",
                      type: "multi_select",
                    },
                    value: "Need follow-up",
                  },
                },
              ],
            },
            actions: ["require-answer", "show-block"],
          },
        }),
      ],
    },
  })

  await openPublicForm(page, form.slug)
  await expect(page.getByLabel("Follow-up details")).toHaveCount(0)
  await selectFlatOption(page, "support_need", "Need follow-up", "checkbox")
  await expect(page.getByLabel("Follow-up details")).toBeVisible()

  await page.getByRole("button", { name: /submit/i }).click()
  await expectFieldError(page, "follow_up_details", "The Follow-up details field is required.")

  await selectFlatOption(page, "follow_up_details", "Call me", "radio")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)
})

test("public multi-select form enforces minimum selection before allowing submission", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Multi Select Validation"),
    payloadOverrides: {
      properties: [
        buildMultiSelectField("team_tools", "Team tools", ["Notion", "Slack", "Linear", "Figma"], {
          required: true,
          min_selection: 2,
        }),
      ],
    },
  })

  await openPublicForm(page, form.slug)
  await selectFlatOption(page, "team_tools", "Notion", "checkbox")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectFieldError(page, "team_tools", "Please select at least 2 options")

  await selectFlatOption(page, "team_tools", "Slack", "checkbox")
  await page.getByRole("button", { name: /submit/i }).click()
  await expectSubmissionSuccess(page)
})

test("focused password-protected form moves focus to the first question after unlock", async ({ page, request }) => {
  const password = "focused-test-password"
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Focused Password Focus"),
    presentationStyle: "focused",
    payloadOverrides: {
      password,
      auto_focus: false,
      properties: [buildTextField("focused_name", "Your name", { required: true })],
    },
  })

  await openPublicForm(page, form.slug)
  await page.locator('input[name="password"]').fill(password)
  await page.getByRole("button", { name: "Submit", exact: true }).click()

  await expect(page.getByRole("group", { name: "Step 1 of 1" })).toBeFocused()
})

test("focused public form accepts a complete stepped response flow", async ({ page, request }) => {
  const form = await apiCreateForm(request, {
    title: uniqueTitle("Focused Response"),
    presentationStyle: "focused",
    payloadOverrides: {
      properties: [
        buildTextField("focused_name", "Your name", { required: true }),
        buildEmailField("focused_email", "Your email", { required: true }),
        {
          id: "focused_goal",
          name: "Primary goal",
          type: "select",
          hidden: false,
          required: true,
          allow_creation: false,
          select: {
            options: buildOptionList(["Lead generation", "Feedback"]),
          },
        },
      ],
    },
  })

  await openPublicForm(page, form.slug)
  await fillLabeledInput(page, "Your name", "Focused User")
  const next = page.getByRole("button", { name: /next/i })
  // The outgoing step stays in the DOM until its slide animation completes.
  await expect(next).toHaveCount(1)
  await next.click()
  await fillLabeledInput(page, "Your email", uniqueEmail("focused"))
  await expect(next).toHaveCount(1)
  await next.click()
  const choices = page.getByRole("listbox", { name: "Primary goal" })
  const firstOption = choices.getByRole("option", { name: /Lead generation/i })
  await expect(choices).toBeVisible()
  await choices.focus()
  await page.keyboard.press("ArrowDown")
  await expect(firstOption).toBeFocused()
  await expect(firstOption).toHaveCSS("outline-style", "solid")
  await expect(firstOption).toHaveCSS("outline-width", "2px")
  await page.keyboard.press("Enter")

  await expectSubmissionSuccess(page)
})

for (const shared of [false, true]) {
  test('iframe answer sharing is opt in: ' + shared, async ({ page, request }) => {
    const form = await apiCreateForm(request, { payloadOverrides: { share_submission_data_with_parent: shared } })
    const base = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:3100'
    const html = '<script>window.received=[];addEventListener("message",e=>{if(e.data?.type==="form-submitted")window.received.push(e.data)})</script><iframe src="' + base + '/forms/' + form.slug + '"></iframe>'
    const host = createServer((_req, res) => { res.setHeader('Content-Type', 'text/html'); res.end(html) })
    await new Promise(resolve => host.listen(0, '127.0.0.1', resolve))
    try {
      const address = host.address()
      if (!address || typeof address === 'string') throw new Error('Missing iframe host address')
      await page.goto('http://127.0.0.1:' + address.port)
      const frame = page.frameLocator('iframe')
      await expect(frame.getByTestId('public-form-page')).toBeVisible()
      await page.waitForLoadState('networkidle')
      for (const [field, value] of [['default_name', 'Private QA answer'], ['default_email', 'visitor@example.test']]) {
        const input = frame.getByTestId('open-form-field-' + field).locator('input').first()
        await input.click()
        await input.fill('')
        await input.pressSequentially(value)
        await input.blur()
      }
      const response = page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('/' + form.slug + '/answer'))
      await frame.getByRole('button', { name: /submit/i }).click()
      expect((await response).ok()).toBeTruthy()
      await expect.poll(() => page.evaluate<number>('window.received.length')).toBe(1)
      const payload = await page.evaluate<{ submission_data?: unknown }>('window.received[0]')
      if (shared) expect(JSON.stringify(payload.submission_data)).toContain('Private QA answer')
      else {
        expect(payload).not.toHaveProperty('submission_data')
        expect(payload).not.toHaveProperty('meta')
      }
    } finally {
      await new Promise(resolve => host.close(resolve))
    }
  })
}

test("an integration failure link opens the matching history after sign-in", async ({ page, request }) => {
  const form = await apiCreateForm(request, { title: uniqueTitle("Integration History Link") })
  const token = await apiLogin(request)
  async function createWebhook(name: string) {
    const response = await request.post(`${API_BASE_URL}/open/forms/${form.id}/integrations`, {
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      data: { status: "active", integration_id: "webhook", data: { webhook_url: `https://example.com/${name}` } },
    })
    expect(response.ok()).toBeTruthy()
    return (await response.json()).form_integration.id
  }
  await createWebhook("other")
  const integrationId = await createWebhook("target")
  const historyRequests: string[] = []
  await page.route(`**/open/forms/${form.id}/integrations/*/events`, route => {
    historyRequests.push(new URL(route.request().url()).pathname)
    return route.fulfill({ json: [{ id: 1, date: "2026-12-09 08:30", status: "Error", data: { submission_id: 321 } }] })
  })

  const integrationsPath = `/forms/${form.slug}/show/integrations`
  await gotoPageWithRetry(page, `${integrationsPath}?integration_events=${integrationId}`, async () => {
    await expect(page).toHaveURL(/\/login$/)
    await expect(page.getByTestId("login-page")).toBeVisible()
  })
  await page.locator('input[name="email"]').fill(seededUser.email)
  await page.locator('input[name="password"]').fill(seededUser.password)
  await page.getByRole("button", { name: /log in to continue/i }).click()
  await expect(page).toHaveURL(url => url.searchParams.get("integration_events") === String(integrationId), { timeout: 20_000 })
  const history = page.getByRole("dialog", { name: "Integration events", exact: true })
  await expect(history.getByText("#321")).toBeVisible()
  expect(historyRequests).toEqual([`/open/forms/${form.id}/integrations/${integrationId}/events`])

  await history.getByRole("button", { name: "Close", exact: true }).last().click()
  await expect(history).not.toBeVisible()
  await expect(page).toHaveURL(url => url.pathname === integrationsPath && !url.search)
})

test("integration history uses the form workspace even with a different read-only workspace selected", async ({ page, request, baseURL }) => {
  const readonlyForm = await apiCreateForm(request, { title: uniqueTitle("Read-only form") })
  const adminToken = await apiLogin(request)
  const readonlyWorkspace = await apiWorkspaceId(request, adminToken)
  const email = uniqueEmail("integration-history-owner")
  const registration = await request.post(`${API_BASE_URL}/register`, {
    headers: { Accept: "application/json" },
    data: {
      name: "Integration History Tester",
      email,
      password: seededUser.password,
      password_confirmation: seededUser.password,
      hear_about_us: "e2e",
      agree_terms: true,
    },
  })
  expect(registration.ok()).toBeTruthy()
  const { token } = await registration.json()
  const workspaceId = await apiWorkspaceId(request, token)
  const headers = { Accept: "application/json", Authorization: `Bearer ${token}` }
  const membership = await request.post(`${API_BASE_URL}/open/workspaces/${readonlyWorkspace}/users/add`, {
    headers: { Accept: "application/json", Authorization: `Bearer ${adminToken}` },
    data: { email, role: "readonly" },
  })
  expect(membership.ok()).toBeTruthy()
  const createdForm = await request.post(`${API_BASE_URL}/open/forms`, {
    headers,
    data: buildFormPayload(workspaceId, uniqueTitle("Integration History Other Workspace"), "classic"),
  })
  expect(createdForm.ok()).toBeTruthy()
  const { form } = await createdForm.json()
  const integration = await request.post(`${API_BASE_URL}/open/forms/${form.id}/integrations`, {
    headers,
    data: { status: "active", integration_id: "webhook", data: { webhook_url: "https://example.com/other-workspace" } },
  })
  expect(integration.ok()).toBeTruthy()
  const integrationId = (await integration.json()).form_integration.id
  await page.context().addCookies([
    { name: "opnform_token", value: token, url: baseURL! },
    { name: "currentWorkspace", value: String(readonlyWorkspace), url: baseURL! },
  ])
  await page.goto(`/forms/${form.slug}/show/submissions`)
  await expect(page.getByRole("heading", { name: form.title, exact: true })).toBeVisible()
  await expect(page.getByRole("link", { name: "Edit form", exact: true })).toHaveCount(0)
  await expect(page.getByRole("link", { name: "PDF Templates", exact: true })).toHaveCount(0)

  await page.goto(`/forms/${form.slug}/show/integrations?integration_events=${integrationId}`)
  const history = page.getByRole("dialog", { name: "Integration events", exact: true })
  await expect(history.getByText("No integration events yet.")).toBeVisible()
  await expect.poll(async () => (await page.context().cookies()).find(cookie => cookie.name === "currentWorkspace")?.value)
    .toBe(String(workspaceId))
  await history.getByRole("button", { name: "Close", exact: true }).last().click()
  await expect(page.getByRole("link", { name: "Edit form", exact: true })).toBeVisible()
  await expect(page.getByRole("link", { name: "PDF Templates", exact: true })).toBeVisible()
  await page.getByRole("button", { name: /Slack Notification/ }).click()
  const integrationTitle = form.plan_tier === "free" ? "Upgrade to use this integration" : "Slack Notification"
  await expect(page.getByRole("heading", { name: integrationTitle, exact: true })).toBeVisible()

  await page.context().addCookies([{ name: "currentWorkspace", value: String(workspaceId), url: baseURL! }])
  await page.goto(`/forms/${readonlyForm.slug}/show/integrations?integration_events=${integrationId}`)
  await expect(page.getByText("You need permission to manage integrations for this form.")).toBeVisible()
  await expect(page.getByRole("link", { name: "Edit form", exact: true })).toHaveCount(0)
  await expect(page.getByRole("link", { name: "PDF Templates", exact: true })).toHaveCount(0)
  await expect(page.getByRole("dialog", { name: "Integration events", exact: true })).toHaveCount(0)
})

for (const viewport of [{ name: "desktop", width: 1280 }, { name: "mobile", width: 390 }]) {
  test(`integration retry confirms its submission and refreshes the outcome on ${viewport.name}`, async ({ page, request }) => {
    await page.setViewportSize({ width: viewport.width, height: 844 })
    const form = await apiCreateForm(request, { title: uniqueTitle("Integration Retry") })
    const token = await apiLogin(request)
    const created = await request.post(`${API_BASE_URL}/open/forms/${form.id}/integrations`, {
      headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
      data: { status: "active", integration_id: "webhook", data: { webhook_url: "https://example.com/retry-test" } },
    })
    expect(created.ok()).toBeTruthy()
    const integrationId = (await created.json()).form_integration.id
    const eventsPath = `**/open/forms/${form.id}/integrations/${integrationId}/events`
    const failure = { id: 9001, date: "2026-10-03 14:00", status: "Error", data: { submission_id: 123 }, can_retry: true }
    const reason = "A more recent attempt exists for this submission."
    let retryCount = 0
    await page.route(eventsPath, route => route.fulfill({ json: retryCount
      ? [{ ...failure, can_retry: false, retry_unavailable_reason: reason }, { ...failure, id: 9002, status: "Skipped", can_retry: false }]
      : [failure] }))
    await page.route(`${eventsPath}/9001/retry`, route => {
      expect(route.request().method()).toBe("POST")
      retryCount++
      return route.fulfill({ json: { type: "warning", message: "No request was sent because the integration conditions were not met." } })
    })

    await loginUi(page)
    await page.goto(`/forms/${form.slug}/show/integrations`)
    const card = page.getByText("Webhook Notification", { exact: true }).locator("..").locator("..")
    await card.locator('button[aria-haspopup="menu"]').click()
    await page.getByRole("menuitem", { name: "Past Events" }).click()
    const history = page.getByRole("dialog", { name: "Integration events", exact: true })
    const retryButton = history.getByRole("button", { name: "Retry event 9001 for submission 123" })
    await expect(retryButton).toBeVisible()
    if (viewport.name === "mobile") {
      const table = history.getByLabel("Integration event history")
      expect(await table.evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true)
    }

    await retryButton.click()
    const confirmation = page.getByRole("dialog", { name: "Retry submission #123?", exact: true })
    await expect(confirmation).toContainText("Retry submission #123?")
    await expect(confirmation).toContainText("latest saved answers")
    await expect(confirmation).toContainText("may create duplicates")
    await confirmation.getByRole("button", { name: "Cancel", exact: true }).click()
    await expect(confirmation).not.toBeVisible()
    expect(retryCount).toBe(0)

    await retryButton.click()
    await confirmation.getByRole("button", { name: "Retry integration", exact: true }).click()
    await expect(history.getByText("Skipped", { exact: true })).toBeVisible()
    await expect(history.getByText(reason, { exact: true })).toBeVisible()
    await expect(retryButton).toHaveCount(0)
    expect(retryCount).toBe(1)
  })
}

for (const style of ["classic", "focused"] as const) {
  for (const enabled of [true, false]) {
    test(`${style} submission confetti enabled=${enabled}`, async ({ page, request }, testInfo) => {
      const errors: string[] = []
      page.on("pageerror", error => errors.push(error.message))
      const form = await apiCreateForm(request, {
        presentationStyle: style,
        payloadOverrides: {
          confetti_on_submission: enabled,
          properties: [buildTextField("confetti_name", "Your name", { required: true })],
        },
      })
      await openPublicForm(page, form.slug)
      await expect(page.locator("#confetti-canvas")).toHaveCount(0)
      await fillLabeledInput(page, "Your name", "Confetti Visitor")
      await page.getByRole("button", { name: /submit/i }).click()
      await expectSubmissionSuccess(page)

      if (enabled) {
        await expect(page.locator("#confetti-canvas")).toBeVisible()
        // Check real painted particles, not just an empty canvas element.
        await expect.poll(() => page.locator("#confetti-canvas").evaluate((canvas: HTMLCanvasElement) => {
          const pixels = canvas.getContext("2d")!.getImageData(0, 0, canvas.width, canvas.height).data
          return pixels.some((value, index) => index % 4 === 3 && value > 0)
        })).toBe(true)
        await testInfo.attach("confetti-after-submission", { body: await page.screenshot(), contentType: "image/png" })
      } else {
        await expect(page.locator("#confetti-canvas")).toHaveCount(0)
      }
      const token = await apiLogin(request)
      const submissions = await apiListSubmissions(request, token, form.slug)
      expect(JSON.stringify(submissions)).toContain("Confetti Visitor")
      expect(errors).toEqual([])
    })
  }
}
