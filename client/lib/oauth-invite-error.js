export function getOAuthInviteErrorMessage(error) {
  const details = error?.data ?? error?.response?._data
  if (['invite_invalid', 'invite_expired'].includes(details?.error) && typeof details.message === 'string') {
    return details.message
  }
}
