import { isValid, parseISO } from 'date-fns'
import { DEFAULT_DATE_FORMAT, formatDate } from '~/lib/forms/date-format.js'

// Singleton cache for formatter instances (keyed by form slug)
const formatterCache = new Map()

// Get or create a cached formatter instance for a form
export function getCachedFormatter(form, formData) {
  const cacheKey = form?.slug
  if (!cacheKey) {
    return new FormSubmissionFormatter(form, formData)
  }
  
  let formatter = formatterCache.get(cacheKey)
  if (!formatter) {
    formatter = new FormSubmissionFormatter(form, formData)
    formatterCache.set(cacheKey, formatter)
  } else {
    // Update form and formData for existing formatter
    formatter.updateData(form, formData)
  }
  
  return formatter
}

// Clear formatter cache (e.g., when navigating away from form)
export function clearFormatterCache(formSlug = null) {
  if (formSlug) {
    formatterCache.delete(formSlug)
  } else {
    formatterCache.clear()
  }
}

export class FormSubmissionFormatter {
  constructor(form, formData) {
    this.form = form
    this.formData = formData
    this.createLinks = false
    this.outputStringsOnly = false
    this.showGeneratedIds = false
    this.datesIsoFormat = false
  }

  updateData(form, formData) {
    this.form = form
    this.formData = formData
    // Reset configuration flags to default state for clean reuse
    this.createLinks = false
    this.outputStringsOnly = false
    this.showGeneratedIds = false
    this.datesIsoFormat = false
  }

  setCreateLinks() {
    this.createLinks = true
    return this
  }

  setShowGeneratedIds() {
    this.showGeneratedIds = true
    return this
  }

  setOutputStringsOnly() {
    this.outputStringsOnly = true
    return this
  }

  setUseIsoFormatForDates() {
    this.datesIsoFormat = true
    return this
  }

  getFormattedData() {
    const formattedData = {}

    this.form.properties.forEach(field => {
      if (!this.formData[field.id] && !this.fieldGeneratesId(field)) {
        return
      }

      const value = this.formatFieldValue(field, this.formData[field.id])
      formattedData[field.id] = value
    })

    return formattedData
  }

  formatFieldValue(field, value) {
    switch (field.type) {
      case 'url':
        return this.createLinks ? `<a href="${value}">${value}</a>` : value
      case 'email':
        return this.createLinks ? `<a href="mailto:${value}">${value}</a>` : value
      case 'checkbox':
        return value ? 'Yes' : 'No'
      case 'date':
        return this.formatDateValue(field, value)
      case 'people':
        return this.formatPeopleValue(value)
      case 'multi_select':
        return this.outputStringsOnly && Array.isArray(value) ? value.join(', ') : value
      case 'relation':
        return this.formatRelationValue(value)
      default:
        return Array.isArray(value) && this.outputStringsOnly ? value.join(', ') : value
    }
  }

  formatDateValue(field, value) {
    if (this.datesIsoFormat) {
      return Array.isArray(value) 
        ? { start_date: value[0], end_date: value[1] || null }
        : value
    }

    // As the form shows it: the field's own format, month and day names in the form's language.
    // time_format is saved as '24' or '12'.
    const timeFormat = field.with_time ? (String(field.time_format) === '24' ? 'HH:mm' : 'h:mm a') : ''
    const fullFormat = `${field.date_format || DEFAULT_DATE_FORMAT}${timeFormat ? ' ' + timeFormat : ''}`

    const formatValue = (date) => {
      if (typeof date !== 'string' || !date) return ''
      const parsedDate = parseISO(date)
      return isValid(parsedDate) ? formatDate(parsedDate, fullFormat, this.form?.language) : ''
    }

    if (Array.isArray(value)) {
      return value.slice(0, 2).map(formatValue).filter(Boolean).join(' - ')
    }

    return formatValue(value)
  }

  formatPeopleValue(value) {
    if (!value) return []
    const people = Array.isArray(value) ? value : [value]
    return this.outputStringsOnly ? people.map(p => p.name).join(', ') : people
  }

  formatRelationValue(value) {
    if (!value) return []
    const relations = Array.isArray(value) ? value : [value]
    const formatted = relations.map(r => r.title || 'Untitled')
    return this.outputStringsOnly ? formatted.join(', ') : formatted
  }

  fieldGeneratesId(field) {
    return this.showGeneratedIds && (field.generates_auto_increment_id || field.generates_uuid)
  }
}
