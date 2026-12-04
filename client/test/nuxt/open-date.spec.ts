import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { format } from 'date-fns'
import OpenDate from '~/components/open/tables/components/OpenDate.vue'

// The dates OpenDate formats, so a test checks the moment it read, whatever the machine's zone.
const formatted = vi.hoisted(() => [] as Date[])
vi.mock('date-fns', async (importOriginal) => {
  const dateFns = await importOriginal<typeof import('date-fns')>()
  return {
    ...dateFns,
    format: (date: Date, pattern: string) => {
      formatted.push(date)
      return dateFns.format(date, pattern)
    },
  }
})

const createdAt = { id: 'created_at', type: 'date' }

describe('OpenDate', () => {
  it('reads created_at from the API as UTC, so an evening submission keeps its day', () => {
    formatted.length = 0
    const wrapper = mount(OpenDate, {
      props: { property: { ...createdAt, with_time: true }, value: '2026-12-04 06:15:00' },
    })
    const moment = new Date(Date.UTC(2026, 11, 4, 6, 15))
    expect(formatted.map(date => date.getTime())).toEqual([moment.getTime()])
    expect(wrapper.text()).toBe(format(moment, 'dd/MM/yyyy HH:mm'))
  })

  it('reads a date answer with its own offset as it is', () => {
    formatted.length = 0
    mount(OpenDate, {
      props: { property: { id: 'birth', type: 'date', date_format: 'MM-dd-yyyy' }, value: '2027-03-01T00:00:00-08:00' },
    })
    expect(formatted.map(date => date.getTime())).toEqual([Date.UTC(2027, 2, 1, 8)])
  })
})
