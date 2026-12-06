import { describe, expect, it } from 'vitest'
import { computed, nextTick, reactive, ref } from 'vue'
import { useOptionAnswers } from '~/lib/forms/composables/useOptionAnswers'

const condition = (field, operator, value) => ({
  operatorIdentifier: 'and',
  children: [{ identifier: field, value: { operator, property_meta: { id: field, type: 'select' }, value } }],
})
const config = ref({
  properties: [
    { id: 'program', name: 'program', type: 'select', select: { options: [{ name: 'Full season' }, { name: 'Summer' }] } },
    {
      id: 'fee', name: 'fee', type: 'select', select: {
        options: [
          { name: 'Early bird', logic: { conditions: condition('program', 'equals', 'Summer'), actions: ['close-option'] } },
          { name: 'Regular' },
          { name: 'Old price', default_state: 'hidden' },
        ],
      },
    },
  ],
})

function setup(values, { showAllOptions = false, busy = false } = {}) {
  const form = reactive({ ...values })
  const formData = computed(() => ({ ...form }))
  const strategy = ref({ display: { showAllOptions } })
  const isBusy = ref(busy)
  const answers = useOptionAnswers(config, form, formData, strategy, () => isBusy.value)
  return { form, answers, isBusy }
}

describe('useOptionAnswers', () => {
  it('takes away a choice the respondent made once it closes, and leaves a notice until they choose again', async () => {
    const { form, answers } = setup({ program: 'Full season', fee: 'Early bird' })
    form.program = 'Summer'
    await nextTick()
    expect(form.fee).toBeNull()
    expect(answers.notices.value).toEqual({ fee: ['Early bird'] })

    form.fee = 'Regular'
    await nextTick()
    expect(answers.notices.value).toEqual({})
  })

  it('takes away choices from URL parameters and default values without a notice', () => {
    const { form, answers } = setup({ program: 'Summer', fee: 'Old price' })
    answers.settle(false)
    expect(form.fee).toBeNull()
    expect(answers.notices.value).toEqual({})
  })

  it('takes away a draft\'s choices with a notice', () => {
    const { form, answers } = setup({ program: 'Summer', fee: 'Early bird' })
    answers.settle(true)
    expect(form.fee).toBeNull()
    expect(answers.notices.value).toEqual({ fee: ['Early bird'] })
  })

  it('waits while the answers are being loaded', async () => {
    const { form, isBusy } = setup({ program: 'Full season', fee: 'Early bird' }, { busy: true })
    form.program = 'Summer'
    await nextTick()
    expect(form.fee).toBe('Early bird')
    isBusy.value = false
  })

  it('leaves staff, who see every option, alone', async () => {
    const { form, answers } = setup({ program: 'Full season', fee: 'Early bird' }, { showAllOptions: true })
    form.program = 'Summer'
    await nextTick()
    answers.settle(true)
    expect(form.fee).toBe('Early bird')
  })
})
