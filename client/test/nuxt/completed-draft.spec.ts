import { afterEach, expect, it, onTestFinished, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { apiService, formsApi } from '~/api'
import { useFormManager } from '~/lib/forms/composables/useFormManager'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('~/api', () => ({
  apiService: { mutate: vi.fn() },
  formsApi: { submissions: { answer: vi.fn() } },
}))

afterEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.resetAllMocks()
})

function mountForm(autoSave = true) {
  let manager!: ReturnType<typeof useFormManager>
  const wrapper = mount(defineComponent({
    setup() {
      manager = useFormManager({
        id: 82, slug: 'feedback', properties: [{ id: 'name', type: 'text', name: 'Name' }],
        form_pending_submission_key: 'feedback-draft', auto_save: autoSave, enable_partial_submissions: true,
      })
      return () => h('div')
    },
  }))
  const unmount = () => { if (wrapper.exists()) wrapper.unmount() }
  onTestFinished(unmount)
  const key = manager.pendingSubmission.formPendingSubmissionKey.value
  return { manager, key, unmount }
}

async function openDraft(autoSave = true) {
  vi.useFakeTimers()
  const { manager, key, unmount } = mountForm(autoSave)
  localStorage.setItem(key, JSON.stringify({ name: 'First', submission_hash: 'closed' }))
  await manager.initialize()
  manager.form.update({ name: 'Second' })
  vi.mocked(formsApi.submissions.answer).mockResolvedValue({ submission_hash: 'closed' })
  await vi.advanceTimersByTimeAsync(3000)
  return { manager, key, unmount }
}

it.each([true, false])('keeps answers and retries only on request after another tab completes the draft (autosave %s)', async (autoSave) => {
  const { manager, key } = await openDraft(autoSave)
  localStorage.removeItem(key) // The first tab finished.
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValueOnce(conflict).mockResolvedValueOnce({ type: 'success' })

  await expect(manager.submit()).rejects.toBe(conflict)
  expect(vi.mocked(apiService.mutate).mock.calls[0][1].body.submission_hash).toBe('closed')
  expect(conflict).toMatchObject({ message: expect.stringContaining('Submit again to send your changes') })
  expect(manager.form.data().name).toBe('Second')
  if (!autoSave) {
    expect(JSON.stringify(localStorage)).not.toContain('Second')
    expect(JSON.stringify(sessionStorage)).not.toContain('Second')
  }
  manager.form.update({ name: 'Revised' })
  await vi.advanceTimersByTimeAsync(3000)
  expect(formsApi.submissions.answer).toHaveBeenCalledTimes(1)
  expect(apiService.mutate).toHaveBeenCalledTimes(1)

  await manager.submit()
  const body = vi.mocked(apiService.mutate).mock.calls[1][1].body
  expect(body.name).toBe('Revised')
  expect(body.submission_hash).toBeFalsy()
})

it.each(['before', 'after'] as const)('restores unsent answers when the first tab clears the draft %s the 409', async (order) => {
  const { manager, key, unmount } = await openDraft()
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValueOnce(conflict).mockRejectedValueOnce(conflict)
    .mockResolvedValueOnce({ type: 'success' })
  if (order === 'before') localStorage.removeItem(key)
  await expect(manager.submit()).rejects.toBe(conflict)
  if (order === 'after') localStorage.removeItem(key)
  unmount()

  const { manager: reopened } = mountForm()
  await reopened.initialize()
  expect(reopened.form.data().name).toBe('Second')
  await vi.advanceTimersByTimeAsync(3000)
  expect(formsApi.submissions.answer).toHaveBeenLastCalledWith('feedback', expect.objectContaining({
    name: 'Second', submission_hash: 'closed',
  }))
  expect(apiService.mutate).toHaveBeenCalledTimes(1)
  await expect(reopened.submit()).rejects.toBe(conflict)
  expect(vi.mocked(apiService.mutate).mock.calls[1][1].body.submission_hash).toBe('closed')
  await reopened.submit()
  const sent = vi.mocked(apiService.mutate).mock.calls[2][1].body
  expect(sent.name).toBe('Second')
  expect(sent.submission_hash).toBeFalsy()
  expect(reopened.pendingSubmission.get().name).toBeUndefined()
})

