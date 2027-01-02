import { describe, expect, it } from 'vitest'
import { createFormModeStrategy, FormMode } from '~/lib/forms/FormModeStrategy.js'

describe('captcha by form mode', () => {
  it('is shown to respondents and in previews of the form', () => {
    for (const mode of [FormMode.LIVE, FormMode.PREVIEW, FormMode.TEST]) {
      expect(createFormModeStrategy(mode).display.showCaptcha).toBe(true)
    }
  })

  it('is not shown to the form\'s team editing or viewing a submission', () => {
    expect(createFormModeStrategy(FormMode.EDIT).display.showCaptcha).toBe(false)
    expect(createFormModeStrategy(FormMode.READ_ONLY).display.showCaptcha).toBe(false)
  })
})
