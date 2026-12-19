/**
 * The words to show when submitting a form fails for a reason other than its answers (a 422).
 * ofetch's error.message is the request itself ('[POST] "https://…/answer": 429 Too Many
 * Requests'), which means nothing to the person filling in the form: the server's own message
 * is shown instead (Laravel answers a 429 with "Too Many Attempts."), or a general one.
 */
export function submissionErrorMessage (error, fallbackMessage) {
  if (error?.response) {
    const message = typeof error.data?.message === 'string' ? error.data.message.trim() : ''
    return message || fallbackMessage
  }
  return error?.message || fallbackMessage
}
