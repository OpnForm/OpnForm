// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { handleEmbeddedMode } from '../../lib/forms/public-page.js'

describe('handleEmbeddedMode', () => {
  afterEach(() => {
    document.documentElement.classList.remove('form-embedded')
    vi.unstubAllGlobals()
  })

  it('marks the page as embedded in a frame, so it can be shorter than the frame', () => {
    vi.stubGlobal('useIsIframe', () => true)

    handleEmbeddedMode()

    expect(document.documentElement.classList.contains('form-embedded')).toBe(true)
  })

  it('leaves a page opened on its own full height', () => {
    vi.stubGlobal('useIsIframe', () => false)

    handleEmbeddedMode()

    expect(document.documentElement.classList.contains('form-embedded')).toBe(false)
  })
})
