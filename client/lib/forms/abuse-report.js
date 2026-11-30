import translations from '../../data/public-site/abuse-report-labels.json' with { type: 'json' }
import { getPublicLocale } from '../public-site-routes.js'

export const abuseReportSlug = 'opnform-form-abuse-report-wnociq'

export function getFormAnswerPath(form) {
  const path = `/forms/${form.slug}/answer`
  const language = form.slug === abuseReportSlug && Object.hasOwn(translations, form.language)
    ? getPublicLocale(form.language)?.language
    : null
  return language ? `${path}?lang=${language}` : path
}

export function localizeAbuseReport(form, language = 'fr') {
  if (form?.slug !== abuseReportSlug || !Object.hasOwn(translations, language)) return form

  const labels = translations[language]
  const terms = `<a href="/${language}/terms-conditions" rel="noopener" target="_blank">${labels.terms}</a>`
  const fields = {
    'c32c0adc-c12e-48a0-9a7e-7913ca9d87db': { content: `<h1>${labels.title}</h1>` },
    '101609e2-d2c7-4abb-a684-7326aa61aa76': {
      content: `<p>${labels.introduction.replace('{terms}', terms)}</p>`,
    },
    'e6ffcbec-900b-4b28-90c1-a28075bd4caf': {
      name: labels.link,
      placeholder: 'https://opnform.com/forms/example',
    },
    '713ef187-4716-4749-ba29-53d0ace8cd05': {
      name: labels.email,
      placeholder: labels.emailExample,
      help: labels.emailHelp,
    },
    'fb7bf593-f959-4690-ae08-bdbf384d51b9': {
      name: labels.why,
      placeholder: labels.describe,
    },
    'c8ba4e9e-aedc-48d2-bf18-9f09c7f8955f': {
      name: labels.reason,
      placeholder: labels.choose,
    },
    '2e4c2e0c-bf09-4794-9eec-e20e2d788515': {
      name: labels.attachment,
      help: labels.attachmentHelp,
    },
    '51e2194b-c9ed-426b-b5c1-a64d783967ae': { name: labels.date },
  }

  return {
    ...form,
    language,
    title: labels.title,
    submit_button_text: labels.send,
    submitted_text: `<p>${labels.thanks}</p>`,
    properties: form.properties.map((field) => {
      if (!fields[field.id]) return field

      const translated = { ...field, ...fields[field.id] }
      if (field.multi_select?.options) {
        translated.multi_select = {
          ...field.multi_select,
          options: field.multi_select.options.map(option => ({
            ...option,
            displayName: labels.reasons[option.name] ?? option.name,
          })),
        }
      }
      return translated
    }),
  }
}
