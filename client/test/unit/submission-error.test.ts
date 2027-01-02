import { describe, expect, it } from 'vitest'
import { submissionErrorMessage } from '../../lib/forms/submission-error.js'

const fallback = 'An error occurred while submitting the form. Please try again.'

// As ofetch rejects: its message names the request
const fetchError = (status: number, data: unknown) => Object.assign(
  new Error(`[POST] "https://forms.example.test/api/forms/test/answer": ${status}`),
  { response: { status }, data },
)

describe('submissionErrorMessage', () => {
  it("shows the server's message when there are too many submissions", () => {
    expect(submissionErrorMessage(fetchError(429, { message: 'Too Many Attempts.' }), fallback))
      .toBe('Too Many Attempts.')
  })

  it('shows the general message when the server gives none', () => {
    expect(submissionErrorMessage(fetchError(502, '<html>Bad Gateway</html>'), fallback)).toBe(fallback)
    expect(submissionErrorMessage(fetchError(500, { message: ' ' }), fallback)).toBe(fallback)
  })

  it('never shows the request itself', () => {
    expect(submissionErrorMessage(fetchError(429, null), fallback)).not.toContain('[POST]')
  })

  it('keeps the message of an error that is not an answer from the server', () => {
    expect(submissionErrorMessage(new Error('Please complete the captcha.'), fallback)).toBe('Please complete the captcha.')
    expect(submissionErrorMessage(undefined, fallback)).toBe(fallback)
  })
})
