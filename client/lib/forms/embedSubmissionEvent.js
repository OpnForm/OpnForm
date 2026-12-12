/** Keep answers and attribution private unless the creator explicitly enables sharing. */
export function parentSubmissionPayload(payload, shareAnswers, staticRedirect = false) {
  if (shareAnswers === true) return payload
  const notification = { ...payload }
  delete notification.submission_data
  delete notification.meta
  // The resolved destination may contain interpolated answers.
  if (notification.form?.redirect_target_url && staticRedirect !== true) {
    notification.form = { ...notification.form, redirect_target_url: null }
  }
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
