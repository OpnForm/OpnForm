import { expect, test, type APIRequestContext, type Page } from "@playwright/test"
import { waitForAnonymousApiBudget } from "./api-budget"

const API_BASE_URL = process.env.PLAYWRIGHT_API_BASE_URL || "http://127.0.0.1:8089"

function condition(field: string, value: string) {
  return {
    operatorIdentifier: "and",
    children: [{ identifier: field, value: { operator: "equals", property_meta: { id: field, type: "select" }, value } }],
  }
}

// A sessions field whose options change with the program chosen
const properties = [
  {
    id: "program", name: "Program", type: "select", hidden: false, without_dropdown: true,
    select: { options: [{ id: "Full season", name: "Full season" }, { id: "Summer", name: "Summer" }] },
  },
  {
    id: "sessions", name: "Sessions", type: "multi_select", hidden: false, required: true, without_dropdown: true,
    allow_creation: true,
    multi_select: {
      options: [
        { id: "Monday", name: "Monday" },
        { id: "Weekend", name: "Weekend", logic: { conditions: condition("program", "Summer"), actions: ["hide-option"] } },
        { id: "Early bird", name: "Early bird", default_state: "closed", closed_note: "Full" },
        { id: "Kids", name: "Kids", default_state: "hidden", logic: { conditions: condition("program", "Summer"), actions: ["show-option"] } },
      ],
    },
    other_option: { logic: { conditions: condition("program", "Summer"), actions: ["close-option"] }, closed_note: "Not in summer" },
  },
]

async function createForm(request: APIRequestContext) {
  const login = await request.post(`${API_BASE_URL}/login`, {
    data: { email: "e2e@example.test", password: "Abcd@1234", remember: false },
    headers: { Accept: "application/json" },
  })
  expect(login.ok()).toBeTruthy()
  const headers = { Accept: "application/json", Authorization: `Bearer ${(await login.json()).token}` }
  const workspaces = await request.get(`${API_BASE_URL}/open/workspaces`, { headers })
  const workspaceId = (await workspaces.json())[0].id

  const response = await request.post(`${API_BASE_URL}/open/forms`, {
    headers,
    data: {
      title: `Option logic ${Date.now()}`,
      visibility: "public",
      workspace_id: workspaceId,
      properties,
      language: "en",
      theme: "default",
      presentation_style: "classic",
      width: "centered",
      size: "md",
      border_radius: "small",
      dark_mode: "light",
      color: "#3B82F6",
      uppercase_labels: false,
      no_branding: false,
      transparent_background: false,
      submitted_text: "Thank you.",
      re_fill_button_text: "Fill Again",
      max_submissions_reached_text: "This form has reached the maximum number of submissions.",
      editable_submissions_button_text: "Edit submission",
      auto_save: false,
      captcha_provider: "recaptcha",
      seo_meta: {},
      settings: {},
      computed_variables: [],
    },
  })
  expect(response.ok(), await response.text()).toBeTruthy()
  return (await response.json()).form as { slug: string }
}

const sessions = (page: Page) => page.locator('[data-testid="option-notice"]')
const choice = (page: Page, name: string) => page.getByRole("checkbox", { name: new RegExp(`^${name}`) })
const programChoice = (page: Page, name: string) => page.getByRole("radio", { name, exact: true })

test.setTimeout(120_000)

test.beforeEach(async ({ request }, testInfo) => {
  await waitForAnonymousApiBudget(request, testInfo)
})

test("options follow their rules, and a choice taken away leaves a notice until the respondent chooses again", async ({ page, request }) => {
  const form = await createForm(request)
  await page.goto(`/forms/${form.slug}`)

  // A closed option is greyed out with its note; a hidden one is not offered
  await expect(choice(page, "Early bird")).toHaveAttribute("aria-disabled", "true")
  await expect(choice(page, "Early bird")).toContainText("Full")
  await expect(choice(page, "Kids")).toHaveCount(0)

  await programChoice(page, "Full season").click()
  await choice(page, "Weekend").click()
  await expect(choice(page, "Weekend")).toHaveAttribute("aria-checked", "true")

  // Summer hides Weekend, which is taken away, and shows Kids
  await programChoice(page, "Summer").click()
  await expect(choice(page, "Weekend")).toHaveCount(0)
  await expect(sessions(page)).toHaveText("“Weekend” is no longer available.")
  await expect(choice(page, "Kids")).toBeVisible()
  await expect(page.getByTestId("flat-select-other")).toHaveAttribute("aria-disabled", "true")
  await expect(page.getByTestId("flat-select-other")).toContainText("Not in summer")

  // Going back to Full season does not bring Weekend back by itself
  await programChoice(page, "Full season").click()
  await expect(choice(page, "Weekend")).toHaveAttribute("aria-checked", "false")
  await expect(sessions(page)).toBeVisible()

  // Choosing again clears the notice
  await choice(page, "Monday").click()
  await expect(sessions(page)).toHaveCount(0)
})

test("a choice a link makes that is not available is taken away without a notice", async ({ page, request }) => {
  const form = await createForm(request)
  await page.goto(`/forms/${form.slug}?program=Full%20season&sessions[]=Kids&sessions[]=Monday`)

  await expect(choice(page, "Monday")).toHaveAttribute("aria-checked", "true")
  await expect(choice(page, "Kids")).toHaveCount(0)
  await expect(sessions(page)).toHaveCount(0)

  // Summer shows Kids, but the link's choice stays taken away
  await programChoice(page, "Summer").click()
  await expect(choice(page, "Kids")).toHaveAttribute("aria-checked", "false")
})
