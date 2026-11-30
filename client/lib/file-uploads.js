import { uploadsApi } from "~/api"

const FORM_FILE_REQUEST_TIMEOUT_MS = 30 * 1000

export async function abortableFileRequest(signal, request) {
  const abortError = new DOMException('File request cancelled', 'AbortError')
  if (signal.aborted) throw abortError

  let onAbort
  const cancelled = new Promise((_, reject) => {
    onAbort = () => reject(abortError)
    signal.addEventListener('abort', onAbort, { once: true })
  })
  try {
    return await Promise.race([cancelled, request(signal)])
  } finally {
    signal.removeEventListener('abort', onAbort)
  }
}

export async function withFormFileRequestTimeout(request) {
  const controller = new AbortController()
  const timer = setTimeout(() => controller.abort(), FORM_FILE_REQUEST_TIMEOUT_MS)
  try {
    return await abortableFileRequest(controller.signal, request)
  } finally {
    clearTimeout(timer)
  }
}

async function storeLocalFile(file, fetchOptions) {
  let formData = new FormData()
  formData.append("file", file)
  const response = await uploadsApi.uploadFile(formData, fetchOptions)
  response.extension = file.name.split(".").pop()
  return response
}

function normalizeSignedStorageHeaders(headers = {}) {
  return Object.entries(headers).reduce((normalizedHeaders, [name, value]) => {
    if (name.toLowerCase() === 'host' || value === null || typeof value === 'undefined') {
      return normalizedHeaders
    }

    normalizedHeaders[name] = Array.isArray(value) ? value.join(', ') : value

    return normalizedHeaders
  }, {})
}

export const storeFile = async (file, options = {}) => {
  const fetchOptions = options.signal ? { signal: options.signal } : undefined
  if (useFeatureFlag('storage.local'))
    return storeLocalFile(file, fetchOptions)

  const response = await uploadsApi.getSignedStorageUrl({
    ...options.data,
    bucket: options.bucket || "",
    content_type: options.contentType || file.type,
    expires: options.expires || "",
    visibility: options.visibility || "",
    baseURL: options.baseURL || null,
    headers: options.headers || {},
    ...options.options,
  }, fetchOptions)

  // Upload to S3
  const upload = await useFetch(response.url, {
    method: "PUT",
    body: file,
    headers: normalizeSignedStorageHeaders(response.headers),
    ...fetchOptions,
  })
  if (upload.error?.value) throw upload.error.value

  response.extension = file.name.split(".").pop()

  return response
}
