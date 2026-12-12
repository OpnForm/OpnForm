import { afterEach, describe, expect, it, vi } from 'vitest'
import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { apiService } from '~/api'
import { OpnFormLocalSDK } from '~/lib/sdk/useSdkBridge'
import OpenCompleteForm from '~/components/open/forms/OpenCompleteForm.vue'

enableAutoUnmount(afterEach)

vi.mock('~/api', () => ({ apiService: { mutate: vi.fn() }, formsApi: {} }))
vi.mock('~/composables/useAmplitude', () => ({ useAmplitude: () => ({ logEvent: vi.fn() }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ error: vi.fn() }) }))
vi.mock('vue-i18n', async () => {
  const { ref } = await import('vue')
  return {
    useI18n: () => ({
      t: (key, fallback) => fallback || key,
      locale: ref('en'),
      localeCodes: ref(['en']),
      loadLocaleMessages: vi.fn(),
    }),
  }
})
vi.mock('~/components/forms/components/FormSubmissionFormatter.js', () => ({ clearFormatterCache: vi.fn() }))
vi.mock('~/lib/forms/mention-parser-loader.js', () => ({ clearLoadedMentionCache: vi.fn() }))

const renderer = {
  props: ['formManager'],
  emits: ['submit', 'invalid'],
  template: `<div data-open-form-step="0">
    <div data-testid="open-form-field-name"><input aria-invalid="true"><span class="has-error"></span></div>
    <button data-test="next" @click="$emit('invalid')">Next</button>
    <button data-test="submit" @click="$emit('submit')">Submit</button>
    <slot name="after-submit" />
  </div>`,
}
const mountForm = (style = 'classic') => mountSuspended(OpenCompleteForm, {
  route: '/__form_session',
  props: { form: {
    id: 8, slug: 'session', properties: [], language: 'en', form_pending_submission_key: 'session',
    presentation_style: style, editable_submissions: true, editable_submissions_button_text: 'Edit', pdf_download_enabled: true,
  } },
  global: { stubs: {
    OpenForm: renderer, OpenFormFocused: renderer, UAlert: true,
    OpenFormButton: { template: '<button><slot /></button>' },
    VTransition: { template: '<div><slot /></div>' },
  } },
})

afterEach(() => {
  vi.restoreAllMocks()
  localStorage.clear()
})

describe('respondent form sessions', () => {
  it.each(['classic', 'focused'])('focuses the invalid field on a no-argument %s invalid event', async (style) => {
    const wrapper = await mountForm(style)
    const input = wrapper.get('input').element
    vi.spyOn(input, 'getClientRects').mockReturnValue([{}] as DOMRectList)
    const focus = vi.spyOn(input, 'focus')
    input.parentElement!.scrollIntoView = vi.fn()
    await wrapper.get('[data-test="next"]').trigger('click')
    await flushPromises()
    expect(focus).toHaveBeenCalledWith({ preventScroll: true })
  })

  it('discards the previous editable ID and download on direct SDK reset', async () => {
    vi.spyOn(window, 'scrollTo').mockImplementation(() => {})
    vi.spyOn(window, 'postMessage').mockImplementation(() => {})
    const answer = vi.mocked(apiService.mutate)
    answer.mockResolvedValueOnce({ submission_id: 'previous', pdf_download_url: '/previous' })
      .mockResolvedValueOnce({ submission_id: 'fresh' })
    const wrapper = await mountForm()
    const formManager = wrapper.getComponent(renderer).props('formManager')
    const sdkForm = new OpnFormLocalSDK()._registerForm('session', { formManager })
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Edit')
    expect(wrapper.text()).toContain('Download PDF')
    expect(sdkForm.reset()).toBe(true)
    await flushPromises()
    expect(wrapper.text()).not.toContain('Edit')
    expect(wrapper.text()).not.toContain('Download PDF')
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()
    expect(answer).toHaveBeenCalledTimes(2)
    expect(answer.mock.calls[1][1].body).not.toHaveProperty('submission_id')
  })
})
