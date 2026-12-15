import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import OpenCompleteForm from '~/components/open/forms/OpenCompleteForm.vue'

const { submit, restart, ownerSignedUrl, alertError, state, recoverPendingSubmission, updateConfig } = vi.hoisted(() => ({
  alertError: vi.fn(),
  state: { isProcessing: false, sessionId: 0 },
  submit: vi.fn(),
  restart: vi.fn().mockResolvedValue(undefined),
  ownerSignedUrl: vi.fn(),
  recoverPendingSubmission: vi.fn(),
  updateConfig: vi.fn(),
}))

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
vi.mock('~/composables/useForm', () => ({ useForm: () => ({ password: null }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ error: alertError }) }))
vi.mock('~/pages/index.vue', () => ({ default: { template: '<div />' } }))

vi.mock('~/api', () => ({
  formsApi: { pdfTemplates: { getSubmissionSignedUrl: ownerSignedUrl } },
}))
vi.mock('~/lib/forms/composables/useFormManager', async () => {
  const { ref } = await import('vue')
  return {
    useFormManager: (_form, _mode, { onRestart }) => ({
      initialize: vi.fn().mockResolvedValue(undefined),
      form: { data: () => ({ name: 'TEST' }) },
      state,
      strategy: ref({ display: { showFormCleanings: false, showFontLink: false }, admin: {} }),
      structure: ref(null),
      pendingSubmission: { enabled: ref(false) },
      submit,
      restart: () => {
        onRestart()
        return restart()
      },
      setDarkMode: vi.fn(),
      updateConfig,
      recoverPendingSubmission,
    }),
  }
})
vi.mock('~/components/open/forms/OpenForm.vue', () => ({
  default: {
    emits: ['submit'],
    template: '<div><button data-test="submit" @click="$emit(\'submit\')">Submit</button><slot name="after-submit" /></div>',
  },
}))
vi.mock('~/components/forms/components/FormSubmissionFormatter.js', () => ({ clearFormatterCache: vi.fn() }))
vi.mock('~/lib/forms/mention-parser-loader.js', () => ({ clearLoadedMentionCache: vi.fn() }))

const pdfForm = { id: 4, slug: 'pdf-test', pdf_download_enabled: true, pdf_template_id: 3, language: 'en', re_fillable: true }

async function mountForm(form = pdfForm, route = '/__support_pdf_download') {
  return mountSuspended(OpenCompleteForm, {
    route,
    props: { form },
    global: {
      stubs: {
        OpenForm: {
          name: 'OpenForm',
          emits: ['submit'],
          template: '<div><button data-test="submit" @click="$emit(\'submit\')">Submit</button><slot name="after-submit" /></div>',
        },
        UAlert: true,
        OpenFormButton: { template: '<button><slot /></button>' },
        VTransition: { template: '<div><slot /></div>' },
      },
    },
  })
}

describe('respondent PDF download', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.spyOn(window, 'scrollTo').mockImplementation(() => {})
    vi.spyOn(window, 'open').mockImplementation(() => null)
  })

  it('uses the signed URL from the submission response without calling an owner endpoint', async () => {
    const signedUrl = 'https://api.example.test/open/forms/4/pdf-templates/3/submissions/test/download?expires=99&signature=test'
    submit.mockResolvedValue({ submission_id: 'test', pdf_download_url: signedUrl })
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()

    const button = wrapper.findAll('button').find(button => button.text() === 'Download PDF')
    expect(button).toBeDefined()
    await button!.trigger('click')

    expect(window.open).toHaveBeenCalledExactlyOnceWith(signedUrl, '_blank', 'noopener,noreferrer')
    expect(ownerSignedUrl).not.toHaveBeenCalled()
    wrapper.unmount()
  }, 5000)

  it('ignores a late submission result after navigating to another form', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    expect(submit).toHaveBeenCalledOnce()
    await wrapper.setProps({ form: { ...wrapper.props('form'), id: 5, slug: 'next' } })
    request.resolve({ submission_id: 'previous', pdf_download_url: 'https://example.test/previous' })
    await flushPromises()
    expect(wrapper.emitted('submitted')).toBeUndefined()
    expect(wrapper.findAll('button').some(button => button.text() === 'Download PDF')).toBe(false)
    wrapper.unmount()
  })

  it.each(['unmount', 'restart'])('ignores a late success after %s', async (action) => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    if (action === 'unmount') wrapper.unmount()
    else state.sessionId++
    request.resolve({ submission_id: 'previous', pdf_download_url: 'https://example.test/previous' })
    await flushPromises()
    // Nuxt's router also scrolls on mount, independently of form submission.
    expect(window.scrollTo).not.toHaveBeenCalledWith({ top: 0, behavior: 'smooth' })
    expect(wrapper.emitted('submitted')).toBeUndefined()
    if (action !== 'unmount') wrapper.unmount()
  })

  it.each(['unmount', 'restart'])('ignores a late error after %s', async (action) => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    if (action === 'unmount') wrapper.unmount()
    else state.sessionId++
    request.reject(new Error('previous submission'))
    await flushPromises()
    expect(alertError).not.toHaveBeenCalled()
    if (action !== 'unmount') wrapper.unmount()
  })

  it('drops the previous download and submission ID on a form switch', async () => {
    submit.mockResolvedValueOnce({ submission_id: 'first', pdf_download_url: 'https://example.test/first' })
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()
    await wrapper.setProps({ form: { ...wrapper.props('form'), id: 5, slug: 'next' } })
    expect(wrapper.findAll('button').some(button => button.text() === 'Download PDF')).toBe(false)
    submit.mockResolvedValueOnce({ submission_id: 'second' })
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()
    expect(submit).toHaveBeenLastCalledWith({ submissionId: null })
    wrapper.unmount()
  })

  it('does not offer an unusable download when the server supplied no signed URL', async () => {
    submit.mockResolvedValue({ submission_id: 'test', pdf_download_url: null })
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()

    expect(wrapper.findAll('button').some(button => button.text() === 'Download PDF')).toBe(false)
    expect(ownerSignedUrl).not.toHaveBeenCalled()
    wrapper.unmount()
  }, 5000)
  it('clears the previous respondent download when restarting the form', async () => {
    submit.mockResolvedValue({ submission_id: 'test', pdf_download_url: 'https://api.example.test/download?signature=test' })
    const wrapper = await mountForm()
    await wrapper.get('[data-test="submit"]').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('button').some(button => button.text() === 'Download PDF')).toBe(true)

    await wrapper.findAll('button').find(button => button.text() === 'forms.buttons.re_fill')!.trigger('click')
    await flushPromises()

    expect(restart).toHaveBeenCalledOnce()
    expect(wrapper.findAll('button').some(button => button.text() === 'Download PDF')).toBe(false)
    wrapper.unmount()
  }, 5000)

  it('checks for a recorded payment once a protected form unlocks', async () => {
    const form = { ...pdfForm, is_password_protected: true }
    const wrapper = await mountForm(form, '/forms/pdf-test')
    try {
      expect(recoverPendingSubmission).not.toHaveBeenCalled()
      recoverPendingSubmission.mockResolvedValueOnce({ recovered: true, completion_time: 42 })
      await wrapper.setProps({ form: { ...form, is_password_protected: false } })
      await flushPromises()

      expect(updateConfig).toHaveBeenCalledOnce()
      expect(recoverPendingSubmission).toHaveBeenCalledOnce()
      expect(wrapper.emitted('submitted')).toEqual([[true]])
      expect(submit).not.toHaveBeenCalled()
    } finally {
      wrapper.unmount()
    }
  }, 5000)
})
