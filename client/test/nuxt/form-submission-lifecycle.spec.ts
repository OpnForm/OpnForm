import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { apiService, formsApi } from '~/api'
import { useFormManager } from '~/lib/forms/composables/useFormManager'
import { OpnFormLocalSDK } from '~/lib/sdk/useSdkBridge'
import { draftReceipt, parseDraft, serializeDraft } from '~/lib/forms/paymentDraft'
import { FormMode } from '~/lib/forms/FormModeStrategy'

vi.mock('~/api', () => ({
  apiService: { mutate: vi.fn() },
  formsApi: { stripe: { createPaymentIntent: vi.fn() }, submissions: { answer: vi.fn(), get: vi.fn() } },
}))
vi.mock('~/composables/useAmplitude', () => ({ useAmplitude: () => ({ logEvent: vi.fn() }) }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))

const partial = vi.mocked(formsApi.submissions.answer)
const submit = vi.mocked(apiService.mutate)
const success = { success: true, submission_id: 'complete' }
const config = (slug = 'first') => ({
  slug, id: slug, properties: [], form_pending_submission_key: slug,
  enable_partial_submissions: true, auto_save: false,
})

describe('form submission lifecycle', () => {
  let wrapper
  let manager

  function createManager(form = config(), mode = FormMode.LIVE, options = {}) {
    wrapper = mount(defineComponent({
      setup() {
        manager = useFormManager(form, mode, options)
        return () => h('div')
      },
    }))
  }

  beforeEach(() => {
    vi.useFakeTimers()
    partial.mockResolvedValue({ submission_hash: 'draft' })
    submit.mockResolvedValue(success)
    vi.spyOn(window, 'postMessage').mockImplementation(() => {})
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    wrapper?.unmount()
    vi.restoreAllMocks()
    vi.resetAllMocks()
    vi.useRealTimers()
    localStorage.clear()
    sessionStorage.clear()
  })

  it('can cancel the editor before the formula preview has a form', () => {
    createManager(null, FormMode.PREFILL)
    expect(() => wrapper.unmount()).not.toThrow()
  })

  it('leaves no scheduled save or active listeners after navigation', async () => {
    const timers = vi.getTimerCount()
    const add = vi.spyOn(window, 'addEventListener')
    const remove = vi.spyOn(window, 'removeEventListener')
    const addDocument = vi.spyOn(document, 'addEventListener')
    const removeDocument = vi.spyOn(document, 'removeEventListener')
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'answer' } })
    await vi.advanceTimersByTimeAsync(250)
    manager.form.text = 'edit'
    await nextTick()
    wrapper.unmount()
    expect(vi.getTimerCount()).toBe(timers)
    expect(manager.pendingSubmission.get()).toEqual({ text: 'edit' })
    for (const [type, handler] of add.mock.calls) {
      if (['blur', 'beforeunload', 'storage'].includes(type)) {
        expect(remove.mock.calls.some(([event, fn]) => event === type && fn === handler), type).toBe(true)
      }
    }
    const visibility = addDocument.mock.calls.find(([type]) => type === 'visibilitychange')
    expect(removeDocument).toHaveBeenCalledWith('visibilitychange', visibility[1])
    manager.form.text = 'detached'
    window.dispatchEvent(new Event('blur'))
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial).not.toHaveBeenCalled()
  })

  it('flushes an existing draft to its own form and respects deferred initialization of the next one', async () => {
    createManager()
    await manager.initialize({ defaultData: { previous: 'old' } })
    manager.partialSubmission.setSubmissionHash('old-hash')
    await nextTick()
    await manager.updateConfig(config('second'), { deferBackgroundSync: true, defaultData: { current: 'new' } })
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledExactlyOnceWith('first', {
      previous: 'old', submission_hash: 'old-hash', is_partial: true,
    }, expect.objectContaining({ timeout: expect.any(Number) }))
    manager.startBackgroundSync()
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial).toHaveBeenLastCalledWith('second', {
      current: 'new', submission_hash: null, is_partial: true,
    }, expect.objectContaining({ timeout: expect.any(Number) }))
  })

  it('does not attach a late partial response to another form', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { previous: 'old' } })
    await vi.advanceTimersByTimeAsync(2000)
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    await manager.updateConfig(config('second'))
    request.resolve({ submission_hash: 'first-only' })
    await vi.advanceTimersByTimeAsync(0)
    expect(JSON.parse(localStorage.getItem(key)!)).toEqual({ submission_hash: 'first-only' })
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
    expect(manager.form.data()).toEqual({})
  })

  it.each(['initialize', 'updateConfig'])('uses the replacement draft hash after same-form %s', async action => {
    const form = { ...config(), auto_save: true }
    createManager(form)
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.setSubmissionHash('A')
    const replacement = { text: 'second', submission_hash: 'B' }
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(replacement))
    if (action === 'initialize') await manager.initialize()
    else await manager.updateConfig({ ...form })
    expect(manager.form.text).toBe('second')
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject(replacement)
  })

  it('starts syncing the replacement draft immediately and ignores the earlier response', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise).mockResolvedValueOnce({ submission_hash: 'B' })
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.setSubmissionHash('A')
    const previous = manager.partialSubmission.syncImmediately()
    const replacement = { text: 'second', submission_hash: 'B' }
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(replacement))
    await manager.initialize()
    const current = manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls[1][1]).toMatchObject(replacement)
    await current
    request.resolve({ submission_hash: 'A' })
    await previous
    expect(manager.pendingSubmission.get()).toEqual(replacement)
    expect(manager.partialSubmission.getSubmissionHash()).toBe('B')
  })

  it('keeps the first save in flight when reinitializing the same draft', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'same' } })
    manager.partialSubmission.syncImmediately()
    await manager.initialize()
    const finished = manager.submit()
    expect(submit).not.toHaveBeenCalled()
    request.resolve({ submission_hash: 'first' })
    await finished
    expect(submit.mock.calls[0][1].body).toMatchObject({ text: 'same', submission_hash: 'first' })
    expect(partial).toHaveBeenCalledOnce()
  })

  it('blocks partial and final writes when the editable response failed to load', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})
    vi.mocked(formsApi.submissions.get).mockRejectedValueOnce({ response: { status: 500 } })
    createManager({ ...config(), editable_submissions: true, auto_save: true })
    await manager.initialize({ submissionId: 'original' })
    manager.form.text = 'unloaded'
    await vi.advanceTimersByTimeAsync(3000)
    await expect(manager.submit({ submissionId: 'original' })).rejects.toBeTruthy()
    expect(await manager.nextPage()).toBe(false)
    expect(partial).not.toHaveBeenCalled()
    expect(submit).not.toHaveBeenCalled()
    expect(localStorage.getItem(manager.pendingSubmission.formPendingSubmissionKey.value)).toBeNull()
  })

  it('does not hydrate or sync a replacement form from a late editable submission', async () => {
    const load = Promise.withResolvers()
    vi.mocked(formsApi.submissions.get).mockReturnValueOnce(load.promise)
    createManager()
    const first = manager.initialize({ submissionId: 'old-submission' })
    await manager.updateConfig(config('second'), { deferBackgroundSync: true, defaultData: { current: 'new' } })
    load.resolve({ data: { previous: 'old' } })
    await first
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.form.data()).toEqual({ current: 'new' })
    expect(partial).not.toHaveBeenCalled()
  })

  it.each(['resolve', 'reject'])('ignores a late editable submission after a same-form restart (%s)', async (result) => {
    const load = Promise.withResolvers()
    vi.mocked(formsApi.submissions.get).mockReturnValueOnce(load.promise)
    createManager()
    const first = manager.initialize({ submissionId: 'old-submission' })
    await manager.restart()
    manager.form.text = 'new'
    if (result === 'resolve') load.resolve({ data: { text: 'old' } })
    else load.reject(new Error('old load failed'))
    await first
    expect(manager.form.data()).toEqual({ text: 'new' })
  })

  it('coalesces edits during a slow save and reuses the returned hash', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'start' } })
    await vi.advanceTimersByTimeAsync(2000)
    manager.form.text = 'updated'
    await vi.advanceTimersByTimeAsync(2500)
    expect(partial).toHaveBeenCalledOnce()
    request.resolve({ submission_hash: 'first-save' })
    await vi.advanceTimersByTimeAsync(0)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'updated', submission_hash: 'first-save' })
  })

  it.each(['unmount', 'switch'])('flushes the last nested edit to the original draft after a slow first save on %s', async (action) => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { rows: [['A']] }, urlParams: new URLSearchParams('utm_source=first') })
    await vi.advanceTimersByTimeAsync(2000)
    const rows = manager.form.rows
    rows[0][0] = 'B'
    if (action === 'unmount') wrapper.unmount()
    else await manager.updateConfig(config('second'), { deferBackgroundSync: true })
    rows[0][0] = 'C'
    request.resolve({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(5000)

    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[0][1].rows).toEqual([['A']])
    expect(partial).toHaveBeenLastCalledWith('first', {
      rows: [['B']], submission_hash: 'original', is_partial: true, tracking_parameters: { utm_source: 'first' },
    }, expect.any(Object))
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
  })

  it.each([null, 'existing'])('flushes changed answers after a rejected save using the available hash %s', async (hash) => {
    const request = Promise.withResolvers()
    const failure = new Error('partial failed')
    const report = vi.spyOn(console, 'error').mockImplementation(() => {})
    partial.mockReturnValueOnce(request.promise).mockRejectedValueOnce(failure)
    createManager()
    await manager.initialize({ defaultData: { text: 'A' } })
    if (hash) manager.partialSubmission.setSubmissionHash(hash)
    await vi.advanceTimersByTimeAsync(2000)
    manager.form.text = 'B'
    const stopped = manager.partialSubmission.stopSync()
    request.reject(failure)
    await stopped
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'B', submission_hash: hash })
    expect(report).toHaveBeenCalledTimes(2)
  })

  it('does not duplicate an unchanged in-flight save on stop', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'A' } })
    await vi.advanceTimersByTimeAsync(2000)
    const stopped = manager.partialSubmission.stopSync()
    request.resolve({ submission_hash: 'existing' })
    await stopped
    expect(partial).toHaveBeenCalledOnce()
  })

  it.each(['restart', 'switch back', 'unmount'])('cancels submit waiting on the first hash after %s', async (action) => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const first = config()
    createManager(first)
    await manager.initialize({ defaultData: { text: 'A' } })
    await vi.advanceTimersByTimeAsync(2000)
    const finished = manager.submit()
    if (action === 'restart') await manager.restart()
    if (action === 'switch back') {
      await manager.updateConfig(config('second'))
      await manager.updateConfig(first)
    }
    if (action === 'unmount') wrapper.unmount()
    manager.form.text = 'B'
    request.resolve({ submission_hash: 'obsolete' })
    await expect(finished).rejects.toThrow('Form is no longer active')
    expect(submit).not.toHaveBeenCalled()
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
    expect(window.postMessage).not.toHaveBeenCalled()
  })

  it('detaches an active partial save on restart and starts a fresh draft', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'A' } })
    manager.partialSubmission.setSubmissionHash('old')
    await vi.advanceTimersByTimeAsync(2000)
    await manager.restart()
    manager.form.text = 'B'
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'B', submission_hash: null })
    request.resolve({ submission_hash: 'old' })
    await vi.advanceTimersByTimeAsync(0)
    expect(manager.partialSubmission.getSubmissionHash()).toBe('draft')
    expect(partial).toHaveBeenCalledTimes(2)
  })

  it.each(['restart', 'switch'])('isolates both late 422 and success from the new request after %s', async (action) => {
    const first = Promise.withResolvers()
    const second = Promise.withResolvers()
    const third = Promise.withResolvers()
    submit.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise).mockReturnValueOnce(third.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'A' } })
    const replace = slug => action === 'restart' ? manager.restart() : manager.updateConfig(config(slug))
    const failed = manager.submit()
    await replace('second')
    expect(manager.form.busy).toBe(false)
    const succeeded = manager.submit()
    await replace('third')
    manager.form.text = 'B'
    const current = manager.submit()
    manager.form.errors.set('text', 'current error')
    const error = { response: { status: 422 }, data: { errors: { text: ['obsolete'] } } }
    first.reject(error)
    await expect(failed).rejects.toBe(error)
    expect(manager.form.errors.get('text')).toBe('current error')
    expect(manager.form.busy).toBe(true)
    second.resolve(success)
    await expect(succeeded).resolves.toEqual(success)
    expect(manager.form.busy).toBe(true)
    expect(manager.form.successful).toBe(false)
    expect(manager.form.recentlySuccessful).toBe(false)
    expect(manager.state.isProcessing).toBe(true)
    expect(manager.state.isSubmitted).toBe(false)
    expect(window.postMessage).not.toHaveBeenCalled()
    third.reject(error)
    await expect(current).rejects.toBe(error)
    expect(manager.form.errors.get('text')).toBe('obsolete')
    expect(manager.form.busy).toBe(false)
    expect(manager.state.isProcessing).toBe(false)
  })

  it('finishes the first partial request before completing the same record', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'start' } })
    await vi.advanceTimersByTimeAsync(2000)
    manager.form.text = 'done'
    window.dispatchEvent(new Event('beforeunload'))
    const finished = manager.submit()
    await vi.advanceTimersByTimeAsync(6000)
    expect(submit).not.toHaveBeenCalled()
    request.resolve({ submission_hash: 'in-flight' })
    await expect(finished).resolves.toEqual(success)
    expect(submit).toHaveBeenCalledExactlyOnceWith('/forms/first/answer', expect.objectContaining({
      body: expect.objectContaining({ text: 'done', submission_hash: 'in-flight' }),
    }))
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial).toHaveBeenCalledOnce()
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
    await manager.restart()
    manager.form.text = 'next answer'
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'next answer', submission_hash: null })
  })

  it('never restores a completed hash from a detached partial response or sends it with the next answer', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'A' } })
    manager.partialSubmission.setSubmissionHash('completed')
    await vi.advanceTimersByTimeAsync(2000)
    manager.form.text = 'final'
    const detached = manager.partialSubmission.stopSync({ skipFinalSync: true })
    await manager.submit()
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('completed')
    await manager.restart()
    manager.form.text = 'next answer'
    request.resolve({ submission_hash: 'completed' })
    await detached
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
    expect(manager.pendingSubmission.get()).not.toHaveProperty('submission_hash')
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'next answer', submission_hash: null })
  })

  it.each(['submit', 'sync', 'sibling'])('drops a metadata-only hash removed by the submitting tab before the first sync (%s)', async action => {
    createManager()
    await manager.initialize({ defaultData: { text: 'first tab' } })
    await manager.partialSubmission.syncImmediately()
    const first = manager
    const firstWrapper = wrapper
    createManager()
    await manager.initialize({ defaultData: { text: 'second tab' } })
    expect(manager.partialSubmission.getSubmissionHash()).toBe('draft')
    await first.submit()
    firstWrapper.unmount()
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('draft')
    if (action === 'submit') {
      await manager.submit()
      expect(submit.mock.calls[1][1].body.text).toBe('second tab')
      expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
      expect(partial).toHaveBeenCalledOnce()
      return
    }

    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const syncing = manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'second tab', submission_hash: null })
    if (action === 'sibling') {
      localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify({ submission_hash: 'other' }))
    }
    request.resolve({ submission_hash: 'replacement' })
    await syncing
    expect(manager.partialSubmission.getSubmissionHash()).toBe('replacement')
    const expected = action === 'sibling' ? 'other' : 'replacement'
    expect(manager.pendingSubmission.get()).toEqual({ submission_hash: expected })
    wrapper.unmount()
    createManager()
    await manager.initialize()
    expect(manager.partialSubmission.getSubmissionHash()).toBe(expected)
  })

  it('retries a rejected submission with the in-memory hash even without storage', async () => {
    const failure = new Error('Rejected')
    submit.mockRejectedValueOnce(failure)
    const denied = new DOMException('Storage denied', 'SecurityError')
    const report = vi.spyOn(console, 'error').mockImplementation(() => {})
    vi.spyOn(window, 'localStorage', 'get').mockImplementation(() => { throw denied })
    createManager()
    await manager.initialize({ defaultData: { text: 'answer' } })
    await vi.advanceTimersByTimeAsync(2000)
    expect(report).toHaveBeenCalledWith(denied)
    await expect(manager.submit()).rejects.toBe(failure)
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1].submission_hash).toBe('draft')
    await expect(manager.submit()).resolves.toEqual(success)
    expect(submit.mock.calls.map(([, options]) => options.body.submission_hash)).toEqual(['draft', 'draft'])
  })

  it('clears a stored draft after success even when the last partial save fails', async () => {
    const request = Promise.withResolvers()
    const failure = new Error('Partial failed')
    const report = vi.spyOn(console, 'error').mockImplementation(() => {})
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'answer' } })
    await vi.advanceTimersByTimeAsync(2000)
    partial.mockReturnValueOnce(request.promise)
    manager.form.text = 'updated'
    await vi.advanceTimersByTimeAsync(2100)
    const finished = manager.submit()
    request.reject(failure)
    await expect(finished).resolves.toEqual(success)
    expect(report).toHaveBeenCalledWith(failure)
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('draft')
    await vi.advanceTimersByTimeAsync(5000)
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(partial).toHaveBeenCalledTimes(2)
  })

  it('keeps the new form and its draft intact when the old form finishes', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'first' } })
    const finished = manager.submit()
    await vi.waitFor(() => expect(submit).toHaveBeenCalledOnce())
    await manager.updateConfig(config('second'), { defaultData: { text: 'second' } })
    manager.partialSubmission.setSubmissionHash('second-draft')
    request.resolve(success)
    await expect(finished).resolves.toEqual(success)
    expect(manager.state.isSubmitted).toBe(false)
    expect(manager.partialSubmission.getSubmissionHash()).toBe('second-draft')
    expect(window.postMessage).not.toHaveBeenCalled()
  })

  it('does not reuse a completed hash on the same URL after leaving during submission', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.setSubmissionHash('submitted')
    const finished = manager.submit()
    await vi.waitFor(() => expect(submit).toHaveBeenCalledOnce())
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('submitted')
    wrapper.unmount()
    request.resolve(success)
    await finished

    createManager()
    await manager.initialize({ defaultData: { text: 'fresh' } })
    expect(manager.partialSubmission.getSubmissionHash()).toBeNull()
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBeNull()
  })

  it('does not clear a remounted draft when a previous submit succeeds after unmount', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'first' } })
    const finished = manager.submit()
    const previous = manager
    wrapper.unmount()
    createManager()
    await manager.initialize({ defaultData: { text: 'second' } })
    manager.partialSubmission.setSubmissionHash('new-draft')
    request.resolve(success)
    await expect(finished).resolves.toEqual(success)
    expect(manager.pendingSubmission.getSubmissionHash()).toBe('new-draft')
    expect(previous.form.successful).toBe(false)
    expect(previous.state.isSubmitted).toBe(false)
    expect(window.postMessage).not.toHaveBeenCalled()
  })

  it('does not restart sync on a late rejection after unmount', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'answer' } })
    const finished = manager.submit()
    await vi.waitFor(() => expect(submit).toHaveBeenCalledOnce())
    wrapper.unmount()
    request.reject(new Error('Rejected'))
    await expect(finished).rejects.toThrow('Rejected')
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
  })

  it.each(['resolve', 'reject'])('ignores a late page validation after SDK reset (%s)', async (result) => {
    const old = Promise.withResolvers()
    const current = Promise.withResolvers()
    submit.mockReturnValueOnce(old.promise).mockReturnValueOnce(current.promise)
    createManager({ ...config(), properties: [
      { id: 'name', type: 'text' }, { id: 'break', type: 'nf-page-break' }, { id: 'email', type: 'email' },
    ] })
    await manager.initialize()
    const first = manager.nextPage()
    expect(submit.mock.calls[0][1].headers.Precognition).toBe(true)
    expect(submit.mock.calls[0][1]).not.toHaveProperty('isActive')
    await manager.restart()
    const second = manager.nextPage()
    manager.form.errors.set('name', 'current error')
    const report = vi.spyOn(console, 'error').mockImplementation(() => {})
    if (result === 'resolve') old.resolve({})
    else old.reject({ data: { errors: { name: ['old error'] } } })
    expect(await first).toBe(false)
    expect(report).not.toHaveBeenCalled()
    expect(manager.state.currentPage).toBe(0)
    expect(manager.state.isProcessing).toBe(true)
    expect(manager.form.busy).toBe(true)
    expect(manager.form.successful).toBe(false)
    expect(manager.form.errors.get('name')).toBe('current error')
    current.resolve({})
    expect(await second).toBe(true)
    expect(manager.state.currentPage).toBe(1)
    expect(manager.state.isProcessing).toBe(false)
  })

  async function resetFromSdk() {
    const sdkForm = new OpnFormLocalSDK()._registerForm('first', { formManager: manager })
    expect(sdkForm.reset()).toBe(true)
    await nextTick()
  }

  async function preparePayment(options = {}, paymentOptions = {}, laterFields = []) {
    const block = { id: 'payment', type: 'payment', provider: 'stripe', required: true, ...paymentOptions }
    createManager({ ...config(), ...options, properties: [
      block, { id: 'break', type: 'nf-page-break' }, { id: 'email', type: 'email' }, ...laterFields,
    ] })
    await manager.initialize()
    return mockStripe(block)
  }

  function mockStripe(block) {
    const elements = manager.payment.getPaymentData(block).stripeElements
    const confirmCardPayment = vi.fn().mockResolvedValue({ paymentIntent: { id: 'pi_current', status: 'succeeded' } })
    elements.setStripeInstance({ confirmCardPayment, createToken: vi.fn() })
    elements.setCardElement({ _empty: false })
    elements.setBillingDetails({ name: 'Test', email: 'test@example.test' })
    const createIntent = vi.mocked(formsApi.stripe.createPaymentIntent)
    createIntent.mockResolvedValue({ type: 'success', intent: { id: 'pi_current', secret: 'fake_secret' } })
    return { elements, createIntent, confirmCardPayment }
  }

  it.each([true, false])('recovers a signed payment after the final response is lost with autosave %s', async autoSave => {
    const { createIntent, confirmCardPayment } = await preparePayment({
      auto_save: autoSave, enable_partial_submissions: true,
    }, { amount: 10, currency: 'USD' })
    const form = manager.config.value
    createIntent.mockResolvedValueOnce({
      type: 'success', intent: { id: 'pi_current', secret: 'fake_secret', retry_token: 'checkout-retry' },
    })
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'succeeded', amount: 1000, currency: 'usd' },
    })
    manager.partialSubmission.setSubmissionHash('finished-draft')
    manager.form.email = 'respondent@example.test'
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    expect(submit.mock.calls[0][1].body).toMatchObject({
      submission_hash: 'finished-draft', payment: 'pi_current', stripe_payment_retry_token: 'checkout-retry',
    })
    expect(JSON.stringify([sessionStorage, localStorage])).not.toContain('fake_secret')
    expect(JSON.stringify(sessionStorage)).not.toContain('finished-draft')
    if (!autoSave) expect(JSON.stringify(sessionStorage)).not.toContain('respondent@example.test')

    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    createIntent.mockResolvedValueOnce({ receipt: { recovered: true, redirect: false, completion_time: 12 } })
    await expect(manager.recoverPendingSubmission()).resolves.toMatchObject({ recovered: true })
    expect(createIntent).toHaveBeenLastCalledWith('first', {
      retry: { intent: 'pi_current', token: 'checkout-retry', receipt: true },
    })
    expect(manager.state.paymentRecovery).toBeNull()
    expect(manager.state.isSubmitted).toBe(true)
    expect(manager.pendingSubmission.getPaymentRetry()).toBeNull()
    expect(manager.pendingSubmission.getPaymentReceipt()).toBeNull()
    expect(JSON.stringify([sessionStorage, localStorage])).not.toContain('checkout-retry')
    expect(JSON.stringify(vi.mocked(window.postMessage).mock.calls)).not.toContain('checkout-retry')
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    expect(submit).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('keeps the amount of a signed checkout resumed after an interrupted confirmation', async () => {
    const { createIntent, confirmCardPayment } = await preparePayment({
      auto_save: true, enable_partial_submissions: false,
    }, { amount: '<span mention="true" mention-field-id="total">Total</span>', currency: 'USD' },
    [{ id: 'total', type: 'number', prefill: 10 }])
    const form = manager.config.value
    createIntent.mockResolvedValueOnce({
      type: 'success', intent: { id: 'pi_current', secret: 'fake_secret', retry_token: 'checkout-retry' },
    })
    confirmCardPayment.mockRejectedValueOnce(new Error('interrupted'))
    await expect(manager.submit()).rejects.toThrow()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    createIntent.mockResolvedValueOnce({
      type: 'success',
      intent: { id: 'pi_current', status: 'succeeded', amount: 1000, currency: 'usd', retry_token: 'checkout-retry' },
    })
    expect(await manager.nextPage()).toBe(true)
    expect(manager.payment.receipt).toMatchObject({ id: 'pi_current', amount: 1000, currency: 'usd' })
    manager.form.total = 11
    await expect(manager.submit()).rejects.toThrow('amount')
    manager.form.total = 10
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(submit.mock.calls[0][1].body).toMatchObject({
      payment: 'pi_current', stripe_payment_retry_token: 'checkout-retry', total: 10,
    })
    expect(manager.form.data()).not.toHaveProperty('stripe_payment_retry_token')
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([true, false])('does not rehydrate a declined payment after the server requests a retry (resume %s)', async resume => {
    const { createIntent, confirmCardPayment } = await preparePayment({
      auto_save: true, enable_partial_submissions: true,
    }, { amount: 10, currency: 'USD' })
    const form = manager.config.value
    createIntent.mockResolvedValueOnce({
      type: 'success', intent: { id: 'pi_current', secret: 'fake_secret', retry_token: 'checkout-retry' },
    })
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'processing', amount: 1000, currency: 'usd' },
    })
    manager.form.email = 'respondent@example.test'
    const rejected = Object.assign(new Error('Payment not completed'), {
      status: 422, data: { payment_retry: { field: 'payment', intent: 'pi_current', resume } },
    })
    submit.mockRejectedValueOnce(rejected)
    await expect(manager.submit()).rejects.toThrow('Payment not completed')
    expect(manager.form.payment).toBeFalsy()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).not.toBe('available')
    expect(manager.form.email).toBe('respondent@example.test')
    expect(manager.form.payment).toBeFalsy()
    expect(manager.payment.receipt).toBeFalsy()
    expect(manager.payment.hasSignedCheckout()).toBe(resume)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  async function payPrefilledTotal(auto_save = true, intent = 'pi_current') {
    const stripe = await preparePayment({ auto_save }, {
      amount: '<span mention="true" mention-field-id="total">Total</span>', currency: 'USD',
    }, [{ type: 'number', id: 'total', prefill: 10 }])
    stripe.confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: intent, status: 'succeeded', amount: 1000, currency: 'usd' },
    })
    expect(manager.form.total).toBe(10)
    expect(await manager.nextPage()).toBe(true)
    expect(manager.state.currentPage).toBe(1)
    return { ...stripe, form: manager.config.value }
  }

  function refuseDraftWrites(key, sessionFull = false, capacity = 0) {
    const setItem = Storage.prototype.setItem
    return vi.spyOn(Storage.prototype, 'setItem').mockImplementation(function (this: Storage, k, value) {
      if ((this === localStorage && k === key && value.length > capacity) || (sessionFull && this === sessionStorage)) {
        throw new DOMException('Full', 'QuotaExceededError')
      }
      setItem.call(this, k, value)
    })
  }

  it.each(['sibling', 'quota', 'both stores full'])('recovers a failed paid autosave before final submit (%s)', async failure => {
    const { createIntent, confirmCardPayment } = await preparePayment({ auto_save: true }, { amount: 10, currency: 'USD' })
    const form = manager.config.value
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    manager.form.email = 'payer@example.test'
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('shared')
    if (failure === 'sibling') {
      localStorage.setItem(key, JSON.stringify({ email: 'sibling@example.test', submission_hash: 'shared' }))
    } else {
      refuseDraftWrites(key, failure === 'both stores full')
    }
    const other = localStorage.getItem(key)
    const intent = 'pi_autosave_' + failure.replaceAll(' ', '_')
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded', amount: 1000, currency: 'usd' } })
    expect(await manager.nextPage()).toBe(true)
    expect(JSON.stringify([sessionStorage, history.state])).toContain(intent)
    await vi.advanceTimersByTimeAsync(1050)
    manager.form.email = 'corrected@example.test'
    await vi.advanceTimersByTimeAsync(1050)
    expect(localStorage.getItem(key)).toBe(other)
    const backup = JSON.stringify([sessionStorage, history.state])
    expect(backup).toContain(intent)
    expect(backup).not.toMatch(/shared|fake_secret/)
    await reloadPaidForm(form)
    expect(manager.form.email).toBe('corrected@example.test')
    expect(manager.payment.receipt).toEqual({ id: intent, amount: 1000, currency: 'usd', status: 'succeeded' })
    partial.mockClear()
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    expect(manager.partialSubmission.getSubmissionHash()).toBeNull()
    await manager.submit()
    expect(submit.mock.calls.at(-1)[1].body).not.toHaveProperty('submission_hash')
    expect(localStorage.getItem(key)).toBe(other)
    expect(JSON.stringify([sessionStorage, history.state])).not.toContain(intent)
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['submit', 'autosave', 'autosave after 422'])('retires the failed autosave backup on a successful %s', async action => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true })
    const receipts = () => Object.keys(sessionStorage).filter(key => key.endsWith(':pi_current'))
    const writes = refuseDraftWrites(manager.pendingSubmission.formPendingSubmissionKey.value)
    expect(await manager.nextPage()).toBe(true)
    await vi.advanceTimersByTimeAsync(1100)
    expect(receipts()).toHaveLength(1)
    if (action === 'autosave after 422') {
      submit.mockRejectedValueOnce({ status: 422 })
      await expect(manager.submit()).rejects.toMatchObject({ status: 422 })
      expect(receipts()).toHaveLength(1)
    }
    writes.mockRestore()
    manager.form.email = 'latest@example.test'
    if (action === 'submit') {
      await manager.submit()
      expect(submit.mock.calls.at(-1)[1].body).toMatchObject({ email: 'latest@example.test', payment: 'pi_current' })
    } else {
      await vi.advanceTimersByTimeAsync(1100)
      expect(manager.pendingSubmission.get()).toMatchObject({ email: 'latest@example.test', payment: 'pi_current' })
    }
    expect(receipts()).toHaveLength(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('keeps an embedded draft private and reuses it across an interrupted submit', async () => {
    const url = location.href
    const state = history.state
    try {
      history.replaceState(state, '', '/forms/first?_sdkToken=x&_sdkParentOrigin=https%3A%2F%2Fshop.example.test')
      const { confirmCardPayment } = await preparePayment({ auto_save: true })
      const form = manager.config.value
      confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: 'pi_embedded_backup', status: 'processing' } })
      refuseDraftWrites(manager.pendingSubmission.formPendingSubmissionKey.value)
      expect(await manager.nextPage()).toBe(true)
      expect(JSON.stringify(sessionStorage)).not.toContain('pi_embedded_backup')
      expect(JSON.stringify(history.state)).toContain('pi_embedded_backup')
      manager.form.email = 'posted@example.test'
      submit.mockRejectedValueOnce(new Error('offline'))
      await expect(manager.submit()).rejects.toThrow('offline')
      await reloadPaidForm(form)
      expect(manager.form.email).toBe('posted@example.test')
      await vi.advanceTimersByTimeAsync(3000)
      expect(partial).not.toHaveBeenCalled()
      await manager.submit()
      expect(JSON.stringify([sessionStorage, history.state])).not.toContain('pi_embedded_backup')
      expect(confirmCardPayment).toHaveBeenCalledOnce()
    } finally {
      history.replaceState(state, '', url)
    }
  })

  it('keeps the paid answers in memory when the trailing autosave exceeds local storage quota', async () => {
    const { createIntent, confirmCardPayment } = await payPrefilledTotal()
    const saved = manager.pendingSubmission.get()
    expect(saved).toMatchObject({ total: 10, payment: 'pi_current' })
    refuseDraftWrites(manager.pendingSubmission.formPendingSubmissionKey.value)
    manager.form.email = 'paid@example.test'
    await manager.initialize()
    expect(manager.pendingSubmission.get()).toEqual(saved)
    expect(manager.form.data()).toMatchObject({ email: 'paid@example.test', payment: 'pi_current', total: 10 })
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('clears the last persisted paid draft after an autosave exceeds local storage quota', async () => {
    const { form } = await payPrefilledTotal()
    manager.form.email = 'old@example.test'
    manager.pendingSubmission.saveDraft()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    expect(localStorage.getItem(key)).toContain('pi_current')

    refuseDraftWrites(key)
    manager.form.email = 'corrected@example.test'
    manager.pendingSubmission.saveDraft()
    expect(localStorage.getItem(key)).toContain('old@example.test')
    await manager.submit()
    expect(localStorage.getItem(key)).toBeNull()

    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.payment).toBeFalsy()
  })

  it.each(['discard', 'resume then discard', 'sibling edit', 'sibling payment', 'history'])('abandons only the last owned copy of a paid draft after a quota failure (%s)', async action => {
    const { form, confirmCardPayment } = await payPrefilledTotal()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    manager.form.email = 'old@example.test'
    manager.pendingSubmission.saveDraft()
    const saved = manager.pendingSubmission.get()
    expect(saved).toMatchObject({ email: 'old@example.test', payment: 'pi_current' })
    const writes = refuseDraftWrites(key, action === 'history')
    manager.form.email = 'corrected@example.test'
    manager.pendingSubmission.saveDraft()
    wrapper.unmount()
    writes.mockRestore()
    expect(manager.pendingSubmission.get()).toEqual(saved)

    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('available')
    if (action === 'resume then discard') {
      manager.resumePayment()
      expect(manager.form.email).toBe('corrected@example.test')
    }
    const sibling = action.startsWith('sibling')
    const intent = action === 'sibling payment' ? 'pi_other' : 'pi_current'
    const replacement = {
      ...saved, email: 'other@example.test', payment: intent, stripe_payment_intent_id: intent,
      [draftReceipt]: { ...saved[draftReceipt], id: intent },
    }
    if (sibling) localStorage.setItem(key, serializeDraft(replacement))
    await manager.restart()
    expect(manager.form.payment).toBeFalsy()
    expect(JSON.stringify([sessionStorage, history.state])).not.toContain('pi_current')
    if (sibling) expect(manager.pendingSubmission.get()).toEqual(replacement)
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBeNull()
    if (sibling) {
      expect(manager.form.email).toBe('other@example.test')
      expect(manager.form.payment).toBe(intent)
    } else {
      expect(manager.form.payment).toBeFalsy()
      expect(manager.form.email).toBeFalsy()
      expect(manager.form.stripe_payment_intent_id).toBeFalsy()
    }
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['owned', 'sibling before hash', 'sibling after hash'])('keeps the private backup tied to the last owned draft when a smaller hash write fits (%s)', async action => {
    const { form } = await payPrefilledTotal()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    manager.form.email = 'old@example.test'
    manager.pendingSubmission.saveDraft()
    const pending = Promise.withResolvers()
    partial.mockReturnValueOnce(pending.promise)
    const sync = manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBeNull()

    const original = manager.pendingSubmission.get()
    const sibling = serializeDraft({ ...original, submission_hash: 'sibling' })
    const writes = refuseDraftWrites(key, false, serializeDraft(original).length + 100)
    manager.form.email = 'a'.repeat(200) + '@example.test'
    await nextTick()
    manager.pendingSubmission.saveDraft()
    expect(manager.pendingSubmission.get()).toEqual(original)
    if (action === 'sibling before hash') localStorage.setItem(key, sibling)
    pending.resolve({ submission_hash: 'first' })
    await sync
    if (action !== 'sibling before hash') expect(manager.pendingSubmission.get()).toEqual({ ...original, submission_hash: 'first' })
    if (action === 'sibling after hash') localStorage.setItem(key, sibling)
    wrapper.unmount()
    writes.mockRestore()

    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('available')
    await manager.restart()
    if (action === 'owned') expect(manager.pendingSubmission.get()).toEqual({ total: 10 })
    else expect(localStorage.getItem(key)).toBe(sibling)
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.payment || null).toBe(action === 'owned' ? null : 'pi_current')
  })

  it('restores a text answer named _stripeReceipt from an existing draft', async () => {
    createManager({ ...config(), auto_save: true, properties: [{ type: 'text', id: '_stripeReceipt' }] })
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify({ _stripeReceipt: 'answer' }))
    await manager.initialize()
    expect(manager.form._stripeReceipt).toBe('answer')
    expect(manager.payment.receipt).toBeNull()
    await manager.submit()
    expect(submit.mock.calls[0][1].body._stripeReceipt).toBe('answer')
  })

  it.each(['text', 'payment'])('keeps the %s field named _stripeReceipt across paid autosave and iframe recovery', async type => {
    const url = location.href
    const state = history.state
    try {
      history.replaceState(state, '', '/forms/first?_sdkToken=x&_sdkParentOrigin=https%3A%2F%2Fshop.example.test')
      const intent = 'pi_collision_' + type
      const paymentId = type === 'payment' ? '_stripeReceipt' : 'payment'
      const fields = type === 'text' ? [{ type, id: '_stripeReceipt' }] : []
      const { confirmCardPayment } = await preparePayment({ auto_save: true }, { id: paymentId, amount: 10, currency: 'USD' }, fields)
      const form = manager.config.value
      const answer = type === 'text' ? 'answer' : intent
      confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded', amount: 1000, currency: 'usd' } })
      expect(await manager.nextPage()).toBe(true)
      if (type === 'text') manager.form._stripeReceipt = answer
      manager.pendingSubmission.saveDraft()
      wrapper.unmount()
      createManager(form)
      await manager.initialize()
      expect(manager.form._stripeReceipt).toBe(answer)
      expect(manager.payment.receipt).toEqual({ id: intent, amount: 1000, currency: 'usd', status: 'succeeded' })
      expect(await manager.nextPage()).toBe(true)
      submit.mockRejectedValueOnce({ status: 422 })
      await expect(manager.submit()).rejects.toMatchObject({ status: 422 })
      await reloadPaidForm(form)
      await manager.submit()
      expect(submit).toHaveBeenCalledTimes(2)
      for (const [, request] of submit.mock.calls) {
        expect(request.body).toMatchObject({ _stripeReceipt: answer, [paymentId]: intent })
      }
      expect(confirmCardPayment).toHaveBeenCalledOnce()
    } finally {
      history.replaceState(state, '', url)
    }
  })

  it.each(['text', 'payment'])('keeps the submitted payment on an authorized edit with stripe_payment_intent_id as %s', async type => {
    const paymentId = type === 'payment' ? 'stripe_payment_intent_id' : 'charge'
    const fields = type === 'text' ? [{ id: 'stripe_payment_intent_id', type }] : []
    const { confirmCardPayment } = await preparePayment({ auto_save: true, editable_submissions: true, enable_partial_submissions: false },
      { id: paymentId, amount: 10, currency: 'USD' }, fields)
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    if (type === 'text') manager.form.stripe_payment_intent_id = 'not a payment'
    await manager.submit()
    const original = submit.mock.calls[0][1].body
    expect(original[paymentId]).toBe('pi_current')
    wrapper.unmount()

    const data = { [paymentId]: original[paymentId], stripe_payment_intent_id: original.stripe_payment_intent_id }
    vi.mocked(formsApi.submissions.get).mockResolvedValueOnce({ data })
    createManager(form)
    await manager.initialize({ submissionId: 'complete' })
    manager.form.email = 'edited@example.test'
    await vi.advanceTimersByTimeAsync(1500)
    expect(manager.form[paymentId]).toBe('pi_current')
    expect(await manager.nextPage()).toBe(true)
    await expect(manager.submit({ submissionId: 'different' })).rejects.toThrow('Payment already submitted')
    await manager.submit(type === 'text' ? { submissionId: 'complete' } : {})
    expect(submit.mock.calls[1][1].body).toMatchObject({ ...data, email: 'edited@example.test', submission_id: 'complete' })
    expect(confirmCardPayment).toHaveBeenCalledOnce()

    await manager.restart()
    manager.form.update({ ...data, submission_id: 'complete' })
    await expect(manager.submit()).rejects.toThrow('Payment already submitted')
    expect(submit).toHaveBeenCalledTimes(2)
  })

  it.each(['stripe_payment_intent_id', 'payment_status'])('keeps the answer to %s separate from a different payment block', async field => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true, enable_partial_submissions: false },
      { id: 'payment', amount: 10, currency: 'USD' }, [{ id: field, type: 'text' }])
    const form = manager.config.value
    const receipt = { id: 'pi_distinct', status: 'succeeded', amount: 1000, currency: 'usd' }
    manager.form[field] = 'Prefilled'
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: receipt })
    expect(await manager.nextPage()).toBe(true)
    expect(manager.form[field]).toBe('Prefilled')
    manager.form[field] = 'En attente'
    manager.pendingSubmission.saveDraft()
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    await reloadPaidForm(form)
    expect(manager.form[field]).toBe('En attente')
    expect(manager.payment.receipt).toEqual(receipt)
    await manager.submit()
    expect(submit).toHaveBeenCalledTimes(2)
    for (const [, request] of submit.mock.calls) {
      expect(request.body).toMatchObject({ payment: receipt.id, [field]: 'En attente' })
    }
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['succeeded', 'processing'])('recovers a %s payment with a block named payment_status after a network failure', async status => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true, enable_partial_submissions: false }, { id: 'payment_status', amount: 10, currency: 'USD' })
    const form = manager.config.value
    const id = 'pi_status_' + status
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id, status, amount: 1000, currency: 'usd' } })
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'paid@example.test'
    manager.pendingSubmission.saveDraft()
    expect(manager.pendingSubmission.get().payment_status).toBe(id)
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    await reloadPaidForm(form)
    expect(manager.form.email).toBe('paid@example.test')
    expect(manager.payment.receipt.status).toBe(status)
    await manager.submit()
    expect(submit).toHaveBeenCalledTimes(2)
    for (const [, request] of submit.mock.calls) {
      expect(request.body).toMatchObject({ payment_status: id, stripe_payment_intent_id: id })
    }
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['ordinary answer', 'pi_ordinary'])('keeps a text field named stripe_payment_intent_id editable after a failed submit (%s)', async answer => {
    const form = { ...config(), auto_save: true, properties: [{ type: 'text', id: 'stripe_payment_intent_id' }] }
    createManager(form)
    await manager.initialize()
    manager.form.stripe_payment_intent_id = answer
    manager.pendingSubmission.saveDraft()
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    expect(manager.pendingSubmission.get().stripe_payment_intent_id).toBe(answer)
    manager.form.stripe_payment_intent_id += ' edited'
    await vi.advanceTimersByTimeAsync(2200)
    expect(partial.mock.calls.at(-1)[1].stripe_payment_intent_id).toBe(answer + ' edited')
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.stripe_payment_intent_id).toBe(answer + ' edited')
    expect(manager.payment.receipt).toBeNull()
    await manager.submit()
    expect(submit.mock.calls.at(-1)[1].body.stripe_payment_intent_id).toBe(answer + ' edited')
  })

  async function reloadPaidForm(form) {
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('available')
    manager.resumePayment()
    expect(await manager.nextPage()).toBe(true)
  }

  it.each(['', '  ', null])('accepts a paid fallback for a cleared optional amount (%j) on a later page', async value => {
    const { createIntent, confirmCardPayment } = await preparePayment({}, {
      amount: '<span mention="true" mention-field-id="total" mention-fallback="10">Total</span>', currency: 'EUR',
    }, [{ type: 'number', id: 'total' }])
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'succeeded', amount: 1000, currency: 'eur' },
    })
    manager.form.total = value
    expect(await manager.nextPage()).toBe(true)
    expect(manager.state.currentPage).toBe(1)
    manager.form.total = 0
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).not.toHaveBeenCalled()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = value
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['initialize', 'updateConfig'])('saves confirmation immediately and keeps trailing edits on %s', async action => {
    const { form, createIntent, confirmCardPayment } = await payPrefilledTotal()
    manager.form.email = 'later@example.test'
    await nextTick()
    const draft = manager.pendingSubmission.get()
    expect(draft).toMatchObject({ total: 10, payment: 'pi_current' })
    expect(draft).not.toHaveProperty('email')
    if (action === 'initialize') await manager.initialize()
    else await manager.updateConfig({ ...form })
    expect(manager.form.email).toBe('later@example.test')
    expect(manager.form.data()).toMatchObject({ payment: 'pi_current', stripe_payment_intent_id: 'pi_current', total: 10 })
    expect(manager.payment.receipt).toEqual({ id: 'pi_current', amount: 1000, currency: 'usd', status: 'succeeded' })
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('does not apply the previous receipt to a replacement unpaid draft', async () => {
    await payPrefilledTotal()
    const replacement = { total: 20, submission_hash: 'new' }
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(replacement))
    await manager.initialize()
    expect(manager.form.total).toBe(20)
    expect(manager.payment.receipt).toBeNull()
    expect(manager.pendingSubmission.get()).toEqual(replacement)
  })

  it('flushes the verified receipt before switching forms during the autosave delay', async () => {
    const { form, createIntent, confirmCardPayment } = await payPrefilledTotal()
    manager.form.email = 'later@example.test'
    await nextTick()
    await manager.updateConfig(config('other'))
    expect(manager.payment.receipt).toBeNull()
    await manager.updateConfig(form)
    expect(manager.form.email).toBe('later@example.test')
    expect(manager.payment.receipt).toEqual({ id: 'pi_current', amount: 1000, currency: 'usd', status: 'succeeded' })
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([
    { separator: '<br>', total: 10, other: 20 },
    { separator: '<p></p>', total: 10, other: 20 },
    { separator: '<div> </div>', total: 10, other: 20 },
    { separator: '<br>', total: 0, other: 10 },
    { separator: '<br>', total: '<p>10</p><p>20</p>', other: 30 },
  ])('submits the first payable line for $total $separator $other', async ({ separator, total, other }) => {
    const { createIntent, confirmCardPayment } = await preparePayment({}, {
      amount: '<span mention="true" mention-field-id="total">Total</span>' + separator
        + '<span mention="true" mention-field-id="other">Other</span>', currency: 'EUR',
    }, [{ type: 'text', id: 'total', prefill: total }, { type: 'number', id: 'other', prefill: other }])
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'succeeded', amount: 1000, currency: 'eur' },
    })
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([
    { type: 'matrix', total: { Tarif: '10' }, changed: { Tarif: '20' } },
    { type: 'multi_select', total: ['10', '20'], changed: ['20', '10'] },
    { type: 'select', total: '10', changed: '20' },
  ])('rechecks the raw $type answer on the page after payment', async ({ type, total, changed }) => {
    const { createIntent, confirmCardPayment } = await preparePayment({}, {
      amount: '<span mention="true" mention-field-id="total">Total</span>', currency: 'EUR',
    }, [{ type, id: 'total' }])
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'succeeded', amount: 1000, currency: 'eur' },
    })
    manager.form.total = total
    expect(await manager.nextPage()).toBe(true)
    expect(createIntent.mock.calls[0][1].submission_data.total).toEqual(total)
    manager.form.total = changed
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).not.toHaveBeenCalled()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = total
    await manager.submit()
    expect(submit.mock.calls[0][1].body.total).toEqual(total)
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('lets the respondent return to the later price field while still checking the total on submit', async () => {
    const { createIntent, confirmCardPayment } = await payPrefilledTotal()
    manager.form.total = 20
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(manager.state.currentPage).toBe(0)
    expect(await manager.nextPage()).toBe(true)
    expect(manager.state.currentPage).toBe(1)
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).not.toHaveBeenCalled()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(submit.mock.calls[0][1].body).toMatchObject({ payment: 'pi_current', total: 10 })
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['retry', 'reload'])('keeps an interrupted payment isolated after a local error on %s', async action => {
    const { createIntent, confirmCardPayment, form } = await payPrefilledTotal()
    manager.partialSubmission.setSubmissionHash('retired')
    submit.mockRejectedValueOnce(new Error('interrupted'))
    await expect(manager.submit()).rejects.toThrow('interrupted')
    if (action === 'reload') {
      await reloadPaidForm(form)
    }
    manager.form.total = 20
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    manager.form.email = 'private@example.test'
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.pendingSubmission.get()).toEqual({})
    manager.startBackgroundSync()
    window.dispatchEvent(new Event('beforeunload'))
    expect(partial).not.toHaveBeenCalled()
    expect(submit).toHaveBeenCalledOnce()
    expect(sessionStorage.length).toBe(1)

    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    await manager.submit()
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
    expect(sessionStorage.length).toBe(0)
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['first hash', 'new draft', 'changed answers', 'replacement after restore'])('adopts the snapshot actually restored during deferred hydration (%s)', async kind => {
    createManager({ ...config(), auto_save: true })
    const pending = manager.pendingSubmission
    const key = pending.formPendingSubmissionKey.value
    if (kind !== 'new draft') localStorage.setItem(key, JSON.stringify({ email: 'original@example.test' }))
    pending.pauseAutosave()
    await manager.initialize({ skipPendingSubmission: true, deferBackgroundSync: true })

    const email = kind === 'changed answers' ? 'edited@example.test' : 'original@example.test'
    localStorage.setItem(key, JSON.stringify({ email, submission_hash: 'first' }))
    expect(manager.restorePendingSubmission()).toBe(true)
    const replacement = { email: 'other@example.test', submission_hash: 'other' }
    const replaced = kind === 'replacement after restore'
    if (replaced) localStorage.setItem(key, JSON.stringify(replacement))
    manager.startBackgroundSync()
    expect(manager.form.email).toBe(email)
    expect(manager.form.data()).not.toHaveProperty('submission_hash')
    await manager.submit()
    const body = submit.mock.calls[0][1].body
    expect(body.email).toBe(email)
    if (replaced) expect(body).not.toHaveProperty('submission_hash')
    else expect(body.submission_hash).toBe('first')
    expect(JSON.parse(localStorage.getItem(key) ?? 'null')).toEqual(replaced ? replacement : null)
  })

  it.each(['active', 'unmounted'])('restores a verifiable paid draft after a 422 while %s', async action => {
    const { createIntent, confirmCardPayment, form } = await payPrefilledTotal()
    if (action === 'active') {
      submit.mockRejectedValueOnce(new Error('interrupted'))
      await expect(manager.submit()).rejects.toThrow('interrupted')
      await reloadPaidForm(form)
      submit.mockClear()
    }
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const result = manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    if (action === 'unmounted') wrapper.unmount()
    const error = { response: { status: 422 } }
    request.reject(error)
    await expect(result).rejects.toBe(error)
    if (action === 'active') {
      manager.form.email = 'fixed@example.test'
      await vi.advanceTimersByTimeAsync(2500)
      expect(partial).toHaveBeenCalledOnce()
      expect(partial.mock.calls[0][1]).not.toHaveProperty('_stripeReceipt')
      wrapper.unmount()
    }

    createManager(form)
    if (action === 'active') {
      manager.pendingSubmission.pauseAutosave()
      await manager.initialize({ skipPendingSubmission: true, deferBackgroundSync: true })
      expect(manager.restorePendingSubmission()).toBe(true)
      manager.startBackgroundSync()
      expect(manager.form.email).toBe('fixed@example.test')
    } else {
      await manager.initialize()
    }
    expect(manager.state.paymentRecovery).toBeNull()
    expect(manager.form.data()).not.toHaveProperty('_stripeReceipt')
    expect(manager.payment.receipt).toEqual({ id: 'pi_current', amount: 1000, currency: 'usd', status: 'succeeded' })
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 20
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).toHaveBeenCalledOnce()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    await manager.submit()
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('_stripeReceipt')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['missing', 'unrelated'])('blocks a paid dynamic draft with a %s receipt after reload', async kind => {
    const { createIntent, confirmCardPayment, form } = await payPrefilledTotal()
    submit.mockRejectedValueOnce({ status: 422 })
    await expect(manager.submit()).rejects.toMatchObject({ status: 422 })
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    wrapper.unmount()
    const draft = parseDraft(localStorage.getItem(key)!)
    if (kind === 'missing') delete draft[draftReceipt]
    else draft[draftReceipt].id = 'pi_other'
    localStorage.setItem(key, serializeDraft(draft))

    createManager(form)
    await manager.initialize()
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([
    { auto_save: true, enable_partial_submissions: true },
    { auto_save: true, enable_partial_submissions: false },
    { auto_save: false, enable_partial_submissions: true },
  ])('recovers a confirmed Stripe payment after losing the final response ($auto_save, $enable_partial_submissions)', async options => {
    const { createIntent, confirmCardPayment } = await preparePayment(options)
    const form = manager.config.value
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    manager.form.email = 'respondent@example.test'
    if (options.enable_partial_submissions) manager.partialSubmission.setSubmissionHash('retired')
    const finished = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    expect(submit.mock.calls[0][1].body.payment).toBe('pi_current')
    expect(manager.pendingSubmission.get()).toEqual({})
    const record = sessionStorage.getItem(sessionStorage.key(0)!)
    expect(record).toContain('pi_current')
    expect(record).not.toContain('fake_secret')
    expect(record).not.toContain('retired')
    if (!options.auto_save) expect(record).not.toContain('respondent@example.test')
    wrapper.unmount()
    request.reject(new Error('interrupted'))
    await expect(finished).rejects.toThrow('interrupted')

    createManager(form)
    await manager.initialize({ skipPendingSubmission: true, deferBackgroundSync: true })
    manager.restorePendingSubmission()
    manager.startBackgroundSync()
    expect(manager.state.paymentRecovery).toBe('available')
    expect(manager.form.payment).toBeFalsy()
    await expect(manager.submit()).rejects.toBe('Processing')
    manager.resumePayment()
    expect(manager.form.payment).toBe('pi_current')
    if (options.auto_save) expect(manager.form.email).toBe('respondent@example.test')
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    expect(manager.pendingSubmission.get()).toEqual({})
    await manager.submit()
    expect(submit.mock.calls[1][1].body).toMatchObject({ payment: 'pi_current', stripe_payment_intent_id: 'pi_current' })
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    expect(sessionStorage.length).toBe(0)
    await manager.restart()
    expect(manager.form.payment).toBeFalsy()
    expect(manager.state.paymentRecovery).toBeNull()
  })

  it.each(['interrupted', 'pending'])('recovers only the same SDK payment context after create rotates the token (%s)', async outcome => {
    const original = location.href
    const widget = (token, parent = 'shop', order = 'one') =>
      `/forms/first?order=${order}&_sdkToken=${token}&_sdkParentOrigin=https%3A%2F%2F${parent}.example.test#checkout`
    try {
      history.replaceState(history.state, '', widget('original-token'))
      const { createIntent, confirmCardPayment } = await preparePayment({ auto_save: true })
      const form = manager.config.value
      const draftKey = manager.pendingSubmission.formPendingSubmissionKey.value
      manager.form.email = 'private@example.test'
      confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: 'pi_rotation_' + outcome, status: 'processing' } })
      const request = Promise.withResolvers()
      submit.mockReturnValueOnce(request.promise)
      const finished = manager.submit()
      await vi.advanceTimersByTimeAsync(0)
      expect(submit).toHaveBeenCalledOnce()
      wrapper.unmount()
      if (outcome === 'interrupted') {
        request.reject(new Error('interrupted'))
        await expect(finished).rejects.toThrow('interrupted')
      }

      for (const url of [widget('new', 'other'), widget('new', 'shop', 'two'), widget('new').replace('#checkout', '#other')]) {
        history.replaceState(history.state, '', url)
        createManager(form)
        await manager.initialize()
        expect(manager.state.paymentRecovery).toBeNull()
        expect(manager.form.email).toBeFalsy()
        wrapper.unmount()
      }

      history.replaceState(history.state, '', widget('new-token'))
      const onRecoveredSubmission = vi.fn()
      createManager(form, FormMode.LIVE, { onRecoveredSubmission })
      await manager.initialize()
      expect(manager.pendingSubmission.formPendingSubmissionKey.value).not.toBe(draftKey)
      expect(location.search).toContain('_sdkToken=new-token')
      expect(manager.form.email).toBeFalsy()
      if (outcome === 'pending') {
        expect(manager.state.paymentRecovery).toBe('waiting')
        await expect(manager.submit()).rejects.toBe('Processing')
        request.resolve({ ...success, pdf_download_url: '/signed' })
        await finished
        await nextTick()
        expect(manager.state.isSubmitted).toBe(true)
        expect(onRecoveredSubmission).toHaveBeenCalledWith(undefined, undefined, {})
        expect(submit).toHaveBeenCalledOnce()
      } else {
        expect(manager.state.paymentRecovery).toBe('available')
        manager.resumePayment()
        expect(manager.form.email).toBe('private@example.test')
        await manager.submit()
        expect(submit.mock.calls[1][1].body).toMatchObject({ payment: 'pi_rotation_' + outcome, payment_status: 'processing' })
      }
      expect(createIntent).toHaveBeenCalledOnce()
      expect(confirmCardPayment).toHaveBeenCalledOnce()
      expect(sessionStorage.length).toBe(0)
    } finally {
      history.replaceState(history.state, '', original)
    }
  })

  function fillSessionStorage() {
    const setItem = Storage.prototype.setItem
    return vi.spyOn(Storage.prototype, 'setItem').mockImplementation(function (this: Storage, key, value) {
      if (this === sessionStorage) throw new DOMException('Full', 'QuotaExceededError')
      setItem.call(this, key, value)
    })
  }

  it('keeps the receipt in memory for remounts if both browser stores refuse writes', async () => {
    const { form, confirmCardPayment } = await payPrefilledTotal()
    form.properties.find(field => field.id === 'total').hidden = true
    manager.form.email = 'saved@example.test'
    fillSessionStorage()
    vi.spyOn(history, 'replaceState').mockImplementation(() => { throw new DOMException('Denied') })
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    await reloadPaidForm(form)
    expect(manager.payment.receipt).toMatchObject({ amount: 1000, currency: 'usd' })
    expect(manager.form.total).toBe(10)
    expect(manager.form.email).toBe('saved@example.test')
    await manager.submit()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBeNull()
  })

  it('keeps hidden defaults when only the receipt fits in session storage', async () => {
    const { form, confirmCardPayment } = await payPrefilledTotal()
    form.properties.find(field => field.id === 'total').hidden = true
    const setItem = Storage.prototype.setItem
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(function (this: Storage, key, value) {
      if (this === sessionStorage && value.includes('"total"')) throw new DOMException('Full', 'QuotaExceededError')
      setItem.call(this, key, value)
    })
    vi.spyOn(history, 'replaceState').mockImplementation(() => { throw new DOMException('Denied') })
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    const key = Object.keys(sessionStorage).find(key => key.endsWith(':pi_current'))
    expect(key).toBeTruthy()
    expect(JSON.parse(sessionStorage.getItem(key))).not.toHaveProperty('total')
    await reloadPaidForm(form)
    expect(manager.form.total).toBe(10)
    await manager.submit()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    expect(sessionStorage.getItem(key)).toBeNull()
  })

  it.each([true, false])('isolates an interrupted payment when session storage is full (autosave %s)', async auto_save => {
    const { createIntent, confirmCardPayment } = await preparePayment({ auto_save })
    const intent = 'pi_full_' + auto_save
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded' } })
    const form = manager.config.value
    const previousState = history.state
    history.replaceState({ ...previousState, router: 'keep' }, '')
    fillSessionStorage()
    try {
      manager.form.email = 'private@example.test'
      manager.partialSubmission.setSubmissionHash('retired')
      submit.mockRejectedValueOnce(new Error('interrupted'))
      await expect(manager.submit()).rejects.toThrow('interrupted')
      expect(manager.pendingSubmission.get()).toEqual({})
      expect(JSON.stringify(localStorage)).not.toContain(intent)
      expect(JSON.stringify(history.state)).not.toMatch(/retired|fake_secret/)
      if (!auto_save) expect(JSON.stringify(history.state)).not.toContain('private@example.test')
      wrapper.unmount()

      const sameEntry = history.state
      history.replaceState(previousState, '')
      createManager(form)
      await manager.initialize()
      expect(manager.state.paymentRecovery).toBeNull()
      wrapper.unmount()
      history.replaceState(sameEntry, '')
      createManager(form)
      await manager.initialize()
      expect(manager.state.paymentRecovery).toBe('available')
      manager.resumePayment()
      expect(manager.form.payment).toBe(intent)
      if (auto_save) expect(manager.form.email).toBe('private@example.test')
      else expect(manager.form.email).toBeFalsy()
      manager.form.email = 'retry@example.test'
      manager.startBackgroundSync()
      await vi.advanceTimersByTimeAsync(3000)
      expect(partial).not.toHaveBeenCalled()
      await manager.submit()
      expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
      expect(createIntent).toHaveBeenCalledOnce()
      expect(confirmCardPayment).toHaveBeenCalledOnce()
      expect(history.state).toEqual({ ...previousState, router: 'keep' })
    } finally {
      history.replaceState(previousState, '')
    }
  })

  it.each(['success', 'retry', 'interrupted'])('checks the original history receipt after a late POST %s on another page', async outcome => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true })
    const form = manager.config.value
    const request = Promise.withResolvers()
    const original = history.state
    const url = location.href
    const intent = 'pi_history_' + outcome
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded' } })
    const full = fillSessionStorage()
    try {
      history.replaceState({ ...original, router: 'A' }, '')
      if (outcome === 'retry') {
        submit.mockRejectedValueOnce(new Error('offline'))
        await expect(manager.submit()).rejects.toThrow('offline')
        full.mockRestore()
      }
      submit.mockReturnValueOnce(request.promise)
      const finished = manager.submit()
      await vi.advanceTimersByTimeAsync(0)
      expect(JSON.stringify(history.state)).toContain(intent)
      wrapper.unmount()
      history.pushState({ router: 'B' }, '', '?other')
      if (outcome !== 'interrupted') {
        request.resolve(success)
        await finished
      } else {
        request.reject(new Error('interrupted'))
        await expect(finished).rejects.toThrow('interrupted')
      }
      expect(history.state).toEqual({ router: 'B' })

      // Exercise browser history without navigating the surrounding Nuxt test app.
      const returned = new Promise<void>(resolve => window.addEventListener('popstate', event => {
        event.stopImmediatePropagation()
        resolve()
      }, { capture: true, once: true }))
      history.back()
      await vi.advanceTimersByTimeAsync(10)
      await returned
      expect(location.href).toBe(url)
      createManager(form)
      await manager.initialize()
      expect(manager.state.paymentRecovery).toBe(outcome === 'interrupted' ? 'available' : null)
      manager.resumePayment()
      if (outcome !== 'interrupted') {
        expect(manager.form.payment).toBeFalsy()
        expect(history.state).toEqual({ ...original, router: 'A' })
      } else {
        expect(manager.form.payment).toBe(intent)
      }
      expect(submit).toHaveBeenCalledTimes(outcome === 'retry' ? 2 : 1)
      expect(confirmCardPayment).toHaveBeenCalledOnce()
    } finally {
      history.replaceState(original, '', url)
    }
  })

  it('isolates a paid draft through repeated local errors while keeping its first hash until dispatch', async () => {
    const { form, createIntent, confirmCardPayment } = await payPrefilledTotal()
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    manager.partialSubmission.syncImmediately()
    manager.form.total = 20
    const first = manager.submit()
    request.resolve({ submission_hash: 'first-partial' })
    await expect(first).rejects.toThrow(/amount/i)
    expect(await manager.nextPage()).toBe(true)
    await expect(manager.submit()).rejects.toThrow(/amount/i)

    manager.form.email = 'private@example.test'
    manager.startBackgroundSync()
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(partial).toHaveBeenCalledOnce()
    expect(submit).not.toHaveBeenCalled()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject({ payment: 'pi_current', submission_hash: 'first-partial' })
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBeNull()
    expect(manager.form.payment).toBeFalsy()
    expect(manager.form.email).toBeFalsy()
    expect(sessionStorage.length).toBe(0)
  })

  it('keeps the first partial hash in memory when the paid total fails locally without autosave', async () => {
    const { createIntent, confirmCardPayment } = await payPrefilledTotal(false)
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial).toHaveBeenCalledOnce()
    manager.form.total = 20
    const finished = manager.submit()
    request.resolve({ submission_hash: 'first-partial' })
    await expect(finished).rejects.toThrow(/amount/i)
    expect(submit).not.toHaveBeenCalled()
    expect(manager.partialSubmission.getSubmissionHash()).toBe('first-partial')
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(JSON.stringify(sessionStorage)).not.toContain('first-partial')

    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    submit.mockRejectedValueOnce(new Error('interrupted'))
    await expect(manager.submit()).rejects.toThrow('interrupted')
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('first-partial')
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()

    manager.form.total = 20
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    manager.startBackgroundSync()
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledOnce()
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = 10
    await manager.submit()
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('recovers an earlier payment without autosave when unmounted while waiting for a partial save', async () => {
    const { createIntent, confirmCardPayment } = await preparePayment()
    const form = manager.config.value
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'private@example.test'
    await vi.advanceTimersByTimeAsync(2000)
    expect(partial).toHaveBeenCalledOnce()

    const finished = manager.submit()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('waiting')
    expect(sessionStorage.getItem(sessionStorage.key(0)!)).not.toContain('private@example.test')
    request.resolve({ submission_hash: 'detached' })
    await expect(finished).rejects.toThrow('no longer active')
    expect(submit).not.toHaveBeenCalled()
    expect(manager.state.paymentRecovery).toBe('available')
    manager.resumePayment()
    expect(manager.form.email).toBeFalsy()
    await manager.submit()
    expect(submit.mock.calls[0][1].body.payment).toBe('pi_current')
    expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    expect(sessionStorage.length).toBe(0)
  })

  it.each(['session', 'history'])('recovers the answers posted after edits during the first partial save (%s)', async storage => {
    const { createIntent, confirmCardPayment } = await preparePayment({ auto_save: true })
    const form = manager.config.value
    const intent = 'pi_refresh_' + storage
    confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded' } })
    expect(await manager.nextPage()).toBe(true)
    const saving = Promise.withResolvers()
    partial.mockReturnValueOnce(saving.promise)
    manager.form.email = 'before@example.test'
    manager.partialSubmission.syncImmediately()
    submit.mockRejectedValueOnce(new Error('offline'))
    const finished = manager.submit()
    expect(submit).not.toHaveBeenCalled()
    if (storage === 'history') fillSessionStorage()
    manager.form.email = 'posted@example.test'
    saving.resolve({ submission_hash: 'retired' })
    await expect(finished).rejects.toThrow('offline')
    expect(submit.mock.calls[0][1].body).toMatchObject({ email: 'posted@example.test', submission_hash: 'retired' })
    await reloadPaidForm(form)
    expect(manager.form.email).toBe('posted@example.test')
    expect(manager.form.payment).toBe(intent)
    await manager.submit()
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
    expect(sessionStorage.length).toBe(0)
    expect(JSON.stringify(history.state)).not.toContain(intent)
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('resumes a late 422 after SDK token rotation without leaving the paid draft behind', async () => {
    const original = location.href
    const widget = token => `/forms/first?_sdkParentOrigin=https%3A%2F%2Fshop.example.test&_sdkToken=${token}`
    try {
      history.replaceState(history.state, '', widget('first'))
      const { form, createIntent, confirmCardPayment } = await payPrefilledTotal(true, 'pi_sdk_rejected')
      const firstKey = manager.pendingSubmission.formPendingSubmissionKey.value
      manager.form.email = 'paid@example.test'
      manager.partialSubmission.setSubmissionHash('retired')
      const request = Promise.withResolvers()
      submit.mockReturnValueOnce(request.promise)
      const finished = manager.submit()
      expect(submit).toHaveBeenCalledOnce()
      wrapper.unmount()
      history.replaceState(history.state, '', widget('second'))
      createManager(form)
      const sibling = { email: 'other@example.test', submission_hash: 'other' }
      localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(sibling))
      await manager.initialize()
      expect(manager.state.paymentRecovery).toBe('waiting')
      const error = { response: { status: 422 } }
      request.reject(error)
      await expect(finished).rejects.toBe(error)
      expect(manager.state.paymentRecovery).toBe('available')
      manager.resumePayment()
      expect(manager.form.email).toBe('paid@example.test')
      expect(manager.payment.receipt).toEqual({ id: 'pi_sdk_rejected', amount: 1000, currency: 'usd', status: 'succeeded' })
      expect(localStorage.getItem(firstKey)).toBeNull()
      expect(await manager.nextPage()).toBe(true)
      manager.form.email = 'fixed@example.test'
      await manager.submit()
      expect(submit.mock.calls[1][1].body).toMatchObject({ email: 'fixed@example.test', payment: 'pi_sdk_rejected' })
      expect(submit.mock.calls[1][1].body).not.toHaveProperty('submission_hash')
      expect(manager.pendingSubmission.get()).toEqual(sibling)
      expect(createIntent).toHaveBeenCalledOnce()
      expect(confirmCardPayment).toHaveBeenCalledOnce()
      expect(sessionStorage.length).toBe(0)
      wrapper.unmount()
      history.replaceState(history.state, '', widget('first'))
      createManager(form)
      await manager.initialize()
      expect(manager.state.paymentRecovery).toBeNull()
      expect(manager.form.payment).toBeFalsy()
    } finally {
      history.replaceState(history.state, '', original)
    }
  })

  it.each(['first', 'second'])('retires the paid draft across remounts while awaiting the first partial hash (%s token)', async token => {
    const original = location.href
    const widget = token => `/forms/first?_sdkParentOrigin=https%3A%2F%2Fshop.example.test&_sdkToken=${token}`
    try {
      history.replaceState(history.state, '', widget('first'))
      const { createIntent, confirmCardPayment } = await preparePayment({ auto_save: true })
      const intent = 'pi_remount_' + token
      confirmCardPayment.mockResolvedValueOnce({ paymentIntent: { id: intent, status: 'succeeded' } })
      const form = manager.config.value
      const request = Promise.withResolvers()
      partial.mockReturnValueOnce(request.promise)
      expect(await manager.nextPage()).toBe(true)
      manager.form.email = 'paid@example.test'
      await vi.advanceTimersByTimeAsync(2000)
      expect(partial).toHaveBeenCalledOnce()
      const finished = manager.submit()
      wrapper.unmount()
      history.replaceState(history.state, '', widget(token))
      createManager(form)
      await manager.initialize()
      request.resolve({ submission_hash: 'detached' })
      await expect(finished).rejects.toThrow('no longer active')
      expect(submit).not.toHaveBeenCalled()
      expect(manager.state.paymentRecovery).toBe('available')
      manager.resumePayment()
      expect(manager.form.email).toBe('paid@example.test')
      await manager.submit()
      expect(submit.mock.calls[0][1].body.payment).toBe(intent)
      expect(createIntent).toHaveBeenCalledOnce()
      expect(confirmCardPayment).toHaveBeenCalledOnce()
      wrapper.unmount()
      history.replaceState(history.state, '', widget('first'))
      createManager(form)
      await manager.initialize()
      expect(manager.form.payment).toBeFalsy()
      expect(manager.form.email).toBeFalsy()
      expect(manager.state.paymentRecovery).toBeNull()
    } finally {
      history.replaceState(history.state, '', original)
    }
  })

  it('does not restore the old payment after an SDK reset during the partial save', async () => {
    const { confirmCardPayment } = await preparePayment()
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    expect(await manager.nextPage()).toBe(true)
    await vi.advanceTimersByTimeAsync(2000)
    const finished = manager.submit()
    expect(sessionStorage.length).toBe(1)
    await resetFromSdk()
    request.resolve({ submission_hash: 'old' })
    await expect(finished).rejects.toThrow('no longer active')
    expect(manager.form.payment).toBeFalsy()
    expect(manager.payment.receipt).toBeNull()
    expect(sessionStorage.length).toBe(0)
    expect(submit).not.toHaveBeenCalled()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([
    { currency: 'USD', amount: 1025, answer: '10.25' },
    { currency: 'EUR', amount: 1008, answer: '10.075' },
    { currency: 'JPY', amount: 1025, answer: '1,025' },
  ])('checks the confirmed $currency amount on recovery and on final submit without autosave', async ({ currency, amount, answer }) => {
    const { createIntent, confirmCardPayment } = await preparePayment({}, {
      amount: '<span mention="true" mention-field-id="total">Total</span>', currency,
    })
    const form = manager.config.value
    form.properties.push({ type: 'number', id: 'total' })
    manager.form.total = answer
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_current', status: 'succeeded', amount, currency: currency.toLowerCase() },
    })
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    wrapper.unmount()

    createManager(form)
    await manager.initialize()
    manager.resumePayment()
    expect(manager.form.total).toBeFalsy()
    const record = parseDraft(sessionStorage.getItem(sessionStorage.key(0)!)!)
    expect(record).not.toHaveProperty('total')
    expect(record[draftReceipt]).toEqual({ amount, currency: currency.toLowerCase(), status: 'succeeded' })
    expect(manager.pendingSubmission.get()).toEqual({})
    manager.form.total = '20'
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(manager.form.errors.get('payment')).toMatch(/amount/i)
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    manager.form.total = answer
    expect(await manager.nextPage()).toBe(true)
    manager.form.total = '30'
    await expect(manager.submit()).rejects.toThrow(/amount/i)
    expect(submit).toHaveBeenCalledOnce()
    manager.form.total = answer
    await manager.submit()
    expect(submit.mock.calls[1][1].body).toMatchObject({ payment: 'pi_current', total: answer })
    expect(submit.mock.calls[1][1].body).not.toHaveProperty('_stripeReceipt')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    expect(sessionStorage.length).toBe(0)
  })

  it('blocks a dynamic payment recovery with no confirmed amount instead of charging again', async () => {
    const { createIntent, confirmCardPayment } = await preparePayment({}, {
      amount: '<span mention="true" mention-field-id="total">Total</span>', currency: 'USD',
    })
    const form = manager.config.value
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    wrapper.unmount()
    const key = sessionStorage.key(0)!
    const record = parseDraft(sessionStorage.getItem(key)!)
    delete record[draftReceipt]
    sessionStorage.setItem(key, serializeDraft(record))

    createManager(form)
    await manager.initialize()
    manager.resumePayment()
    manager.form.total = 10
    expect(await manager.nextPage()).toBe(false)
    expect(manager.form.errors.get('payment')).toMatch(/amount/i)
    expect(manager.form.payment).toBe('pi_current')
    expect(submit).toHaveBeenCalledOnce()
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['same', 'distinct', 'rejected'])('retires only the consumed payment from a sibling edit (%s)', async scenario => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true, enable_partial_submissions: false })
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    await vi.advanceTimersByTimeAsync(1500)
    const first = manager
    const firstWrapper = wrapper
    createManager(form)
    await manager.initialize()
    expect(manager.form.payment).toBe('pi_current')
    if (scenario === 'distinct') {
      manager.payment.setReceipt('pi_other', { amount: 500, currency: 'usd' })
      manager.form.update({ payment: 'pi_other', stripe_payment_intent_id: 'pi_other' })
    }
    manager.form.email = 'sibling@example.test'
    await vi.advanceTimersByTimeAsync(1500)
    wrapper.unmount()
    const edited = first.pendingSubmission.get()
    expect(edited.email).toBe('sibling@example.test')
    expect(edited[draftReceipt].id).toBe(scenario === 'distinct' ? 'pi_other' : 'pi_current')
    if (scenario === 'rejected') {
      const error = { response: { status: 422 } }
      submit.mockRejectedValueOnce(error)
      await expect(first.submit()).rejects.toBe(error)
    } else {
      await first.submit()
    }
    firstWrapper.unmount()
    const remaining = first.pendingSubmission.get()
    if (scenario !== 'same') {
      expect(remaining).toEqual(edited)
    } else {
      expect(remaining.email).toBe('sibling@example.test')
      expect(remaining[draftReceipt]).toBeUndefined()
      for (const key of ['payment', '_stripeReceipt', 'payment_status', 'stripe_payment_intent_id']) {
        expect(remaining).not.toHaveProperty(key)
      }
      createManager(form)
      await manager.initialize()
      expect(manager.form.email).toBe('sibling@example.test')
      expect(manager.form.payment).toBeFalsy()
      expect(manager.payment.receipt).toBeNull()
    }
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each([false, true].flatMap(partials => ['restart', 'edit', 'submit', 'replacement'].map(action => ({ partials, action }))))(
    'retires an accepted payment from an open sibling on $action (partials $partials)', async ({ partials, action }) => {
      const { confirmCardPayment } = await preparePayment({ auto_save: true, enable_partial_submissions: partials })
      const form = manager.config.value
      expect(await manager.nextPage()).toBe(true)
      manager.pendingSubmission.saveDraft()
      if (partials) manager.partialSubmission.setSubmissionHash('closed')
      const payer = manager
      const payerWrapper = wrapper
      createManager(form)
      await manager.initialize()
      expect(manager.form.payment).toBe('pi_current')
      manager.form.email = 'sibling@example.test'
      manager.pendingSubmission.saveDraft()
      await payer.submit()
      payerWrapper.unmount()
      expect(manager.pendingSubmission.get().email).toBe('sibling@example.test')
      expect(manager.pendingSubmission.get().payment).toBeFalsy()
      if (action === 'replacement') {
        localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify({ email: 'other@example.test' }))
        await manager.restart()
        expect(manager.pendingSubmission.get()).toEqual({ email: 'other@example.test' })
      } else if (action === 'submit') {
        await expect(manager.submit()).rejects.toThrow(/already submitted/i)
        expect(submit).toHaveBeenCalledOnce()
        expect(manager.form.payment).toBeFalsy()
      } else {
        if (action === 'restart') {
          await manager.restart()
          expect(manager.pendingSubmission.get().email).toBeFalsy()
        }
        manager.form.email = 'latest@example.test'
        await vi.advanceTimersByTimeAsync(1500)
        expect(manager.payment.receipt).toBeNull()
        expect(manager.form.payment).toBeFalsy()
        expect(manager.pendingSubmission.get().email).toBe('latest@example.test')
        expect(manager.pendingSubmission.get().stripe_payment_intent_id).toBeFalsy()
        wrapper.unmount()
        createManager(form)
        await manager.initialize()
        expect(manager.form.email).toBe('latest@example.test')
        expect(manager.form.payment).toBeFalsy()
      }
      expect(confirmCardPayment).toHaveBeenCalledOnce()
    },
  )

  it.each([false, true])('saves new answers when a sibling submitted the unchanged paid draft (partials %s)', async partials => {
    const { confirmCardPayment } = await preparePayment({ auto_save: true, enable_partial_submissions: partials })
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    manager.pendingSubmission.saveDraft()
    if (partials) manager.partialSubmission.setSubmissionHash('closed')
    const payer = manager
    const payerWrapper = wrapper
    createManager(form)
    await manager.initialize()
    expect(manager.form.payment).toBe('pi_current')
    await payer.submit()
    payerWrapper.unmount()
    expect(localStorage.getItem(manager.pendingSubmission.formPendingSubmissionKey.value)).toBeNull()

    manager.form.email = 'later@example.test'
    await vi.advanceTimersByTimeAsync(1500)
    expect(manager.payment.receipt).toBeNull()
    expect(manager.form.payment).toBeFalsy()
    expect(manager.pendingSubmission.get().email).toBe('later@example.test')
    expect(manager.pendingSubmission.get().submission_hash).not.toBe('closed')
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.email).toBe('later@example.test')
    expect(manager.form.payment).toBeFalsy()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['before', 'after', 'after resave', 'during edit', 'during submit', 'during submit edit', 'during submit first page', 'during submit stale save', 'before success', 'storage before success', 'edit before success'])('does not recreate an unchanged paid draft on blur (partial resolves %s)', async timing => {
    await preparePayment({ auto_save: true, enable_partial_submissions: true, editable_submissions: true })
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'original@example.test'
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('closed')
    if (timing === 'after resave') manager.pendingSubmission.saveDraft()
    const payer = manager
    const payerWrapper = wrapper
    createManager(form)
    await manager.initialize()
    if (timing.startsWith('during submit') && timing !== 'during submit first page') expect(await manager.nextPage()).toBe(true)
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const pending = manager.partialSubmission.syncImmediately()
    if (timing === 'before') {
      request.resolve({ submission_hash: 'closed' })
      await pending
    }
    const siblingSubmit = timing.startsWith('during submit') ? expect(manager.submit()).rejects.toThrow('Payment already submitted') : null
    if (timing === 'during submit edit') manager.form.email = 'new@example.test'
    const lateSuccess = timing.endsWith('before success')
    const response = Promise.withResolvers()
    if (lateSuccess) submit.mockReturnValueOnce(response.promise)
    const posting = payer.submit()
    if (lateSuccess) await vi.advanceTimersByTimeAsync(0)
    else await posting
    if (timing === 'during edit') manager.form.email = 'new@example.test'
    if (timing !== 'before') {
      request.resolve({ already_completed: timing !== 'during submit stale save', submission_hash: 'closed' })
      await pending
    }
    if (siblingSubmit) {
      await siblingSubmit
      expect(submit).toHaveBeenCalledOnce()
      expect(manager.payment.receipt).toBeNull()
    }
    if (lateSuccess) {
      expect(submit).toHaveBeenCalledOnce()
      if (timing === 'edit before success') manager.form.email = 'new@example.test'
      await vi.advanceTimersByTimeAsync(3000)
      response.resolve(success)
      await posting
      if (timing !== 'before success') window.dispatchEvent(new Event('storage'))
    }
    payerWrapper.unmount()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    partial.mockClear()
    if (!['during edit', 'during submit edit', 'edit before success'].includes(timing)) {
      expect(localStorage.getItem(key)).toBeNull()
      window.dispatchEvent(new Event('blur'))
      await vi.advanceTimersByTimeAsync(5000)
      expect(partial).not.toHaveBeenCalled()
      expect(localStorage.getItem(key)).toBeNull()
      manager.form.email = 'new@example.test'
    }
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledOnce()
    expect(partial.mock.calls[0][1]).toMatchObject({ email: 'new@example.test', submission_hash: null })
    expect(manager.pendingSubmission.get().email).toBe('new@example.test')
  })

  it.each(['first save', 'edit during first save', 'closed draft'])('resumes the timer and only syncs new edits after a refused sibling submit (%s)', async kind => {
    await preparePayment({ auto_save: true, enable_partial_submissions: true }, { required: false })
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'original@example.test'
    manager.pendingSubmission.saveDraft()
    const firstSave = kind !== 'closed draft'
    if (!firstSave) manager.partialSubmission.setSubmissionHash('closed')
    const payer = manager
    const payerWrapper = wrapper
    createManager(payer.config.value)
    await manager.initialize()
    expect(await manager.nextPage()).toBe(true)
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const pending = manager.partialSubmission.syncImmediately()
    const rejected = expect(manager.submit()).rejects.toThrow('Payment already submitted')
    await payer.submit()
    payerWrapper.unmount()
    if (kind === 'edit during first save') manager.form.email = 'new@example.test'
    request.resolve(firstSave ? { submission_hash: 'fresh' } : { already_completed: true, submission_hash: 'closed' })
    await pending
    await rejected
    expect(submit).toHaveBeenCalledOnce()
    partial.mockClear()
    partial.mockResolvedValue({ submission_hash: 'fresh' })
    if (kind !== 'edit during first save') {
      await vi.advanceTimersByTimeAsync(5000)
      expect(partial).not.toHaveBeenCalled()
      manager.form.email = 'new@example.test'
    }
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledOnce()
    expect(partial.mock.calls[0][1]).toMatchObject({
      email: 'new@example.test', submission_hash: firstSave ? 'fresh' : null,
    })
    expect(manager.pendingSubmission.get().email).toBe('new@example.test')
    await manager.submit()
    expect(submit.mock.calls[1][1].body.completion_time).toBeGreaterThanOrEqual(3)
  })

  it.each(['unpaid', 'different payment'])('drops the submitted hash from a sibling edit made before payment (%s)', async kind => {
    await preparePayment({ auto_save: true })
    const form = manager.config.value
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('shared')
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    const edit = { email: 'sibling@example.test', ...(kind === 'unpaid' ? {} : {
      payment: 'pi_other', stripe_payment_intent_id: 'pi_other', payment_status: 'succeeded',
      [draftReceipt]: { id: 'pi_other', amount: 500, currency: 'usd' },
    }) }
    localStorage.setItem(key, serializeDraft({ ...edit, submission_hash: 'shared' }))
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('shared')
    wrapper.unmount()
    expect(parseDraft(localStorage.getItem(key)!)).toEqual(edit)

    createManager(form)
    await manager.initialize()
    expect(manager.form.email).toBe(edit.email)
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBeNull()
    expect(manager.pendingSubmission.get().submission_hash).toBe('draft')
  })

  it.each([false, true])('keeps autosaving in an open sibling after only its hash was retired (replaced %s)', async replaced => {
    await preparePayment({ auto_save: true })
    const form = manager.config.value
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('closed')
    const payer = manager
    const payerWrapper = wrapper
    createManager(form)
    await manager.initialize()
    manager.form.email = 'sibling@example.test'
    manager.pendingSubmission.saveDraft()
    expect(await payer.nextPage()).toBe(true)
    await payer.submit()
    payerWrapper.unmount()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    expect(manager.pendingSubmission.get().submission_hash).toBeUndefined()
    if (replaced) localStorage.setItem(key, JSON.stringify({ email: 'newer@example.test' }))
    partial.mockImplementation((_slug, body) => Promise.resolve(body.submission_hash === 'closed'
      ? { already_completed: true, submission_hash: 'closed' }
      : { submission_hash: body.submission_hash || 'fresh' }))
    manager.form.email = 'edited@example.test'
    await vi.advanceTimersByTimeAsync(4500)
    expect(manager.pendingSubmission.get()).toMatchObject(replaced
      ? { email: 'newer@example.test' }
      : { email: 'edited@example.test', submission_hash: 'fresh' })
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.email).toBe(replaced ? 'newer@example.test' : 'edited@example.test')
  })

  it.each(['submit', 'restart', 'submit with replacement', 'restart with replacement'])('clears only the edited sibling after hash retirement on %s', async action => {
    const form = { ...config(), auto_save: true, properties: [{ id: 'email', type: 'email' }] }
    createManager(form)
    await manager.initialize()
    manager.form.email = 'sibling@example.test'
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('closed')
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    const replaced = action.includes('replacement')
    localStorage.setItem(key, JSON.stringify({ email: replaced ? 'other@example.test' : 'sibling@example.test' }))
    if (action.startsWith('submit')) {
      await manager.submit()
      if (!replaced) expect(submit.mock.calls[0][1].body.submission_hash).toBeFalsy()
    } else {
      await manager.restart()
    }
    expect(manager.pendingSubmission.get()).toEqual(replaced ? { email: 'other@example.test' } : {})
  })

  it('adopts the pending replacement on remount after a sibling retired only the hash', async () => {
    const form = { ...config(), auto_save: true, properties: [{ id: 'email', type: 'email' }] }
    createManager(form)
    await manager.initialize()
    manager.form.email = 'sibling@example.test'
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('closed')
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    const saved = manager.pendingSubmission.get()
    delete saved.submission_hash
    localStorage.setItem(key, JSON.stringify(saved))
    manager.form.email = 'edited@example.test'
    await vi.advanceTimersByTimeAsync(1200)
    const replacement = Promise.withResolvers<{ submission_hash: string }>()
    partial.mockReturnValueOnce(replacement.promise)
    const pending = manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBeNull()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.email).toBe('edited@example.test')
    const resumed = manager.partialSubmission.syncImmediately()
    expect(partial).toHaveBeenCalledOnce()
    replacement.resolve({ submission_hash: 'fresh' })
    await Promise.all([pending, resumed])
    expect(manager.pendingSubmission.get().submission_hash).toBe('fresh')
  })

  it.each(['shared', 'distinct'])('keeps sibling edits on remount after a paid submit with a %s hash', async scenario => {
    await preparePayment({ auto_save: true })
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    manager.pendingSubmission.saveDraft()
    manager.partialSubmission.setSubmissionHash('closed')
    const payer = manager
    const payerWrapper = wrapper
    createManager(form)
    await manager.initialize()
    manager.form.email = 'sibling@example.test'
    manager.pendingSubmission.saveDraft()
    if (scenario === 'distinct') manager.partialSubmission.setSubmissionHash('other')
    manager.partialSubmission.stopSync({ skipFinalSync: true })
    wrapper.unmount()
    await payer.submit()
    expect(submit.mock.calls.at(-1)[1].body.submission_hash).toBe('closed')
    payerWrapper.unmount()
    partial.mockImplementation((_slug, body) => Promise.resolve(body.submission_hash === 'closed'
      ? { already_completed: true, submission_hash: 'closed' }
      : { submission_hash: body.submission_hash || 'fresh' }))
    createManager(form)
    await manager.initialize()
    expect(manager.form.email).toBe('sibling@example.test')
    expect(manager.form.payment).toBeFalsy()
    await vi.advanceTimersByTimeAsync(2100)
    expect(manager.pendingSubmission.get()).toMatchObject({
      email: 'sibling@example.test', submission_hash: scenario === 'shared' ? 'fresh' : 'other',
    })
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBe(scenario === 'shared' ? null : 'other')
  })

  it('preserves a newer shared draft while retrying a payment confirmed on an earlier page', async () => {
    const { createIntent, confirmCardPayment } = await preparePayment({ auto_save: true })
    const form = manager.config.value
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'paid@example.test'
    submit.mockRejectedValueOnce(new Error('offline'))
    await expect(manager.submit()).rejects.toThrow('offline')
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    wrapper.unmount()
    const other = { email: 'other@example.test', submission_hash: 'other' }
    localStorage.setItem(key, JSON.stringify(other))
    createManager(form)
    await manager.initialize()
    manager.resumePayment()
    expect(manager.form.email).toBe('paid@example.test')
    await manager.submit()
    expect(submit.mock.calls.at(-1)[1].body).not.toHaveProperty('submission_hash')
    expect(manager.pendingSubmission.get()).toEqual(other)
    await expect(manager.submit()).rejects.toThrow('Payment already submitted')
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it('keeps corrections to a paid draft after a definitive 422 and clears the intent on SDK reset', async () => {
    const { elements } = await preparePayment({ auto_save: true })
    const error = { response: { status: 422 } }
    submit.mockRejectedValueOnce(error)
    await expect(manager.submit()).rejects.toBe(error)
    manager.form.email = 'fixed@example.test'
    await vi.advanceTimersByTimeAsync(1500)
    expect(sessionStorage.length).toBe(0)
    expect(manager.pendingSubmission.get()).toMatchObject({ payment: 'pi_current', email: 'fixed@example.test' })
    await resetFromSdk()
    expect(manager.form.payment).toBeFalsy()
    expect(elements.state.intentId).toBeNull()
  })

  it.each(['remount', 'reinitialize'])('does not offer an in-flight payment again when the original POST succeeds after %s', async action => {
    await preparePayment({ auto_save: true })
    const form = manager.config.value
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const finished = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    if (action === 'remount') {
      wrapper.unmount()
      createManager(form)
    }
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('waiting')
    manager.resumePayment()
    expect(manager.form.payment).toBeFalsy()
    request.resolve(success)
    await finished
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.state.paymentRecovery).toBeNull()
    expect(manager.state.isSubmitted).toBe(true)
    expect(sessionStorage.length).toBe(0)
    expect(manager.form.payment).toBeFalsy()
    expect(partial).not.toHaveBeenCalled()
    expect(submit).toHaveBeenCalledOnce()
  })

  it.each(['restart', 'different payment'])('isolates a late paid response after %s', async action => {
    await preparePayment({ auto_save: true })
    const form = manager.config.value
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const finished = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    wrapper.unmount()
    if (action === 'different payment') {
      const key = sessionStorage.key(0)!
      const other = sessionStorage.getItem(key)!.replaceAll('pi_current', 'pi_other')
      sessionStorage.removeItem(key)
      sessionStorage.setItem(key.replace('pi_current', 'pi_other'), other)
    }
    const onRecoveredSubmission = vi.fn()
    createManager(form, FormMode.LIVE, { onRecoveredSubmission })
    await manager.initialize()
    if (action === 'restart') {
      expect(manager.state.paymentRecovery).toBe('waiting')
      await resetFromSdk()
    } else {
      expect(manager.state.paymentRecovery).toBe('available')
      manager.resumePayment()
    }
    request.resolve({ submission_id: 'private-id', pdf_download_url: '/signed' })
    await finished
    await nextTick()
    expect(manager.state.isSubmitted).toBe(false)
    expect(onRecoveredSubmission).not.toHaveBeenCalled()
    if (action === 'different payment') expect(manager.form.payment).toBe('pi_other')
  })

  it.each(['nextPage', 'submit'])('stops before confirming Stripe if reset during intent creation on %s', async action => {
    const { createIntent, confirmCardPayment } = await preparePayment()
    const intent = Promise.withResolvers()
    createIntent.mockReturnValueOnce(intent.promise)
    const result = manager[action]()
    expect(createIntent).toHaveBeenCalledOnce()
    await resetFromSdk()
    intent.resolve({ type: 'success', intent: { id: 'pi_old', secret: 'old_secret' } })
    if (action === 'submit') await expect(result).rejects.toThrow('Form is no longer active')
    else expect(await result).toBe(false)
    expect(confirmCardPayment).not.toHaveBeenCalled()
    expect(submit).not.toHaveBeenCalled()
    expect(manager.state.currentPage).toBe(0)
  })

  it.each([
    { action: 'submit', reload: 'initialize', auto_save: true, enable_partial_submissions: true },
    { action: 'nextPage', reload: 'updateConfig', auto_save: true, enable_partial_submissions: false },
    { action: 'submit', reload: 'updateConfig', auto_save: false, enable_partial_submissions: false },
    { action: 'nextPage', reload: 'initialize', auto_save: false, enable_partial_submissions: true },
  ])('keeps only the Stripe confirmation on same-draft $reload during $action (autosave $auto_save)', async ({
    action, reload, auto_save, enable_partial_submissions,
  }) => {
    const { createIntent, confirmCardPayment } = await preparePayment({ auto_save, enable_partial_submissions }, {
      stripe_account_id: '123', amount: 10, currency: 'USD',
    })
    manager.form.email = 'same@example.test'
    const confirmation = Promise.withResolvers()
    confirmCardPayment.mockReturnValueOnce(confirmation.promise)
    const original = manager[action]()
    await vi.advanceTimersByTimeAsync(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    if (reload === 'initialize') await manager.initialize()
    else await manager.updateConfig({ ...manager.config.value })
    if (action === 'submit') {
      expect(manager.state.isProcessing).toBe(true)
      await expect(manager.submit()).rejects.toBe('Processing')
      expect(await manager.nextPage()).toBe(false)
    }

    const intent = { id: 'pi_once', status: action === 'submit' ? 'processing' : 'succeeded', amount: 1000, currency: 'usd' }
    confirmation.resolve({ paymentIntent: intent })
    if (action === 'submit') await expect(original).rejects.toThrow('Form is no longer active')
    else expect(await original).toBe(false)
    expect(manager.state.currentPage).toBe(0)
    expect(manager.state.isProcessing).toBe(false)
    expect(submit).not.toHaveBeenCalled()
    expect(manager.payment.receipt).toEqual({ id: intent.id, amount: 1000, currency: 'usd', status: intent.status })
    expect(manager.form.data()).toMatchObject({ payment: intent.id, stripe_payment_intent_id: intent.id, payment_status: intent.status })
    await manager.initialize()
    if (!auto_save) expect(manager.pendingSubmission.get()).toEqual({})
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(submit.mock.calls[0][1].body).toMatchObject({ payment: intent.id, email: 'same@example.test' })
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['draft', 'provider', 'form', 'reset', 'card'])('isolates a pending confirmation after changing the %s', async change => {
    const { elements, confirmCardPayment } = await preparePayment({ auto_save: true }, { stripe_account_id: '123' })
    const form = manager.config.value
    const confirmation = Promise.withResolvers()
    confirmCardPayment.mockReturnValueOnce(confirmation.promise)
    const original = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    await manager.initialize()
    if (change === 'draft') {
      localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify({ email: 'other@example.test' }))
      await manager.initialize()
    } else if (change === 'provider') {
      await manager.updateConfig({ ...form, properties: [{ ...form.properties[0], stripe_account_id: '456' }] })
    } else if (change === 'form') {
      await manager.updateConfig({ ...config('other'), properties: form.properties })
    } else if (change === 'reset') {
      await resetFromSdk()
    } else {
      elements.setCardElement({ _empty: false })
    }
    await manager.initialize()
    confirmation.resolve({ paymentIntent: { id: 'pi_old', status: 'processing' } })
    await expect(original).rejects.toThrow('Form is no longer active')
    expect(manager.state.isProcessing).toBe(false)
    expect(manager.form.payment).toBeFalsy()
    expect(manager.payment.receipt).toBeNull()
    expect(manager.state.paymentRecovery).toBeNull()
    expect(elements.state.intentId).toBeNull()
    expect(submit).not.toHaveBeenCalled()
  })

  it('does not release the new confirmation when a payment abandoned by the SDK finishes', async () => {
    const { elements, confirmCardPayment } = await preparePayment({ enable_partial_submissions: false })
    const old = Promise.withResolvers()
    const current = Promise.withResolvers()
    confirmCardPayment.mockReturnValueOnce(old.promise)
    const abandoned = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    await resetFromSdk()
    expect(elements.state.card).toBeNull()
    const fresh = mockStripe(manager.config.value.properties[0])
    expect(fresh.elements).not.toBe(elements)
    fresh.confirmCardPayment.mockReturnValueOnce(current.promise)
    const retry = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    expect(fresh.confirmCardPayment).toHaveBeenCalledOnce()
    await manager.initialize()
    old.resolve({ paymentIntent: { id: 'pi_abandoned', status: 'succeeded' } })
    await expect(abandoned).rejects.toThrow('Form is no longer active')
    expect(manager.form.payment).toBeFalsy()
    await expect(manager.submit()).rejects.toBe('Processing')
    current.resolve({ paymentIntent: { id: 'pi_new', status: 'succeeded' } })
    await expect(retry).rejects.toThrow('Form is no longer active')
    expect(manager.form.payment).toBe('pi_new')
    expect(submit).not.toHaveBeenCalled()
  })

  it('allows a retry after a retained confirmation fails without overwriting current errors', async () => {
    const { confirmCardPayment } = await preparePayment()
    const confirmation = Promise.withResolvers()
    confirmCardPayment.mockReturnValueOnce(confirmation.promise)
    const original = manager.nextPage()
    await vi.advanceTimersByTimeAsync(0)
    await manager.initialize()
    manager.form.errors.set('payment', 'current error')
    confirmation.resolve({ error: { message: 'old error' } })
    expect(await original).toBe(false)
    expect(manager.form.errors.get('payment')).toBe('current error')
    expect(manager.payment.receipt).toBeNull()
    expect(await manager.nextPage()).toBe(true)
    expect(confirmCardPayment).toHaveBeenCalledTimes(2)
  })

  it.each(['success', 'error', 'reject'])('ignores a late Stripe confirmation after reset (%s)', async outcome => {
    const { elements, confirmCardPayment } = await preparePayment()
    const confirmation = Promise.withResolvers()
    confirmCardPayment.mockReturnValueOnce(confirmation.promise)
    const result = manager.submit()
    await vi.advanceTimersByTimeAsync(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    await resetFromSdk()
    manager.form.errors.set('payment', 'current error')
    elements.setIntentId('pi_new')
    if (outcome === 'reject') confirmation.reject(new Error('old error'))
    else if (outcome === 'error') confirmation.resolve({ error: { message: 'old error' } })
    else confirmation.resolve({ paymentIntent: { id: 'pi_old', status: 'succeeded' } })
    await expect(result).rejects.toThrow('Form is no longer active')
    expect(manager.form.errors.get('payment')).toBe('current error')
    expect(manager.form.payment).toBeFalsy()
    expect(manager.form.stripe_payment_intent_id).toBeFalsy()
    expect(manager.form.payment_status).toBeFalsy()
    expect(elements.state.intentId).toBe('pi_new')
    expect(submit).not.toHaveBeenCalled()
  })

  it('reports an active Stripe error and submits the successful retry', async () => {
    const { confirmCardPayment } = await preparePayment()
    vi.spyOn(console, 'error').mockImplementation(() => {})
    confirmCardPayment.mockResolvedValueOnce({ error: { message: 'declined' } })
    await expect(manager.submit()).rejects.toThrow('declined')
    expect(manager.form.errors.get('payment')).toBe('declined')
    expect(submit).not.toHaveBeenCalled()
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject({ payment: 'pi_current' })
  })

  it.each([
    ['unmount', { rows: [['posted']] }],
    ['before first partial', { rows: [['posted']] }],
    ['after first partial', { rows: [['posted']], submission_hash: 'existing' }],
    ['newer draft', { text: 'newer' }],
    ['restart then unmount', {}],
  ])('recovers the dispatched autosave on a late 422 only when still eligible (%s)', async (action, expected) => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true, enable_partial_submissions: action.includes('partial') })
    await manager.initialize({ defaultData: { rows: [['original']] } })
    if (action === 'after first partial') manager.partialSubmission.setSubmissionHash('existing')
    manager.form.rows[0][0] = 'posted'
    const finished = manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(manager.pendingSubmission.get()).toEqual({})
    manager.form.rows[0][0] = 'later'
    if (action === 'restart then unmount') await manager.restart()
    wrapper.unmount()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    if (action === 'newer draft') localStorage.setItem(key, JSON.stringify({ text: 'newer' }))
    const error = { response: { status: 422 }, data: { errors: { rows: ['invalid'] } } }
    request.reject(error)
    await expect(finished).rejects.toBe(error)
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.pendingSubmission.get()).toEqual(expected)
    expect(manager.form.errors.any()).toBe(false)
    expect(partial).not.toHaveBeenCalled()
  })

  it.each(['free', 'without partials', 'newer draft', 'restart', 'network error'])('recovers a rejected submit on its original key after switching forms (%s)', async action => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const partials = action !== 'without partials'
    createManager({ ...config(), auto_save: true, enable_partial_submissions: partials })
    await manager.initialize({ defaultData: { text: 'posted' } })
    if (partials) manager.partialSubmission.setSubmissionHash('original')
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    const finished = manager.submit()
    expect(submit).toHaveBeenCalledOnce()
    expect(localStorage.getItem(key)).toBeNull()

    if (action === 'restart') await manager.restart()
    await manager.updateConfig({ ...config('second'), auto_save: true }, { defaultData: { text: 'second' } })
    manager.pendingSubmission.saveDraft()
    if (action === 'restart') localStorage.removeItem(key)
    const newer = { text: 'other tab', submission_hash: 'other' }
    if (action === 'newer draft') localStorage.setItem(key, JSON.stringify(newer))
    const error = action === 'network error' ? new Error('offline') : { response: { status: 422 } }
    request.reject(error)
    await expect(finished).rejects.toBe(error)
    expect(manager.form.data()).toEqual({ text: 'second' })
    expect(manager.pendingSubmission.get()).toEqual({ text: 'second' })
    const expected = {
      free: { text: 'posted', submission_hash: 'original' },
      'without partials': { text: 'posted' },
      'newer draft': newer,
    }
    expect(JSON.parse(localStorage.getItem(key)!)).toEqual(expected[action] ?? null)
  })

  it('does not restore a late 422 after returning to the form and submitting a new draft', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const first = { ...config(), auto_save: true }
    createManager(first)
    await manager.initialize({ defaultData: { text: 'old' } })
    const finished = manager.submit()
    await manager.updateConfig(config('second'))
    await manager.updateConfig(first, { defaultData: { text: 'new' } })
    await manager.submit()
    expect(manager.pendingSubmission.get()).toEqual({})
    const error = { response: { status: 422 } }
    request.reject(error)
    await expect(finished).rejects.toBe(error)
    expect(manager.pendingSubmission.get()).toEqual({})
  })

  it.each([true, false])('retires all autosaved answers before unmount during final submit (partials %s)', async (partials) => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    const form = { ...config(), auto_save: true, enable_partial_submissions: partials }
    createManager(form)
    await manager.initialize({ defaultData: { text: 'first' } })
    if (partials) manager.partialSubmission.setSubmissionHash('submitted')
    manager.form.text = 'queued edit'
    await nextTick()
    const finished = manager.submit()
    expect(manager.pendingSubmission.get()).toEqual({})
    manager.form.text = 'during submit'
    await vi.advanceTimersByTimeAsync(1500)
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.data()).toEqual({})
    request.resolve(success)
    await finished
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).not.toHaveBeenCalled()
    expect(manager.pendingSubmission.get()).toEqual({})
  })

  it('restores current answers and the hash on active failure, then resumes autosave', async () => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.setSubmissionHash('original')
    manager.form.text = 'latest'
    const finished = manager.submit()
    await nextTick()
    expect(manager.pendingSubmission.get()).toEqual({})
    request.reject(new Error('retry'))
    await expect(finished).rejects.toThrow('retry')
    expect(manager.pendingSubmission.get()).toEqual({ text: 'latest', submission_hash: 'original' })
    manager.form.text = 'fixed'
    await vi.advanceTimersByTimeAsync(2100)
    expect(manager.pendingSubmission.get().text).toBe('fixed')
    expect(partial.mock.calls[0][1]).toMatchObject({ text: 'fixed', submission_hash: 'original' })
  })

  it.each(['resolve', 'reject'])('preserves a concurrent draft when final submit settles (%s)', async (result) => {
    const request = Promise.withResolvers()
    submit.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.setSubmissionHash('original')
    const finished = manager.submit()
    const newer = { text: 'new tab', submission_hash: 'new-draft' }
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify(newer))
    localStorage.setItem(key + '-timer', '1234')
    if (result === 'resolve') {
      request.resolve(success)
      await finished
    } else {
      request.reject(new Error('retry'))
      await expect(finished).rejects.toThrow('retry')
      manager.form.text = 'corrected'
    }
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.pendingSubmission.get()).toEqual(newer)
    expect(manager.pendingSubmission.getTimer()).toBe('1234')
    if (result === 'reject') expect(partial.mock.calls[0][1].submission_hash).toBe('original')
    await manager.restart()
    manager.form.text = 'restarted'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls.at(-1)[1].submission_hash).toBeNull()
    expect(manager.pendingSubmission.get()).toEqual(newer)
  })

  const completed = { already_completed: true, submission_hash: 'closed' }

  it.each([[false, false], [false, true], [true, false], [true, true]])('saves new edits after another tab cleared a draft (replaced %s, partials %s)', async (replaced, partials) => {
    const form = { ...config(), auto_save: true, enable_partial_submissions: partials }
    createManager(form)
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify({ text: 'first' }))
    await manager.initialize()
    const first = manager
    const firstWrapper = wrapper
    createManager(form)
    await manager.initialize()
    await first.submit()
    firstWrapper.unmount()
    await vi.advanceTimersByTimeAsync(100)
    expect(manager.pendingSubmission.get()).toEqual({})
    if (replaced) localStorage.setItem(key, JSON.stringify({ text: 'newer' }))
    manager.form.text = 'second'
    await vi.advanceTimersByTimeAsync(2000)
    expect(manager.pendingSubmission.get()).toEqual(replaced
      ? { text: 'newer' }
      : { text: 'second', ...(partials ? { submission_hash: 'draft' } : {}) })
  })

  async function restoreInTwoTabs(form = { ...config(), auto_save: true }) {
    createManager(form)
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify({ rows: [['shared']], submission_hash: 'closed' }))
    await manager.initialize()
    const payment = form.properties.find(field => field.type === 'payment')
    if (payment) mockStripe(payment).elements.setCardElement({ _empty: true })
    const first = manager
    const firstWrapper = wrapper
    createManager(form)
    await manager.initialize()
    await first.submit()
    firstWrapper.unmount()
    expect(manager.pendingSubmission.get()).toEqual({})
    return key
  }

  it('keeps edits made before the first save of a completed shared draft and syncs them once', async () => {
    await restoreInTwoTabs()
    partial.mockResolvedValueOnce(completed)
    manager.form.rows[0][0] = 'second tab'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[0][1]).toMatchObject({ rows: [['second tab']], submission_hash: 'closed' })
    expect(manager.pendingSubmission.get()).toEqual({ rows: [['second tab']] })
    await vi.advanceTimersByTimeAsync(10000)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1]).toMatchObject({ rows: [['second tab']], submission_hash: null })
    expect(manager.pendingSubmission.get()).toEqual({ rows: [['second tab']], submission_hash: 'draft' })
    await manager.submit()
    expect(submit.mock.calls.at(-1)[1].body.submission_hash).toBe('draft')
  })

  it.each(['before', 'during', 'after', 'unchanged'])('keeps only local edits on unmount around a completed save (%s)', async timing => {
    await restoreInTwoTabs()
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    if (timing === 'before') manager.form.rows[0][0] = 'edited'
    if (timing !== 'before') manager.partialSubmission.syncImmediately()
    if (timing === 'after') {
      request.resolve(completed)
      await vi.advanceTimersByTimeAsync(0)
    }
    if (timing === 'during' || timing === 'after') manager.form.rows[0][0] = 'edited'
    wrapper.unmount()
    manager.form.rows[0][0] = 'detached'
    request.resolve(completed)
    await vi.advanceTimersByTimeAsync(10000)
    if (timing === 'unchanged') {
      expect(manager.pendingSubmission.get()).toEqual({})
      expect(partial).toHaveBeenCalledOnce()
    } else {
      expect(manager.pendingSubmission.get().rows).toEqual([['edited']])
      expect(manager.pendingSubmission.get().submission_hash).not.toBe('closed')
      expect(partial.mock.calls.map(([, body]) => body.submission_hash)).toEqual(['closed', null])
    }
  })

  it.each(['switch form', 'newer draft'])('isolates the replacement draft on departure (%s)', async action => {
    const key = await restoreInTwoTabs()
    const fresh = Promise.withResolvers()
    partial.mockResolvedValueOnce(completed).mockReturnValueOnce(fresh.promise)
    manager.form.rows[0][0] = 'edited'
    if (action === 'switch form') {
      await manager.updateConfig({ ...config('second'), auto_save: true, enable_partial_submissions: false },
        { defaultData: { text: 'next form' } })
    } else {
      wrapper.unmount()
    }
    await vi.advanceTimersByTimeAsync(0)
    expect(partial.mock.calls.map(([slug, body]) => [slug, body.submission_hash])).toEqual([['first', 'closed'], ['first', null]])
    const newer = { text: 'newer', submission_hash: 'another' }
    if (action === 'newer draft') localStorage.setItem(key, JSON.stringify(newer))
    fresh.resolve({ submission_hash: 'fresh' })
    await vi.advanceTimersByTimeAsync(3000)
    if (action === 'switch form') {
      expect(JSON.parse(localStorage.getItem(key)!)).toEqual({ rows: [['edited']], submission_hash: 'fresh' })
      expect(manager.pendingSubmission.get()).toEqual({ text: 'next form' })
    } else {
      expect(manager.pendingSubmission.get()).toEqual(newer)
    }
  })

  it('restores a rejected paid draft when the in-flight save confirms its hash is still open', async () => {
    const { confirmCardPayment } = await payPrefilledTotal()
    await manager.partialSubmission.syncImmediately()
    const saving = Promise.withResolvers()
    partial.mockReturnValueOnce(saving.promise)
    manager.partialSubmission.syncImmediately()
    submit.mockRejectedValueOnce({ status: 422 })
    const finished = manager.submit()
    saving.resolve({ submission_hash: 'draft' })
    await expect(finished).rejects.toMatchObject({ status: 422 })
    manager.form.email = 'corrected@example.test'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls.at(-1)[1]).toMatchObject({
      email: 'corrected@example.test', payment: 'pi_current', submission_hash: 'draft',
    })
    expect(manager.pendingSubmission.get().payment).toBe('pi_current')
    expect(sessionStorage.length).toBe(0)
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  async function completeSharedDraftWithoutPayment() {
    const block = { id: 'payment', type: 'payment', required: false, currency: 'USD', amount: 10 }
    const form = { ...config(), auto_save: true, properties: [
      block, { id: 'break', type: 'nf-page-break' }, { type: 'email', id: 'email' },
    ] }
    createManager(form)
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify({ email: 'shared@example.test', submission_hash: 'closed' }))
    await manager.initialize()
    mockStripe(block).elements.setCardElement({ _empty: true })
    const first = manager
    const firstWrapper = wrapper
    createManager(form)
    await manager.initialize()
    const { createIntent, confirmCardPayment } = mockStripe(block)
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_optional', status: 'succeeded', amount: 1000, currency: 'usd' },
    })
    expect(await manager.nextPage()).toBe(true)
    manager.form.email = 'paid@example.test'
    await vi.advanceTimersByTimeAsync(1100)
    partial.mockResolvedValueOnce({ submission_hash: 'closed' })
    await manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls[0][1]).toMatchObject({ payment: 'pi_optional', submission_hash: 'closed' })
    await first.submit()
    firstWrapper.unmount()
    expect(submit.mock.calls[0][1].body.submission_hash).toBe('closed')
    expect(submit.mock.calls[0][1].body.payment).toBeFalsy()
    expect(manager.pendingSubmission.get().payment).toBe('pi_optional')
    submit.mockClear()
    partial.mockClear()
    return { form, createIntent, confirmCardPayment }
  }

  it.each(['blur', 'during submit', 'on departure', 'switch form'])('isolates a synced payment when another tab completes its hash (%s)', async timing => {
    const { form, createIntent, confirmCardPayment } = await completeSharedDraftWithoutPayment()
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    partial.mockResolvedValueOnce(completed)
    if (timing === 'blur') {
      window.dispatchEvent(new Event('blur'))
      await vi.advanceTimersByTimeAsync(2100)
      expect(manager.partialSubmission.getSubmissionHash()).toBeNull()
      expect(manager.partialSubmission.hasCompletedAnswers()).toBe(false)
      manager.form.email = 'edited@example.test'
      window.dispatchEvent(new Event('beforeunload'))
      await vi.advanceTimersByTimeAsync(3000)
    } else if (timing === 'during submit') {
      manager.partialSubmission.syncImmediately()
      submit.mockRejectedValueOnce(new Error('offline'))
      await expect(manager.submit()).rejects.toThrow('offline')
      expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    } else if (timing === 'switch form') {
      manager.form.email = 'departing@example.test'
      await manager.updateConfig({ ...config('other'), enable_partial_submissions: false })
      expect(manager.payment.receipt).toBeNull()
      expect(manager.state.paymentRecovery).toBeNull()
    }
    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(0)
    expect(partial).toHaveBeenCalledOnce()
    expect(partial.mock.calls[0][1].submission_hash).toBe('closed')
    expect(localStorage.getItem(key)).toBeNull()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('available')
    manager.resumePayment()
    expect(manager.form.email).toBe(timing === 'switch form' ? 'departing@example.test' : 'paid@example.test')
    expect(manager.payment.receipt).toEqual({ id: 'pi_optional', amount: 1000, currency: 'usd', status: 'succeeded' })
    expect(await manager.nextPage()).toBe(true)
    submit.mockRejectedValueOnce({ status: 422 })
    await expect(manager.submit()).rejects.toMatchObject({ status: 422 })
    manager.form.email = 'corrected@example.test'
    window.dispatchEvent(new Event('blur'))
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledOnce()
    expect(manager.pendingSubmission.get()).toEqual({})
    await manager.submit()
    for (const [, { body }] of submit.mock.calls) {
      expect(body).toMatchObject({ payment: 'pi_optional', stripe_payment_intent_id: 'pi_optional' })
      expect(body).not.toHaveProperty('submission_hash')
      expect(body).not.toHaveProperty('_stripeReceipt')
    }
    expect(submit.mock.calls.at(-1)[1].body.email).toBe('corrected@example.test')
    expect(sessionStorage.length).toBe(0)
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
    await expect(manager.submit()).rejects.toThrow('Payment already submitted')
  })

  it('keeps the confirmed receipt with the detached answers when switching forms before already_completed', async () => {
    const block = { id: 'payment', type: 'payment', required: false, currency: 'USD',
      amount: '<span mention="true" mention-field-id="total">Total</span>' }
    const form = { ...config(), auto_save: true, properties: [
      block, { id: 'break', type: 'nf-page-break' }, { type: 'number', id: 'total', prefill: 10 },
    ] }
    const key = await restoreInTwoTabs(form)
    submit.mockClear()
    const { createIntent, confirmCardPayment } = mockStripe(block)
    confirmCardPayment.mockResolvedValueOnce({
      paymentIntent: { id: 'pi_second', status: 'succeeded', amount: 1000, currency: 'usd' },
    })
    expect(await manager.nextPage()).toBe(true)
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    await manager.updateConfig(config('other'))
    expect(manager.payment.receipt).toBeNull()
    request.resolve(completed)
    await vi.advanceTimersByTimeAsync(0)
    expect(partial.mock.calls.map(([, body]) => body.submission_hash)).toEqual(['closed', null])
    expect(partial.mock.calls[1][1]).not.toHaveProperty('_stripeReceipt')
    const [answers, receipt] = JSON.parse(localStorage.getItem(key)!)
    expect(answers).toMatchObject({ submission_hash: 'draft', payment: 'pi_second', stripe_payment_intent_id: 'pi_second' })
    expect(receipt).toEqual({ id: 'pi_second', amount: 1000, currency: 'usd', status: 'succeeded' })
    await manager.updateConfig(form)
    expect(await manager.nextPage()).toBe(true)
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject({ submission_hash: 'draft', payment: 'pi_second' })
    expect(createIntent).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  it.each(['before', 'after'])('keeps the first save across interrupted submit when remounted %s the response', async timing => {
    const form = { ...config(), auto_save: true }
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise).mockResolvedValue({ submission_hash: 'original' })
    createManager(form)
    await manager.initialize({ defaultData: { text: 'first' } })
    await vi.advanceTimersByTimeAsync(2000)
    manager.form.text = 'latest'
    await nextTick()
    const finished = manager.submit()
    wrapper.unmount()
    const remount = async () => {
      createManager(form)
      await manager.initialize()
      expect(manager.form.text).toBe('latest')
    }
    if (timing === 'before') {
      await remount()
      await vi.advanceTimersByTimeAsync(2500)
      expect(partial).toHaveBeenCalledOnce()
    }
    request.resolve({ submission_hash: 'original' })
    await expect(finished).rejects.toThrow('no longer active')
    expect(submit).not.toHaveBeenCalled()
    if (timing === 'after') await remount()
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject({ text: 'latest', submission_hash: 'original' })
    expect(partial.mock.calls.slice(1).every(([, body]) => body.submission_hash === 'original')).toBe(true)
    expect(manager.pendingSubmission.get()).toEqual({})
  })

  it.each(['restart', 'sibling'])('does not attach a late first hash to a replacement draft after %s', async action => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'first' } })
    manager.partialSubmission.syncImmediately()
    const finished = manager.submit()
    const replacement = { text: action === 'restart' ? 'first' : 'different' }
    if (action === 'restart') {
      await manager.restart()
      manager.form.text = replacement.text
      await vi.advanceTimersByTimeAsync(1100)
    } else {
      wrapper.unmount()
      localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(replacement))
    }
    request.resolve({ submission_hash: 'obsolete' })
    await expect(finished).rejects.toThrow('no longer active')
    expect(manager.pendingSubmission.get()).toEqual(replacement)
    expect(submit).not.toHaveBeenCalled()
  })

  it('retires the first autosaved hash before a paid POST and never restores it on remount', async () => {
    const { form, confirmCardPayment } = await payPrefilledTotal()
    const saving = Promise.withResolvers()
    const posting = Promise.withResolvers()
    partial.mockReturnValueOnce(saving.promise)
    submit.mockReturnValueOnce(posting.promise)
    manager.partialSubmission.syncImmediately()
    const finished = manager.submit()
    expect(submit).not.toHaveBeenCalled()
    saving.resolve({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(0)
    expect(submit.mock.calls[0][1].body).toMatchObject({ payment: 'pi_current', submission_hash: 'original' })
    expect(manager.pendingSubmission.get()).toEqual({})
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.state.paymentRecovery).toBe('waiting')
    posting.resolve(success)
    await finished
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.state.isSubmitted).toBe(true)
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(manager.partialSubmission.getSubmissionHash()).toBeFalsy()
    expect(partial).toHaveBeenCalledOnce()
    expect(confirmCardPayment).toHaveBeenCalledOnce()
  })

  async function detachFirstSave() {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager()
    await manager.initialize({ defaultData: { text: 'private' } })
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    manager.partialSubmission.syncImmediately()
    wrapper.unmount()
    expect(localStorage.getItem(key)).toBeNull()
    return { key, request }
  }

  it.each(['before', 'after', 'submit'])('reuses the detached first hash without autosaving answers (%s)', async action => {
    const { key, request } = await detachFirstSave()
    const remount = async () => {
      createManager()
      await manager.initialize({ defaultData: { text: 'new' } })
      expect(manager.form.text).toBe('new')
    }
    if (action !== 'after') await remount()
    const finished = action === 'submit' ? manager.submit() : null
    expect(submit).not.toHaveBeenCalled()
    request.resolve({ submission_hash: 'first' })
    await vi.advanceTimersByTimeAsync(0)
    if (!finished) expect(JSON.parse(localStorage.getItem(key)!)).toEqual({ submission_hash: 'first' })
    if (action === 'after') await remount()
    await (finished ?? manager.submit())
    expect(submit.mock.calls[0][1].body).toMatchObject({ text: 'new', submission_hash: 'first' })
    expect(partial).toHaveBeenCalledOnce()
    expect(localStorage.getItem(key)).toBeNull()
  })

  it.each(['sibling', 'restart', 'remount'])('protects ownership of the metadata-only slot on %s', async action => {
    const { key, request } = await detachFirstSave()
    const sibling = { text: 'other', submission_hash: 'other' }
    if (action !== 'sibling') {
      createManager()
      await manager.initialize()
    }
    if (action === 'restart') await manager.restart()
    else localStorage.setItem(key, JSON.stringify(sibling))
    request.resolve({ submission_hash: 'obsolete' })
    await vi.advanceTimersByTimeAsync(0)
    expect(localStorage.getItem(key)).toBe(action === 'restart' ? null : JSON.stringify(sibling))
  })

  it.each(['before', 'after'])('adopts the first pending hash when remounted %s the response', async timing => {
    const form = { ...config(), auto_save: true }
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager(form)
    await manager.initialize({ defaultData: { text: 'first' } })
    await vi.advanceTimersByTimeAsync(2100)
    wrapper.unmount()
    const remount = async () => {
      createManager(form)
      await manager.initialize()
      expect(manager.form.text).toBe('first')
    }
    if (timing === 'before') await remount()
    request.resolve({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(0)
    if (timing === 'after') await remount()
    manager.form.text = 'edited'
    await vi.advanceTimersByTimeAsync(1100)
    expect(manager.pendingSubmission.get()).toEqual({ text: 'edited', submission_hash: 'original' })
    partial.mockResolvedValueOnce({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(1000)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'edited', submission_hash: 'original' })
    await manager.submit()
    expect(submit.mock.calls[0][1].body).toMatchObject({ text: 'edited', submission_hash: 'original' })
    expect(manager.pendingSubmission.get()).toEqual({})
  })

  it.each(['local edit', 'autosave', 'submit', 'sibling', 'restart'])('coordinates a slow first save across remount and edits (%s)', async action => {
    const form = { ...config(), auto_save: true }
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise).mockResolvedValue({ submission_hash: 'original' })
    createManager(form)
    await manager.initialize({ defaultData: { text: 'A' } })
    manager.partialSubmission.syncImmediately()
    wrapper.unmount()
    createManager(form)
    await manager.initialize()
    expect(manager.form.text).toBe('A')
    if (action === 'restart') await manager.restart()
    manager.form.text = 'B'
    await vi.advanceTimersByTimeAsync(1100)
    expect(manager.pendingSubmission.get()).toEqual({ text: 'B' })

    const sibling = { text: 'B', submission_hash: 'other' }
    if (action === 'sibling') localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(sibling))
    const finished = action === 'submit' ? manager.submit() : null
    if (action === 'autosave') await vi.advanceTimersByTimeAsync(1000)
    expect(submit).not.toHaveBeenCalled()
    expect(partial).toHaveBeenCalledOnce()
    request.resolve({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(0)
    if (action === 'restart') {
      expect(manager.pendingSubmission.get()).toEqual({ text: 'B' })
      expect(manager.partialSubmission.getSubmissionHash()).toBeNull()
      return
    }
    if (action === 'local edit' || action === 'autosave') {
      expect(manager.pendingSubmission.get()).toEqual({ text: 'B', submission_hash: 'original' })
    }
    if (action === 'autosave') expect(partial.mock.calls[1][1]).toMatchObject({ text: 'B', submission_hash: 'original' })
    await (finished ?? manager.submit())
    expect(submit.mock.calls[0][1].body).toMatchObject({ text: 'B', submission_hash: 'original' })
    expect(manager.pendingSubmission.get()).toEqual(action === 'sibling' ? sibling : {})
    expect(partial).toHaveBeenCalledTimes(action === 'autosave' ? 2 : 1)
  })

  it.each(['invalid', 'completed'])('handles the first hash when the last field is cleared before unmount (%s)', async action => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const error = { response: { status: 422 } }
    const report = vi.spyOn(console, 'error').mockImplementation(() => {})
    if (action === 'invalid') partial.mockRejectedValueOnce(error)
    else partial.mockResolvedValueOnce({ already_completed: true, submission_hash: 'original' })
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'A' } })
    manager.partialSubmission.syncImmediately()
    manager.form.text = ''
    wrapper.unmount()
    request.resolve({ submission_hash: 'original' })
    await vi.advanceTimersByTimeAsync(0)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: '', submission_hash: 'original' })
    if (action === 'invalid') {
      expect(report).toHaveBeenCalledWith(error)
      expect(manager.pendingSubmission.get()).toEqual({ text: '', submission_hash: 'original' })
    } else {
      expect(manager.pendingSubmission.getSubmissionHash()).toBeNull()
    }
  })

  it.each(['answers', 'hash'])('rejects a sibling draft that changed existing %s', async change => {
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'original' } })
    if (change === 'hash') manager.partialSubmission.setSubmissionHash('original-hash')
    const sibling = { text: change === 'answers' ? 'other' : 'original', submission_hash: 'other-hash' }
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(sibling))
    manager.form.text = 'edited'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[0][1].submission_hash).toBe(change === 'hash' ? 'original-hash' : null)
    expect(manager.pendingSubmission.get()).toEqual(sibling)
    await manager.submit()
    expect(manager.pendingSubmission.get()).toEqual(sibling)
  })

  it('does not recreate a completed answer in the original tab after a successful sync', async () => {
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: '' } })
    manager.form.text = 'saved'
    partial.mockResolvedValueOnce({ submission_hash: 'closed' }).mockResolvedValueOnce(completed)
    await vi.advanceTimersByTimeAsync(2100)
    localStorage.removeItem(manager.pendingSubmission.formPendingSubmissionKey.value)
    await manager.partialSubmission.syncImmediately()
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(manager.pendingSubmission.get()).toEqual({})
  })

  it('keeps the replacement hash when leaving while the fresh save is in flight', async () => {
    await restoreInTwoTabs()
    const fresh = Promise.withResolvers()
    partial.mockResolvedValueOnce(completed).mockReturnValueOnce(fresh.promise)
    manager.form.rows[0][0] = 'edited'
    await vi.advanceTimersByTimeAsync(4100)
    wrapper.unmount()
    fresh.resolve({ submission_hash: 'fresh' })
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial.mock.calls.map(([, body]) => body.submission_hash)).toEqual(['closed', null])
    expect(manager.pendingSubmission.get()).toEqual({ rows: [['edited']], submission_hash: 'fresh' })
  })

  it.each(['unmount', 'switch'])('preserves sibling edits with the same completed hash on %s', async action => {
    const key = await restoreInTwoTabs()
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    manager.form.rows[0][0] = 'edited'
    if (action === 'unmount') wrapper.unmount()
    else await manager.updateConfig({ ...config('second'), auto_save: true, enable_partial_submissions: false },
      { defaultData: { text: 'next form' } })
    const sibling = { rows: [['sibling']], submission_hash: 'closed' }
    localStorage.setItem(key, JSON.stringify(sibling))
    request.resolve(completed)
    await vi.advanceTimersByTimeAsync(3000)
    expect(JSON.parse(localStorage.getItem(key)!)).toEqual(sibling)
    if (action === 'switch') expect(manager.pendingSubmission.get()).toEqual({ text: 'next form' })
    expect(partial).toHaveBeenCalledOnce()
  })

  it('does not retry a fresh save indefinitely when the API reports completion without a hash', async () => {
    await restoreInTwoTabs()
    partial.mockResolvedValueOnce(completed).mockResolvedValue({ already_completed: true, submission_hash: null })
    manager.form.rows[0][0] = 'edited'
    await vi.advanceTimersByTimeAsync(12000)
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial.mock.calls.map(([, body]) => body.submission_hash)).toEqual(['closed', null])
  })

  it('only retires the hash when a value match does not identify the submitted draft', async () => {
    partial.mockResolvedValueOnce({ already_completed: true, submission_hash: null })
    createManager({ ...config(), auto_save: true })
    const answers = { email: 'match@example.test', notes: 'unsaved changes' }
    await manager.initialize({ defaultData: answers })
    manager.partialSubmission.setSubmissionHash('original')
    await vi.advanceTimersByTimeAsync(5000)
    expect(manager.pendingSubmission.get()).toEqual(answers)
    expect(partial).toHaveBeenCalledOnce()
    manager.form.notes = 'last edit'
    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(0)
    expect(partial.mock.calls[1][1]).toMatchObject({ notes: 'last edit', submission_hash: null })
  })

  it.each(['active', 'detached'])('preserves unsaved fields on a 422 after a hashless value match (%s)', async action => {
    const saving = Promise.withResolvers()
    const posting = Promise.withResolvers()
    partial.mockReturnValueOnce(saving.promise)
    submit.mockReturnValueOnce(posting.promise)
    const form = { ...config(), auto_save: true }
    const answers = { email: 'match@example.test', notes: 'unsaved changes' }
    createManager(form)
    await manager.initialize({ defaultData: answers })
    await vi.advanceTimersByTimeAsync(2000)
    const finished = manager.submit()
    saving.resolve({ already_completed: true, submission_hash: null })
    await vi.advanceTimersByTimeAsync(0)
    expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    if (action === 'detached') wrapper.unmount()
    const error = { response: { status: 422 } }
    posting.reject(error)
    await expect(finished).rejects.toBe(error)
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial).toHaveBeenCalledOnce()
    expect(manager.pendingSubmission.get()).toEqual(answers)
    if (action === 'detached') {
      createManager(form)
      await manager.initialize()
      expect(manager.form.data()).toEqual(answers)
    }
    manager.form.notes = 'corrected'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[1][1]).toMatchObject({ notes: 'corrected', submission_hash: null })
  })

  it('retires a completed restored draft, waits for an edit and never recycles its hash', async () => {
    partial.mockResolvedValueOnce(completed)
    createManager({ ...config(), auto_save: true })
    const key = manager.pendingSubmission.formPendingSubmissionKey.value
    localStorage.setItem(key, JSON.stringify({ text: 'old', submission_hash: 'closed' }))
    await manager.initialize()
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[0][1].submission_hash).toBe('closed')
    expect(manager.partialSubmission.getSubmissionHash()).toBeNull()
    expect(manager.form.data()).toEqual({ text: 'old' })
    expect(localStorage.getItem(key)).toBeNull()
    window.dispatchEvent(new Event('beforeunload'))
    window.dispatchEvent(new Event('blur'))
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledOnce()
    manager.form.text = 'new'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'new', submission_hash: null })
    expect(manager.pendingSubmission.get()).toEqual({ text: 'new', submission_hash: 'draft' })
  })

  it('does not use a completed hash for final submission waiting on a partial save', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value,
      JSON.stringify({ text: 'old', submission_hash: 'closed' }))
    await manager.initialize()
    await vi.advanceTimersByTimeAsync(2100)
    manager.form.text = 'new'
    const finished = manager.submit()
    request.resolve(completed)
    await finished
    expect(submit.mock.calls[0][1].body.text).toBe('new')
    expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(partial).toHaveBeenCalledOnce()
  })

  it.each(['active', 'detached'])('preserves a newer tab draft after already_completed (%s)', async (action) => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'old' } })
    manager.partialSubmission.setSubmissionHash('closed')
    await vi.advanceTimersByTimeAsync(2100)
    const newer = { text: 'new tab', submission_hash: 'new-draft' }
    localStorage.setItem(manager.pendingSubmission.formPendingSubmissionKey.value, JSON.stringify(newer))
    if (action === 'detached') {
      manager.form.text = 'trailing'
      wrapper.unmount()
    }
    request.resolve(completed)
    await vi.advanceTimersByTimeAsync(3000)
    expect(manager.pendingSubmission.get()).toEqual(newer)
    expect(partial).toHaveBeenCalledOnce()
    if (action === 'active') {
      manager.form.text = 'different answer'
      await vi.advanceTimersByTimeAsync(2100)
      expect(partial.mock.calls[1][1].submission_hash).toBeNull()
      expect(manager.pendingSubmission.get()).toEqual(newer)
    }
  })

  it('can persist edits after the submitting tab has already removed shared storage', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    const form = { ...config(), auto_save: true }
    createManager(form)
    await manager.initialize({ defaultData: { text: 'shared' } })
    manager.partialSubmission.setSubmissionHash('closed')
    const original = manager
    const originalWrapper = wrapper
    createManager(form)
    await manager.initialize()
    const saving = manager.partialSubmission.syncImmediately()
    expect(partial.mock.calls[0][1].submission_hash).toBe('closed')
    await original.submit()
    originalWrapper.unmount()
    expect(manager.pendingSubmission.get()).toEqual({})
    manager.form.text = 'second tab'
    await vi.advanceTimersByTimeAsync(2100)
    request.resolve(completed)
    await saving
    await vi.advanceTimersByTimeAsync(3000)
    expect(partial).toHaveBeenCalledTimes(2)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'second tab', submission_hash: null })
    expect(manager.pendingSubmission.get()).toEqual({ text: 'second tab', submission_hash: 'draft' })
  })

  it.each(['unchanged', 'edited'])('restores only uncompleted answers on a detached 422 after already_completed (%s)', async action => {
    const saving = Promise.withResolvers()
    const posting = Promise.withResolvers()
    partial.mockReturnValueOnce(saving.promise)
    submit.mockReturnValueOnce(posting.promise)
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'old' } })
    manager.partialSubmission.setSubmissionHash('closed')
    await vi.advanceTimersByTimeAsync(2100)
    if (action === 'edited') manager.form.text = 'new'
    const finished = manager.submit()
    saving.resolve(completed)
    await vi.advanceTimersByTimeAsync(0)
    expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    wrapper.unmount()
    const error = { response: { status: 422 }, data: { errors: { text: ['invalid'] } } }
    posting.reject(error)
    await expect(finished).rejects.toBe(error)
    expect(manager.pendingSubmission.get()).toEqual(action === 'edited' ? { text: 'new' } : {})
    expect(partial).toHaveBeenCalledOnce()
  })

  it('does not silently recreate unchanged completed answers on final validation failure', async () => {
    const request = Promise.withResolvers()
    partial.mockReturnValueOnce(request.promise)
    submit.mockRejectedValueOnce(new Error('invalid'))
    createManager({ ...config(), auto_save: true })
    await manager.initialize({ defaultData: { text: 'old' } })
    manager.partialSubmission.setSubmissionHash('closed')
    await vi.advanceTimersByTimeAsync(2100)
    const finished = manager.submit()
    request.resolve(completed)
    await expect(finished).rejects.toThrow('invalid')
    await vi.advanceTimersByTimeAsync(3000)
    expect(submit.mock.calls[0][1].body).not.toHaveProperty('submission_hash')
    expect(manager.pendingSubmission.get()).toEqual({})
    expect(partial).toHaveBeenCalledOnce()
    manager.form.text = 'corrected'
    await vi.advanceTimersByTimeAsync(2100)
    expect(partial.mock.calls[1][1]).toMatchObject({ text: 'corrected', submission_hash: null })
  })

  it('uses the same-origin target for local messages in a srcdoc frame', async () => {
    createManager({ ...config(), enable_partial_submissions: false })
    await manager.initialize()
    const frame = { location: { origin: 'null', href: 'about:srcdoc' }, parent: { postMessage: vi.fn() }, postMessage: vi.fn() }
    vi.stubGlobal('window', frame)
    await expect(manager.submit()).resolves.toEqual(success)
    expect(frame.postMessage).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({ type: 'form-submitted' }), '/')
  })

  it('retains explicit sharing and redirects even if the local bridge throws', async () => {
    createManager({ ...config(), enable_partial_submissions: false, share_submission_data_with_parent: true })
    await manager.initialize({ defaultData: { choice: false } })
    const frame = {
      location: { origin: 'https://form.example', href: 'https://form.example/start' },
      parent: { postMessage: vi.fn() },
      postMessage: vi.fn(() => { throw new Error('Injected bridge error') }),
      reportError: vi.fn(),
    }
    vi.stubGlobal('window', frame)
    const result = { ...success, redirect: true, redirect_url: 'https://form.example/thanks' }
    submit.mockResolvedValueOnce(result)
    await expect(manager.submit()).resolves.toEqual(result)
    expect(frame.parent.postMessage).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({
      submission_data: { choice: false },
    }), '*')
    expect(frame.reportError).toHaveBeenCalledOnce()
    expect(frame.location.href).toBe(result.redirect_url)
  })

  it.each(['parent', 'self'])('keeps success and delivers the other notification when %s throws', async (target) => {
    const parent = { postMessage: vi.fn() }
    vi.spyOn(window, 'parent', 'get').mockReturnValue(parent as unknown as Window)
    const error = new DOMException('Cannot clone', 'DataCloneError')
    const report = vi.fn()
    vi.stubGlobal('reportError', report)
    vi.mocked(target === 'parent' ? parent.postMessage : window.postMessage).mockImplementationOnce(() => { throw error })
    createManager()
    await manager.initialize({ urlParams: new URLSearchParams('utm_source=sample') })
    manager.form.answer = { rows: [[false, 0, 'été']] }
    await expect(manager.submit()).resolves.toEqual(success)
    expect(manager.state.isSubmitted).toBe(true)
    expect(report).toHaveBeenCalledExactlyOnceWith(error)
    expect(parent.postMessage).toHaveBeenCalledOnce()
    expect(parent.postMessage.mock.calls[0][0]).not.toHaveProperty('submission_data')
    expect(parent.postMessage.mock.calls[0][0]).not.toHaveProperty('meta')
    expect(window.postMessage).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({
      submission_data: { answer: { rows: [[false, 0, 'été']] } },
      meta: { attribution: { utm_source: 'sample' } },
    }), window.location.origin)
    window.dispatchEvent(new Event('beforeunload'))
    await vi.advanceTimersByTimeAsync(5000)
    expect(partial).not.toHaveBeenCalled()
  })
})