it.each(['before', 'after'])('protects another draft created %s the conflict is reported', async (order) => {
  const { manager, key, unmount } = await openDraft()
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValueOnce(conflict).mockRejectedValueOnce(conflict)
    .mockResolvedValueOnce({ type: 'success' })
  const other = { name: 'New response', submission_hash: 'new-draft' }
  const pending = manager.submit()
  if (order === 'before') localStorage.setItem(key, JSON.stringify(other))
  await expect(pending).rejects.toBe(conflict)
  if (order === 'after') localStorage.setItem(key, JSON.stringify(other))
  manager.form.update({ name: 'Revised' })
  await vi.advanceTimersByTimeAsync(3000)
  expect(JSON.parse(localStorage.getItem(key)!)).toEqual(other)
  unmount()

  const { manager: reopened } = mountForm()
  await reopened.initialize()
  expect(reopened.form.data().name).toBe('Revised')
  await expect(reopened.submit()).rejects.toBe(conflict)
  expect(vi.mocked(apiService.mutate).mock.calls[1][1].body.submission_hash).toBe('closed')
  await reopened.submit()
  expect(vi.mocked(apiService.mutate).mock.calls[2][1].body.submission_hash).toBeFalsy()
  expect(JSON.parse(localStorage.getItem(key)!)).toEqual(other)
})

it.each([true, false])('uses a shared fallback only when safe if session storage is full (empty slot %s)', async (empty) => {
  const { manager, key } = await openDraft()
  localStorage.removeItem(key)
  const other = JSON.stringify({ name: 'Another tab' })
  const write = Storage.prototype.setItem
  vi.spyOn(Storage.prototype, 'setItem').mockImplementation(function (this: Storage, key, value) {
    if (this === sessionStorage) throw new DOMException('Storage quota reached', 'QuotaExceededError')
    write.call(this, key, value)
  })
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValueOnce(conflict).mockResolvedValueOnce({ type: 'success' })
  const pending = manager.submit()
  if (!empty) localStorage.setItem(key, other)
  await expect(pending).rejects.toBe(conflict)
  if (empty) {
    expect(JSON.parse(localStorage.getItem(key)!)).toMatchObject({ name: 'Second', submission_hash: 'closed' })
  } else {
    expect(localStorage.getItem(key)).toBe(other)
  }
  await manager.submit()
  expect(vi.mocked(apiService.mutate).mock.calls[1][1].body.name).toBe('Second')
  expect(localStorage.getItem(key)).toBe(empty ? null : other)
})

it('keeps the closed hash for background sync and automatic submission after reloading', async () => {
  const { manager, key } = await openDraft()
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValue(conflict)
  await expect(manager.submit()).rejects.toBe(conflict)
  expect(JSON.parse(localStorage.getItem(key)!)).toMatchObject({ name: 'Second', submission_hash: 'closed' })

  await manager.initialize()
  await expect(manager.submit()).rejects.toBe(conflict)
  expect(vi.mocked(apiService.mutate).mock.calls[1][1].body.submission_hash).toBe('closed')

  await manager.initialize()
  await vi.advanceTimersByTimeAsync(3000)
  expect(formsApi.submissions.answer).toHaveBeenLastCalledWith('feedback', expect.objectContaining({ submission_hash: 'closed' }))
})

it.each([
  ['another conflict', { status: 409, data: { code: 'other_conflict' } }],
  ['validation', { status: 422, data: { errors: { name: ['Required'] } } }],
  ['network failure', new Error('Connection lost')],
  ['active checkout', { status: 409, data: { code: 'draft_completed' } }],
] as const)('keeps syncing the same draft on %s', async (scenario, error) => {
  const { manager } = await openDraft()
  if (scenario === 'active checkout') vi.spyOn(manager.payment, 'hasCheckout').mockReturnValue(true)
  vi.mocked(apiService.mutate).mockRejectedValueOnce(error)
  await expect(manager.submit()).rejects.toBe(error)
  await vi.advanceTimersByTimeAsync(3000)
  expect(formsApi.submissions.answer).toHaveBeenCalledTimes(2)
  expect(formsApi.submissions.answer).toHaveBeenLastCalledWith('feedback', expect.objectContaining({ submission_hash: 'closed' }))
})

it.each([true, false])('keeps a different draft created between conflict and retry with autosave %s', async (autoSave) => {
  const { manager, key } = await openDraft(autoSave)
  localStorage.removeItem(key)
  const conflict = { status: 409, data: { code: 'draft_completed' } }
  vi.mocked(apiService.mutate).mockRejectedValueOnce(conflict).mockResolvedValueOnce({ type: 'success' })
  await expect(manager.submit()).rejects.toBe(conflict)

  const replacement = { submission_hash: 'new-draft' }
  localStorage.setItem(key, JSON.stringify(replacement))
  await manager.submit()

  const requests = vi.mocked(apiService.mutate).mock.calls.map(call => call[1].body.submission_hash ?? null)
  expect(requests).toEqual(['closed', null])
  expect(JSON.parse(localStorage.getItem(key) ?? 'null')).toEqual(replacement)
})
