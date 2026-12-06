import { describe, expect, it } from 'vitest'
import { applyEditorFieldDefaults, applyEditorSettingsDefaults, applyFieldTypeDefaults, setFormDefaults } from '../../composables/forms/initForm.js'

describe('setFormDefaults', () => {
  it('does not invent respondent-facing field labels', () => {
    const result = setFormDefaults({
      properties: [
        { id: 'missing', type: 'text' },
        { id: 'blank', name: '', type: 'email' },
      ],
    })

    expect(result.properties[0]).not.toHaveProperty('name')
    expect(result.properties[1].name).toBe('')
  })

  it('discards entries that cannot represent form blocks', () => {
    const result = setFormDefaults({
      properties: [
        'malformed',
        null,
        ['also-malformed'],
        { id: 'kept', name: 'Kept', type: 'text' },
      ],
    })

    expect(result.properties).toEqual([
      { id: 'kept', name: 'Kept', type: 'text' },
    ])
    expect(setFormDefaults({ properties: 'malformed' }).properties).toEqual([])
  })
})

describe('editor field initialization', () => {
  it('does not change a clean snapshot when fields mount', () => {
    const fields = applyEditorFieldDefaults([{ id: 'answer', name: 'Answer', type: 'text' }])
    const snapshot = JSON.stringify(fields)

    expect(fields[0]).toMatchObject({ placeholder: null, prefill: null, help: null, help_position: 'below_input' })
    expect(JSON.stringify(applyEditorFieldDefaults(fields))).toBe(snapshot)
  })

  it('preserves configured field options', () => {
    const fields = [{ id: 'answer', placeholder: 'Type here', prefill: 'Example', help: 'Required details', help_position: 'above_input', width: '1/2', align: 'center' }]
    expect(applyEditorFieldDefaults(structuredClone(fields))).toEqual(fields)
  })

  it('fills in what the Options panel would, for fields made with only a name and a type', () => {
    const form = { presentation_style: 'classic', workspace: { max_file_size: 25 } }
    const fields = applyEditorFieldDefaults([
      { id: 'answer', name: 'Answer', type: 'text' },
      { id: 'size', name: 'Size', type: 'select', select: { options: [{ id: 'S', name: 'S' }] } },
      { id: 'when', name: 'When', type: 'date' },
      { id: 'upload', name: 'Upload', type: 'files' },
      { id: 'grid', name: 'Grid', type: 'matrix' },
    ], form)

    expect(fields[0]).toMatchObject({ width: 'full', align: 'left', placeholder: null, multi_lines: false, max_char_limit: 2000 })
    expect(fields[1]).toMatchObject({ select: { options: [{ id: 'S', name: 'S' }] }, option_display_mode: 'text_only', option_image_size: 'md' })
    expect(fields[2]).toMatchObject({ date_format: 'dd/MM/yyyy', time_format: '24' })
    expect(fields[3]).toMatchObject({ max_file_size: 25 })
    expect(fields[4]).toMatchObject({ prefill: {}, rows: ['Row 1'] })

    const snapshot = JSON.stringify(fields)
    fields.forEach(field => applyFieldTypeDefaults(field, form))
    expect(JSON.stringify(fields)).toBe(snapshot)
  })

  it('gives each field its own copy of a default list', () => {
    const [first, second] = applyEditorFieldDefaults([{ id: 'a', type: 'select' }, { id: 'b', type: 'select' }])
    first.select.options.push({ id: 'Extra', name: 'Extra' })
    expect(second.select.options).toHaveLength(2)
  })
})


describe('editor settings initialization', () => {
  it.each([undefined, null, [], {}])('normalizes empty settings before taking a clean snapshot (%j)', (empty) => {
    const form = applyEditorSettingsDefaults({ seo_meta: empty, analytics: empty, translations: empty })
    expect(form.seo_meta).toEqual({ page_title: null, page_description: null, page_thumbnail: null, page_favicon: null })
    expect(form.analytics).toEqual({ provider: null, tracking_id: null })
    expect(form.translations).toEqual({})
  })

  it('preserves configured settings and is stable on repeated initialization', () => {
    const configured = { seo_meta: { page_title: 'My form', extra: true }, analytics: { provider: 'gtm', tracking_id: 'GTM-TEST' }, translations: { focused_next_button_text: 'Continue' } }
    const form = applyEditorSettingsDefaults(structuredClone(configured))
    expect(form.seo_meta).toMatchObject(configured.seo_meta)
    expect(form.analytics).toEqual(configured.analytics)
    expect(form.translations).toEqual(configured.translations)
    const snapshot = JSON.stringify(form)
    expect(JSON.stringify(applyEditorSettingsDefaults(form))).toBe(snapshot)
  })
})
