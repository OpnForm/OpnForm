export const apiService = {
  mutate(url, { body }) {
    window.posted = body
    window.request = Promise.withResolvers()
    return window.request.promise
  },
}
export const formsApi = {
  submissions: { answer: (_slug, body) => window.savePartial?.(body) ?? Promise.resolve({}) },
}
export const useAmplitude = () => ({ logEvent() {} })
export const useConfetti = () => ({ play() {} })
export const useI18n = () => ({ t: key => key })
export const createError = () => new Error()
