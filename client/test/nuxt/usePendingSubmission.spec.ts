import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { ref, computed, nextTick, effectScope } from 'vue'
import { usePendingSubmission } from '../../lib/forms/composables/usePendingSubmission.js'

const { storageRefs } = vi.hoisted(() => ({
  storageRefs: new Map()
}))

vi.mock('@vueuse/core', async (importOriginal) => {
  const { ref } = await import('vue')
  const { watchThrottled } = await importOriginal<typeof import('@vueuse/core')>()

  return {
    useStorage: (key, defaultValue = null) => {
      if (!storageRefs.has(key)) {
        storageRefs.set(key, ref(defaultValue))
      }

      return storageRefs.get(key)
    },
    watchThrottled
  }
})

describe('usePendingSubmission', () => {
  const scopes = []
  beforeEach(() => {
    vi.useFakeTimers()
    storageRefs.clear()
    window.history.replaceState({}, '', '/forms/test')
  })

  afterEach(() => {
    scopes.splice(0).forEach(scope => scope.stop())
    vi.clearAllTimers()
    vi.useRealTimers()
    storageRefs.clear()
  })

  function createPendingSubmission(configOverrides = {}, initialFormData = {}) {
    const formConfig = ref({
      form_pending_submission_key: 'pending-submission-test',
      auto_save: false,
      enable_partial_submissions: false,
      ...configOverrides
    })
    const formData = ref(initialFormData)
    const scope = effectScope()
    scopes.push(scope)
    const pendingSubmission = scope.run(() => usePendingSubmission(formConfig, computed(() => formData.value)))!

    return {
      formData,
      pendingSubmission
    }
  }

  async function flushAutosave() {
    await nextTick()
    await vi.advanceTimersByTimeAsync(1000)
  }

  it('stores submission hash when only partial submissions are enabled', () => {
    const { pendingSubmission } = createPendingSubmission({
      auto_save: false,
      enable_partial_submissions: true
    })

    pendingSubmission.setSubmissionHash('submission-hash-1')

    expect(pendingSubmission.getSubmissionHash()).toBe('submission-hash-1')
    expect(pendingSubmission.get()).toEqual({
      submission_hash: 'submission-hash-1'
    })
  })

  it('preserves submission hash when autosave updates the stored draft', async () => {
    const { formData, pendingSubmission } = createPendingSubmission({
      auto_save: true,
      enable_partial_submissions: true
    }, {
      name: 'Initial value'
    })

    pendingSubmission.setSubmissionHash('submission-hash-2')
    formData.value = {
      name: 'Updated value'
    }

    await flushAutosave()

    expect(pendingSubmission.get()).toEqual({
      name: 'Updated value',
      submission_hash: 'submission-hash-2'
    })
    expect(pendingSubmission.getSubmissionHash()).toBe('submission-hash-2')
  })

  it('reloads payment, answers and submission hash from the same tab after another tab saves', async () => {
    const config = { auto_save: true, enable_partial_submissions: true, properties: [{ type: 'payment' }] }
    const original = createPendingSubmission(config, { name: 'Checkout answer' })
    try {
      original.pendingSubmission.setSubmissionHash('draft-for-checkout')
      original.pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
      original.formData.value = { name: 'Current checkout answer' }
      await flushAutosave()

      const key = original.pendingSubmission.formPendingSubmissionKey.value
      storageRefs.get(key).value = JSON.stringify({ name: 'Different tab', submission_hash: 'different-draft' })

      const reopened = createPendingSubmission(config).pendingSubmission
      expect(reopened.get()).toEqual({ name: 'Current checkout answer', submission_hash: 'draft-for-checkout' })
      expect(reopened.getSubmissionHash()).toBe('draft-for-checkout')
      expect(reopened.getPaymentRetry()?.intent).toBe('pi_current')

      reopened.clear()
      reopened.setSubmissionHash(null)
      expect(JSON.parse(storageRefs.get(key).value)).toEqual({ name: 'Different tab', submission_hash: 'different-draft' })
    } finally {
      original.pendingSubmission.clear()
    }
  })

  it('clears its own draft even when checkout finishes before the next autosave tick', () => {
    const { pendingSubmission, formData } = createPendingSubmission({
      auto_save: true, properties: [{ type: 'payment' }], form_pending_submission_key: 'paid-draft-quick',
    })
    formData.value = { answer: 'Latest answer' }
    pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })

    const key = pendingSubmission.formPendingSubmissionKey.value
    expect(JSON.parse(storageRefs.get(key).value)).toMatchObject({ answer: 'Latest answer', submission_hash: null })

    pendingSubmission.clear()
    expect(storageRefs.get(key).value).toBeNull()
  })

  it('keeps a paid tab’s draft when another tab autosaves or submits without a checkout', async () => {
    const config = {
      auto_save: true, enable_partial_submissions: true, properties: [{ type: 'payment' }],
      form_pending_submission_key: 'paid-draft-optional',
    }
    const original = createPendingSubmission(config, { answer: 'Paid answer' }).pendingSubmission

    try {
      original.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
      window.sessionStorage.removeItem(`${original.formPendingSubmissionKey.value}-payment-retry`)

      const other = createPendingSubmission(config, { answer: 'Other tab' })
      expect(other.pendingSubmission.getPaymentRetry()).toBeNull()
      other.pendingSubmission.setSubmissionHash('other-draft')
      other.formData.value = { answer: 'Updated answer in the other tab' }
      await flushAutosave()

      const key = original.formPendingSubmissionKey.value
      expect(JSON.parse(storageRefs.get(key).value)).toMatchObject({ answer: 'Paid answer' })
      expect(createPendingSubmission(config).pendingSubmission.get()).toEqual({
        answer: 'Updated answer in the other tab', submission_hash: 'other-draft',
      })

      other.pendingSubmission.clear()
      other.pendingSubmission.setSubmissionHash(null)
      expect(JSON.parse(storageRefs.get(key).value)).toMatchObject({ answer: 'Paid answer' })

      // A new tab can restore the paid checkout only by reading its matching shared draft.
      const reopened = createPendingSubmission(config)
      const draft = reopened.pendingSubmission.get()
      expect(draft).toEqual({ answer: 'Paid answer', submission_hash: null })
      reopened.formData.value = draft
      reopened.pendingSubmission.restorePaymentRetry(draft)
      expect(reopened.pendingSubmission.getPaymentRetry()?.intent).toBe('pi_current')
    } finally {
      original.clear()
    }
  })

  it('releases its shared draft marker when checkout is canceled before autosave runs', () => {
    const { pendingSubmission } = createPendingSubmission({
      auto_save: true, properties: [{ type: 'payment' }], form_pending_submission_key: 'paid-draft-canceled',
    }, { answer: 'Latest answer' })
    pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })
    pendingSubmission.setPaymentRetry(null)

    const key = pendingSubmission.formPendingSubmissionKey.value
    expect(JSON.parse(storageRefs.get(key).value)).toEqual({ answer: 'Latest answer', submission_hash: null })
    pendingSubmission.clear()
    expect(storageRefs.get(key).value).toBeNull()
  })

  it('uses a shared submission hash only when the payment form actually restores its saved draft', () => {
    const config = {
      auto_save: true, enable_partial_submissions: true, properties: [{ type: 'payment' }],
      form_pending_submission_key: 'paid-draft-ownership',
    }
    const { pendingSubmission } = createPendingSubmission(config)

    try {
      pendingSubmission.get()
      const key = pendingSubmission.formPendingSubmissionKey.value
      storageRefs.get(key).value = JSON.stringify({ answer: 'Saved answer', submission_hash: 'saved-hash' })
      expect(pendingSubmission.getSubmissionHash()).toBeNull()

      pendingSubmission.restorePaymentRetry(pendingSubmission.get())
      expect(pendingSubmission.getSubmissionHash()).toBe('saved-hash')
    } finally {
      pendingSubmission.clear()
    }
  })

  it('preserves the checkout and its hash if session storage cannot hold the full draft', () => {
    const config = {
      auto_save: true, enable_partial_submissions: true, properties: [{ type: 'payment' }],
      form_pending_submission_key: 'paid-draft-quota',
    }
    const { pendingSubmission } = createPendingSubmission(config, { answer: 'A large answer' })
    const write = Storage.prototype.setItem
    const limitedStorage = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(function (this: Storage, key, value) {
      if (key.endsWith('-payment-retry') && JSON.parse(value).draft) {
        throw new DOMException('Storage quota reached', 'QuotaExceededError')
      }
      write.call(this, key, value)
    })

    try {
      pendingSubmission.setSubmissionHash('owned-hash')
      pendingSubmission.setPaymentRetry({ field: 'payment', intent: 'pi_current', token: 'retry-token' })

      const reopened = createPendingSubmission(config).pendingSubmission
      expect(reopened.get()).toEqual({ answer: 'A large answer', submission_hash: 'owned-hash' })
      expect(reopened.getSubmissionHash()).toBe('owned-hash')
      expect(reopened.getPaymentRetry()?.intent).toBe('pi_current')

      const key = reopened.formPendingSubmissionKey.value
      const ownedDraft = storageRefs.get(key).value
      storageRefs.get(key).value = JSON.stringify({ answer: 'Different tab', submission_hash: 'another-draft' })
      expect(reopened.get()).toEqual({})
      storageRefs.get(key).value = ownedDraft
      reopened.clear()
      expect(storageRefs.get(key).value).toBeNull()
    } finally {
      limitedStorage.mockRestore()
      pendingSubmission.clear()
    }
  })

  it('keeps a stored draft intact while server answers hydrate, then autosaves restored answers', async () => {
    const { formData, pendingSubmission } = createPendingSubmission({ auto_save: true })
    formData.value = { choice: true, feedback: 'Saved answer' }
    await flushAutosave()

    pendingSubmission.pauseAutosave()
    formData.value = { choice: false, feedback: 'Server prefill' }
    await flushAutosave()
    expect(pendingSubmission.get()).toEqual({ choice: true, feedback: 'Saved answer' })

    formData.value = pendingSubmission.get()
    pendingSubmission.resumeAutosave()
    await flushAutosave()
    formData.value = { choice: false, feedback: 'Updated answer' }
    await flushAutosave()
    expect(pendingSubmission.get()).toEqual({ choice: false, feedback: 'Updated answer' })
  })

  it('does not recreate a cleared draft from a queued autosave after submission', async () => {
    const { formData, pendingSubmission } = createPendingSubmission({ auto_save: true })
    formData.value = { feedback: 'First answer' }
    await nextTick()
    formData.value = { feedback: 'Submitted answer' }
    await nextTick()
    expect(pendingSubmission.get()).toEqual({ feedback: 'First answer' })

    pendingSubmission.pauseAutosave()
    pendingSubmission.clear()
    await vi.advanceTimersByTimeAsync(1100)

    expect(pendingSubmission.get()).toEqual({})
  })

  it('saves current answers when refilling before an earlier autosave timer expires', async () => {
    const { formData, pendingSubmission } = createPendingSubmission({ auto_save: true })
    formData.value = { feedback: 'First answer' }
    await nextTick()
    formData.value = { feedback: 'Submitted answer' }
    await nextTick()

    pendingSubmission.pauseAutosave()
    pendingSubmission.clear()
    formData.value = { feedback: 'Fresh prefill' }
    pendingSubmission.resumeAutosave()
    await flushAutosave()
    expect(pendingSubmission.get()).toEqual({ feedback: 'Fresh prefill' })

    formData.value = { feedback: 'New answer' }
    await flushAutosave()
    expect(pendingSubmission.get()).toEqual({ feedback: 'New answer' })
  })
})
