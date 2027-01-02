import { mount } from '@vue/test-utils'
import { nextTick, reactive, ref } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useSdkBridge } from '~/lib/sdk/useSdkBridge'

vi.mock('~/composables/useIsIframe', () => ({ useIsIframe: () => true }))

describe('embedded SDK event privacy', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it.each([undefined, false, 'true', true])('respects share setting %j without changing local events', async (sharing) => {
    vi.useFakeTimers()
    const parentPost = vi.fn()
    vi.stubGlobal('parent', { postMessage: parentPost })
    vi.stubGlobal('opnform', {})
    const localPost = vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    const formData = ref({ name: 'Initial' })
    const state = reactive({ currentPage: 0 })
    let bridge!: ReturnType<typeof useSdkBridge>
    const wrapper = mount({
      setup() {
        bridge = useSdkBridge({
          formConfig: ref({ slug: 'example', id: 1, share_submission_data_with_parent: sharing }),
          formData,
          formManager: { state, structure: ref({ pageCount: { value: 2 } }) },
          darkMode: ref(false),
          attribution: ref({ source: 'campaign' }),
        })
        return () => null
      },
    })

    try {
      vi.advanceTimersByTime(100)
      formData.value = { name: 'Edited' }
      await nextTick()
      state.currentPage = 1
      await nextTick()
      bridge.onSubmitError({ name: 'Invalid value: Edited' })
      bridge.onSubmitSuccess({ submissionId: 42, completionTime: 9 })

      const payloads = (calls: any[][]) => Object.fromEntries(
        calls.filter(([message]) => message.formSlug === 'example').map(([message]) => [message.event, message.payload]),
      )
      const local = payloads(localPost.mock.calls)
      expect(local.ready.data).toEqual({ name: 'Initial' })
      expect(local.dataChange).toMatchObject({ previousValue: 'Initial', newValue: 'Edited', data: formData.value })
      expect(local.submit).toMatchObject({ data: formData.value, meta: { attribution: { source: 'campaign' } } })
      expect(payloads(parentPost.mock.calls)).toEqual(sharing === true ? local : {
        ready: { slug: 'example', id: 1, currentPage: { index: 0, total: 2 }, darkMode: false },
        dataChange: {},
        pageChange: { fromPage: 0, toPage: 1, currentPage: 1, totalPages: 2 },
        nextPage: { currentPage: 1, totalPages: 2 },
        submitError: {},
        submit: { submissionId: 42, completionTime: 9 },
      })
    } finally {
      wrapper.unmount()
    }
  })
})
