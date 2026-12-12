// vForm serializes string keys as answers. Keep signed previews on this form
// instance only, outside drafts, validation requests and submission payloads.
export const submissionFilePreviews = Symbol('submissionFilePreviews')

// Keep the durable name even if a configured storage host cannot be previewed.
export function isSubmissionFile(file) {
  return typeof file?.file_name === 'string' && !!file.file_name && !/[\\/\0]/.test(file.file_name)
    && typeof file.file_url === 'string' && !!file.file_url
}

// Partial submissions can contain arbitrary objects. Only preview files via
// our submission endpoint. The server verifies the signature and expiry.
export function useSubmissionFileFilter() {
  const origin = useRequestURL().origin
  const { apiBase, appUrl } = useRuntimeConfig().public
  return (file) => {
    if (!isSubmissionFile(file)) return false
    try {
      const url = new URL(file.file_url, origin)
      return [origin, apiBase, appUrl].some(base => base && new URL(base, origin).origin === url.origin)
        && /^https?:$/.test(url.protocol) && !url.username && !url.password
        && /\/forms\/[^/]+\/submissions\/file\/[^/]+$/.test(url.pathname)
        && !!url.searchParams.get('signature') && !!url.searchParams.get('expires')
    } catch {
      return false
    }
  }
}
