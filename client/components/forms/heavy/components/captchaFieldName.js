// The field each captcha provider's token is sent in, and the one the API validates
// (api/app/Http/Requests/AnswerFormRequest.php)
const FIELD_NAMES = {
  recaptcha: 'g-recaptcha-response',
  hcaptcha: 'h-captcha-response',
  cap: 'cap-token'
}

export const captchaFieldName = (provider) => FIELD_NAMES[provider] ?? FIELD_NAMES.hcaptcha
