const fields = {
  home_name: 'coreDemoName',
  home_rating: 'coreDemoRating',
  home_use_case: 'coreDemoUse',
  home_comment: 'coreDemoComment',
  home_follow_up: 'coreDemoFollow',
  home_email: 'coreDemoEmail',
}
const choices = {
  'Customer feedback': 'coreDemoUse1',
  'Lead capture': 'coreDemoUse2',
  'Event registration': 'coreDemoUse3',
  'Client intake': 'coreDemoUse4',
  'Internal request': 'coreDemoUse5',
  'Yes, show me the follow-up field': 'coreDemoYes',
  'No, keep the demo short': 'coreDemoNo',
}

export function localizeHomeDemo(scenario, locale, copy) {
  if (scenario.key !== 'home') return scenario

  const translateChoice = value => choices[value] ? copy(choices[value]) : value
  const properties = scenario.form.properties.map(field => {
    switch (field.id) {
      case 'home_intro':
        return {
          ...field,
          content: `<p><strong>${copy('coreDemoLabel')}</strong></p><h2>${copy('coreDemoTitle')}</h2><p>${copy('coreDemoIntro')}</p>`,
        }
      case 'home_summary': {
        const [name, rating, use, comment] = Array.from(field.content.matchAll(/<span mention="true"[^>]*>.*?<\/span>/g), match => match[0].replace(/mention-fallback="[^"]+"/g, ''))
        return {
          ...field,
          content: `<h2>${copy('coreDemoThanks', { name })}</h2><p>${copy('coreDemoScore', { rating })}</p><p>${copy('coreDemoUseSummary', { use })}</p><p>${copy('coreDemoCommentSummary', { comment })}</p>`,
        }
      }
      default:
        break
    }

    const updated = { ...field, name: copy(fields[field.id]), help: null, image: { ...field.image, alt: '' } }
    if (field.select?.options) {
      updated.placeholder = copy('coreDemoSelectHint')
      updated.select = {
        ...field.select,
        options: field.select.options.map(option => ({ ...option, name: translateChoice(option.name) })),
      }
    }
    if (field.id === 'home_comment') {
      updated.placeholder = copy('coreDemoCommentHint')
      updated.prefill = copy('coreDemoCommentExample')
    }
    if (field.id === 'home_email') {
      updated.placeholder = copy('coreDemoEmailHint')
      updated.logic = {
        ...field.logic,
        conditions: {
          ...field.logic.conditions,
          children: field.logic.conditions.children.map(({ value, ...condition }) => ({
            ...condition,
            value: { ...value, value: translateChoice(value.value) },
          })),
        },
      }
    }
    return updated
  })

  return {
    ...scenario,
    successTitle: copy('coreDemoDone'),
    successBody: copy('coreDemoSuccess'),
    primaryCtaLabel: copy('coreDemoCta'),
    form: {
      ...scenario.form,
      language: locale,
      title: copy('coreDemoTitle'),
      submit_button_text: copy('coreDemoSubmit'),
      translations: { ...scenario.form.translations, focused_next_button_text: copy('coreDemoNext') },
      properties,
    },
  }
}
