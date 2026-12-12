// vForm serializes string keys as answers. Keep signed previews on this form
// instance only, outside drafts, validation requests and submission payloads.
export const submissionFilePreviews = Symbol('submissionFilePreviews')
