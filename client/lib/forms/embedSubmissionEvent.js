/** Keep answers and attribution private unless the creator explicitly enables sharing. */
export function parentSubmissionPayload(payload, shareAnswers) {
  if (shareAnswers === true) return payload
  const notification = { ...payload }
  delete notification.submission_data
  delete notification.meta
  return notification
}

export function postSubmissionMessage(target, payload, origin) {
  try {
    target.postMessage(payload, origin)
  } catch (error) {
    // Surface bridge and structured clone errors without rejecting a completed submission.
    if (window.reportError) window.reportError(error)
    else console.error('[OpnForm] Submission notification failed', error)
  }
}
