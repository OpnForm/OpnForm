// A date field's display format (field.date_format): a date-fns pattern, as it always was. Form
// builders pick a common one or type their own in the spreadsheet way, with any case: yyyy,
// mm, mmm, mmmm, dd, ddd, dddd (see typedFromPattern and patternFromTyped). The API reads the
// same pattern (FormSubmissionFormatter.php).
import { format } from 'date-fns'
import { enUS } from 'date-fns/locale'

export const DEFAULT_DATE_FORMAT = 'dd/MM/yyyy'

export const DATE_FORMAT_PRESETS = [
  'dd/MM/yyyy',
  'MM/dd/yyyy',
  'MM-dd-yyyy',
  'yyyy-MM-dd',
  'dd.MM.yyyy',
  'MMMM d, yyyy',
  'MMM d, yyyy',
  'd MMMM yyyy',
  'EEEE, MMMM d, yyyy',
]

// Typed letter and how many of it, to the date-fns token.
const TOKENS = {
  y: { 1: 'yy', 2: 'yy', 3: 'yyyy', 4: 'yyyy' },
  m: { 1: 'M', 2: 'MM', 3: 'MMM', 4: 'MMMM' },
  d: { 1: 'd', 2: 'dd', 3: 'EEE', 4: 'EEEE' },
}
const TYPED = {
  yy: 'yy', yyyy: 'yyyy',
  M: 'm', MM: 'mm', MMM: 'mmm', MMMM: 'mmmm',
  d: 'd', dd: 'dd', EEE: 'ddd', EEEE: 'dddd',
}

/**
 * A typed format as a date-fns pattern: { pattern } or { error }. Words go in quotes, single
 * or double, so their letters are not read as a day, month or year.
 */
export function patternFromTyped(typed) {
  const text = (typed ?? '').trim()
  if (!text) return { error: 'Enter a format, such as dd/mm/yyyy.' }
  let pattern = ''
  let hasToken = false
  let i = 0
  while (i < text.length) {
    const char = text[i]
    if (char === '"' || char === "'") {
      const end = text.indexOf(char, i + 1)
      if (end === -1) return { error: 'Close the quotes.' }
      const words = text.slice(i + 1, end)
      if (words) pattern += `'${words.replace(/'/g, "''")}'`
      i = end + 1
      continue
    }
    const letter = char.toLowerCase()
    if (TOKENS[letter]) {
      let count = 1
      while (text[i + count]?.toLowerCase() === letter) count++
      const token = TOKENS[letter][count]
      if (!token) return { error: `"${text.slice(i, i + count)}" is too long: use up to 4.` }
      pattern += token
      hasToken = true
      i += count
      continue
    }
    if (/\p{L}/u.test(char)) {
      return { error: 'Put words in quotes, such as dd "de" mmmm.' }
    }
    pattern += char
    i++
  }
  if (!hasToken) return { error: 'Use at least one of yyyy, mm or dd.' }
  return { pattern }
}

/** A date-fns pattern as it is typed, the other way round from patternFromTyped. */
export function typedFromPattern(pattern) {
  let typed = ''
  let i = 0
  const text = pattern || DEFAULT_DATE_FORMAT
  while (i < text.length) {
    const char = text[i]
    if (char === "'") {
      let words = ''
      i++
      while (i < text.length) {
        if (text[i] === "'" && text[i + 1] === "'") { words += "'"; i += 2; continue }
        if (text[i] === "'") { i++; break }
        words += text[i++]
      }
      typed += words.includes('"') ? `'${words}'` : `"${words}"`
      continue
    }
    if (/[A-Za-z]/.test(char)) {
      let count = 1
      while (text[i + count] === char) count++
      const token = text.slice(i, i + count)
      typed += TYPED[token] ?? token
      i += count
      continue
    }
    typed += char
    i++
  }
  return typed
}

// date-fns' English locale with the month and day names of the form's language, from the browser
// (Intl), so no locale has to be bundled for each language.
const locales = new Map()
export function dateLocale(language) {
  if (!language || language === 'en' || language.startsWith('en-')) return enUS
  if (locales.has(language)) return locales.get(language)
  let locale = enUS
  try {
    const names = (options, part) => {
      const formatter = new Intl.DateTimeFormat(language, { ...options, timeZone: 'UTC' })
      return date => formatter.formatToParts(date).find(item => item.type === part)?.value
    }
    const months = {
      // In a date, as some languages decline the month ("31 марта"), and on its own.
      formatting: { wide: names({ day: 'numeric', month: 'long' }, 'month'), abbreviated: names({ day: 'numeric', month: 'short' }, 'month') },
      standalone: { wide: names({ month: 'long' }, 'month'), abbreviated: names({ month: 'short' }, 'month') },
    }
    const days = { wide: names({ weekday: 'long' }, 'weekday'), abbreviated: names({ weekday: 'short' }, 'weekday') }
    locale = {
      ...enUS,
      code: language,
      localize: {
        ...enUS.localize,
        month: (index, { width = 'wide', context = 'formatting' } = {}) =>
          (months[context]?.[width] ?? months.formatting.wide)(Date.UTC(2021, index, 15)),
        // August 1, 2021 was a Sunday, date-fns' day 0.
        day: (index, { width = 'wide' } = {}) => (days[width] ?? days.wide)(Date.UTC(2021, 7, 1 + index)),
      },
    }
  } catch {
    locale = enUS
  }
  locales.set(language, locale)
  return locale
}

/** The date in the field's format, with names in the language given; the default format if that one fails. */
export function formatDate(date, pattern, language) {
  const locale = dateLocale(language)
  try {
    return format(date, pattern || DEFAULT_DATE_FORMAT, { locale })
  } catch {
    return format(date, DEFAULT_DATE_FORMAT, { locale })
  }
}
