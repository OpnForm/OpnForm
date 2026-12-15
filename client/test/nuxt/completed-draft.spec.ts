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
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.resetAllMocks()
})

async function openDraft(autoSave = true) {
  vi.useFakeTimers()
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
  onTestFinished(() => wrapper.unmount())
  const key = manager.pendingSubmission.formPendingSubmissionKey.value
  localStorage.setItem(key, JSON.stringify({ name: 'First', submission_hash: 'closed' }))
  await manager.initialize()
  manager.form.update({ name: 'Second' })
  vi.mocked(formsApi.submissions.answer).mockResolvedValue({ submission_hash: 'closed' })
  await vi.advanceTimersByTimeAsync(3000)
  return { manager, key }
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
  manager.form.update({ name: 'Revised' })
  await vi.advanceTimersByTimeAsync(3000)
  expect(formsApi.submissions.answer).toHaveBeenCalledTimes(1)
  expect(apiService.mutate).toHaveBeenCalledTimes(1)

  await manager.submit()
  const body = vi.mocked(apiService.mutate).mock.calls[1][1].body
  expect(body.name).toBe('Revised')
  expect(body.submission_hash).toBeFalsy()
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
