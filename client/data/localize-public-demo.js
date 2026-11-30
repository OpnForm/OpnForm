function messageKey(group, value) {
  const slug = value.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
  return `publicDemo_${group}_${slug}`
}

export function localizePublicDemo(scenario, language, copy, hasCopy) {
  const fromDictionary = (group, value) => {
    const key = messageKey(group, value)
    return hasCopy(key) ? copy(key) : null
  }

  function translateOption(value) {
    const imported = value.match(/^Yes, import my (.+) form$/)
    if (imported) return copy('publicDemoImportYes', { provider: imported[1] })
    return fromDictionary('options', value) ?? value
  }

  function translateField(field) {
    const fieldKey = `publicDemo_field_${field.id}`
    const introTitle = `publicDemo_title_${field.id}`
    const summaryKey = `publicDemo_summary_${field.id}`
    const importProvider = field.name.match(/^Paste a (.+) form URL$/)?.[1]
    const updated = { ...field }

    if (hasCopy(fieldKey)) updated.name = copy(fieldKey)
    else if (field.id.endsWith('_import')) updated.name = copy('publicDemoImportQuestion')
    else if (importProvider) updated.name = copy('publicDemoImportUrl', { provider: importProvider })

    if (field.image) updated.image = { ...field.image, alt: '' }
    if (field.help) updated.help = fromDictionary('hints', field.help) ?? ''
    if (field.placeholder) updated.placeholder = fromDictionary('hints', field.placeholder) ?? field.placeholder
    if (field.type === 'text' && field.prefill) updated.prefill = fromDictionary('examples', field.prefill) ?? field.prefill

    if (field.logic?.conditions) {
      updated.logic = {
        ...field.logic,
        conditions: {
          ...field.logic.conditions,
          children: field.logic.conditions.children.map(condition => ({
            ...condition,
            value: {
              ...condition.value,
              // Rules compare selected display labels. Update both together.
              value: typeof condition.value.value === 'string'
                ? translateOption(condition.value.value)
                : condition.value.value,
            },
          })),
        },
      }
    }
    if (hasCopy(introTitle)) {
      updated.content = `<p><strong>${copy('coreDemoLabel')}</strong></p><h2>${copy(introTitle)}</h2><p>${copy(`publicDemo_body_${field.id}`)}</p>`
    }
    if (hasCopy(summaryKey)) {
      const mentions = field.content.match(/<span mention="true"[^>]*>.*?<\/span>/g) ?? []
      const values = mentions.map(mention => mention.replace(/mention-fallback="([^"]*)"/, (attribute, value) => {
        const label = fromDictionary('mentionFallbacks', value) ?? fromDictionary('options', value) ?? fromDictionary('examples', value)
        if (label) return `mention-fallback="${label.replaceAll('&', '&amp;').replaceAll('"', '&quot;')}"`
        return /[A-Za-z]/.test(value) ? 'mention-fallback="—"' : attribute
      }))
      const [heading, ...paragraphs] = copy(summaryKey, values).split('\n')
      updated.content = `<h2>${heading}</h2>${paragraphs.map(paragraph => `<p>${paragraph}</p>`).join('')}`
    }
    for (const kind of ['select', 'multi_select']) {
      if (!field[kind]?.options) continue
      updated[kind] = {
        ...field[kind],
        options: field[kind].options.map(option => ({ ...option, name: translateOption(option.name) })),
      }
      if (Array.isArray(field.prefill)) updated.prefill = field.prefill.map(translateOption)
      else if (typeof field.prefill === 'string') updated.prefill = translateOption(field.prefill)
    }
    return updated
  }

  return {
    ...scenario,
    successTitle: copy('coreDemoDone'),
    successBody: copy('coreDemoSuccess'),
    primaryCtaLabel: copy('coreDemoCta'),
    secondaryCtaLabel: scenario.secondaryCtaLabel ? copy('publicDemoImportCta') : null,
    form: {
      ...scenario.form,
      language,
      title: copy('publicDemoHeading'),
      submit_button_text: copy('coreDemoSubmit'),
      translations: { ...scenario.form.translations, focused_next_button_text: copy('coreDemoNext') },
      properties: scenario.form.properties.map(translateField),
      computed_variables: scenario.form.computed_variables.map(variable => ({
        ...variable,
        formula: variable.formula.replace(/"([^"]+)"/g, (_, value) => JSON.stringify(translateOption(value))),
      })),
    },
  }
}
