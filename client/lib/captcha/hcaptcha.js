export const DEFAULT_HCAPTCHA_SCRIPT_URL = 'https://js.hcaptcha.com/1/api.js'

export function buildHCaptchaScriptUrl(scriptUrl, callbackName, baseUrl) {
  const url = new URL(scriptUrl || DEFAULT_HCAPTCHA_SCRIPT_URL, baseUrl)
  url.searchParams.set('render', 'explicit')
  url.searchParams.set('onload', callbackName)
  url.searchParams.set('recaptchacompat', 'off')
  return url.toString()
}
