import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, type VueWrapper } from '@vue/test-utils'
import { type Component, defineComponent, h, nextTick, reactive } from 'vue'
import { DatePicker } from 'v-calendar'
import DateInput from '../../components/forms/heavy/DateInput.vue'
import Errors from '../../composables/lib/vForm/Errors'
import english from '../../i18n/lang/en.json'

const wrappers: VueWrapper[] = []
beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class {
    observe() {}
    unobserve() {}
    disconnect() {}
  })
})
const Popover = defineComponent({
  setup(_, { slots }) {
    return () => h('div', [slots.default?.(), slots.content?.()])
  },
})

function createWrapper(props = {}, popover: Component = Popover) {
  const wrapper = mount(DateInput, {
    props: { name: 'appointment', modelValue: null, ...props },
    global: {
      mocks: {
        $t: (key: string, params?: { date: string }) => {
          const message = english.forms.dateInput[key.split('.').at(-1) as keyof typeof english.forms.dateInput]
          return message.replace('{date}', params?.date ?? '')
        },
      },
      stubs: {
        InputWrapper: { template: '<div><slot /></div>' },
        UPopover: popover,
        Icon: true,
      },
      provide: { form: undefined },
    },
  })
  wrappers.push(wrapper)
  return wrapper
}

afterEach(() => {
  wrappers.splice(0).forEach(wrapper => wrapper.unmount())
  vi.unstubAllGlobals()
})

describe('DateInput with the installed calendar and date formatter', () => {
  it('renders a saved date without changing its day or format', async () => {
    const wrapper = createWrapper({ modelValue: '2026-10-25T12:30:00' })
    await nextTick()
    expect(wrapper.find('button').attributes('aria-label')).toBe('Selected date: 25/10/2026')
    expect(wrapper.findComponent(DatePicker).exists()).toBe(true)
  })

  it('names both actions with the question and keeps them separate', async () => {
    const wrapper = createWrapper({ label: 'Appointment', modelValue: '2026-10-25T12:30:00' })
    await nextTick()
    const trigger = wrapper.get('button[aria-label="Appointment — Selected date: 25/10/2026"]')
    const clear = wrapper.get('button[aria-label="Appointment — Clear date"]')
    expect(trigger.element.contains(clear.element)).toBe(false)
    expect(wrapper.get('.vc-prev').text()).toBe('Previous month')
    expect(wrapper.get('.vc-next').text()).toBe('Next month')
  })

  it('handles a late mouseleave on the selected day after the calendar unmounts', async () => {
    const wrapper = createWrapper({ modelValue: '2026-10-25T12:30:00' }, {
      props: ['open'],
      template: '<div><slot /><slot v-if="open" name="content" /></div>',
    })
    const errors: unknown[] = []
    wrapper.vm.$.appContext.config.errorHandler = error => errors.push(error)
    const trigger = wrapper.get('button#appointment')
    await trigger.trigger('keydown', { key: 'Enter' })
    await nextTick()
    const day = wrapper.get('.vc-day.in-month .vc-day-content')
    await day.trigger('click')
    expect(trigger.attributes('aria-expanded')).toBe('false')
    expect(wrapper.findComponent(DatePicker).exists()).toBe(false)

    day.element.dispatchEvent(new MouseEvent('mouseleave'))

    expect(errors).toEqual([])
    expect(wrapper.emitted('update:modelValue')).toHaveLength(1)
  })

  it('emits an ISO timestamp preserving the selected instant', async () => {
    const wrapper = createWrapper({ withTime: true })
    const selected = new Date(2026, 9, 25, 12, 30)
    wrapper.findComponent(DatePicker).vm.$emit('update:modelValue', selected)
    await nextTick()
    const value = wrapper.emitted('update:modelValue')?.at(-1)?.[0] as string
    expect(value).toMatch(/^2026-10-25T12:30:00(?:Z|[+-]\d{2}:\d{2})$/)
    expect(new Date(value).getTime()).toBe(selected.getTime())
  })

  it('preserves both dates in a selected range', async () => {
    const wrapper = createWrapper({ dateRange: true })
    const start = new Date(2026, 9, 24, 12)
    const end = new Date(2026, 9, 26, 12)
    wrapper.findComponent(DatePicker).vm.$emit('update:modelValue', { start, end })
    await nextTick()
    const values = wrapper.emitted('update:modelValue')?.at(-1)?.[0] as string[]
    expect(values).toHaveLength(2)
    expect(values.map(value => new Date(value).getTime())).toEqual([start.getTime(), end.getTime()])
    expect(wrapper.find('button').attributes('aria-label')).toBe('Selected date: 24/10/2026 - 26/10/2026')
  })

  it('clears a nested validation error when a saved date range is corrected', async () => {
    const stored = ['2026-10-23T12:00:00', '2026-10-25T12:00:00']
    const form = reactive({ appointment: stored, errors: new Errors() })
    const wrapper = createWrapper({ dateRange: true, form })
    const trigger = wrapper.get('button#appointment')
    await nextTick()
    form.errors.set('appointment.0', 'Choose a later start date.')
    await nextTick()
    expect(trigger.attributes('aria-invalid')).toBe('true')
    const eventsBeforeCorrection = wrapper.emitted('update:modelValue')?.length ?? 0

    const start = new Date(2026, 9, 24, 12)
    const end = new Date(2026, 9, 26, 12)
    wrapper.findComponent(DatePicker).vm.$emit('update:modelValue', { start, end })
    await nextTick()

    expect(trigger.attributes('aria-invalid')).toBeUndefined()
    expect(form.errors.any()).toBe(false)
    expect(form.appointment).not.toEqual(stored)
    expect(wrapper.emitted('update:modelValue')?.slice(eventsBeforeCorrection)).toEqual([[form.appointment]])
  })

  it('clears a saved selection through its visible clear action', async () => {
    const wrapper = createWrapper({ modelValue: '2026-10-25T12:30:00' })
    await nextTick()
    await wrapper.find('button[aria-label="Clear date"]').trigger('click')
    await nextTick()
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toBeNull()
    expect(wrapper.find('button').attributes('aria-label')).toBe('Select date')
  })

  it.each(['Enter', ' '])('clears with the %s key without reopening the calendar', async (key) => {
    const wrapper = createWrapper({ modelValue: '2026-10-25T12:30:00' })
    await nextTick()
    await wrapper.find('button[aria-label="Clear date"]').trigger('keydown', { key })
    await nextTick()
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toBeNull()
    expect(wrapper.find('button[aria-label="Select date"]').attributes('aria-expanded')).toBe('false')
  })
})
