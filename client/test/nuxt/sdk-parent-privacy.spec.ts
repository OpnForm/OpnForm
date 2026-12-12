import { enableAutoUnmount, mount } from '@vue/test-utils'
import { nextTick, reactive, ref } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import SdkBridgeHost from '~/components/open/forms/components/SdkBridgeHost.client.vue'

enableAutoUnmount(afterEach)

const origin = 'https://embedder.example.test'
const parent = { postMessage: vi.fn() }
const originalParent = Object.getOwnPropertyDescriptor(window, 'parent')
const attribution = { utm_source: 'private-campaign' }
const submission = { submissionId: 'private-edit-id', completionTime: 12 }
const errors = { email: ['Invalid private-answer'] }

function receive(type, fields) {
  window.dispatchEvent(new MessageEvent('message', {
    source: parent as unknown as Window,
    origin,
    data: { type: 'opnform:' + type, formSlug: 'demo', _sdkToken: 'test-token', ...fields },
  }))
}

function command(requestId, command, payload = {}) {
  receive('command', { command, requestId, payload })
}

function messages() {
  return parent.postMessage.mock.calls.map(([message]) => message)
}

function start(sharing, waitForReady = true) {
  const form = reactive({ slug: 'demo', id: 42, share_submission_data_with_parent: sharing })
  const answers = reactive({ email: 'private-prefill' })
  const validation = ref({})
  const manager = {
    form: { name: '', reset: vi.fn(), data: () => answers, errors: { all: () => validation.value } },
    state: reactive({ currentPage: 0 }),
    structure: { value: { pageCount: { value: 2 } } },
    attribution: ref(attribution),
    fieldState: { isFieldVisible: vi.fn(() => false) },
    submit: vi.fn().mockRejectedValue(new Error('private-submit-error')),
  }
  const wrapper = mount(SdkBridgeHost, { props: { form, formManager: manager } })
  const bridge = wrapper.vm
  const local = window.opnform.get('demo')
  if (waitForReady) vi.advanceTimersByTime(100)
  return { bridge, local, form, answers, validation, manager }
}

describe('SDK parent privacy', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    Object.defineProperty(window, 'parent', { configurable: true, value: parent })
    vi.spyOn(window, 'postMessage').mockImplementation((data, targetOrigin) => {
      expect(targetOrigin).toBe(window.location.origin)
      window.dispatchEvent(new MessageEvent('message', { source: window, data: structuredClone(data) }))
    })
  })

  afterEach(() => {
    window.removeEventListener('message', window.opnform._messageHandler)
    delete window.opnform
    Object.defineProperty(window, 'parent', originalParent)
    vi.restoreAllMocks()
    vi.useRealTimers()
    parent.postMessage.mockClear()
  })

  it.each([false, true])('includes early validation in ready only with answer sharing (%s)', async sharing => {
    const { validation } = start(sharing, false)
    validation.value = errors
    await nextTick()
    await vi.advanceTimersByTimeAsync(100)
    expect(messages().map(message => message.event)).toEqual(['error', 'ready'])
    const ready = messages()[1].payload
    if (sharing) expect(ready.errors).toEqual(errors)
    else expect(ready).not.toHaveProperty('errors')
  })

  it.each([undefined, false, 'true', 1])('limits notifications to metadata with sharing = %s', async (sharing) => {
    const { bridge, local, answers, validation, manager } = start(sharing)
    const onChange = vi.fn()
    const onSubmit = vi.fn()
    local.on('dataChange', onChange)
    local.on('submit', onSubmit)
    expect(local.isReady()).toBe(true)
    expect(local.getData()).toEqual({ email: 'private-prefill' })

    answers.email = 'private-answer'
    validation.value = errors
    manager.state.currentPage = 1
    await nextTick()
    bridge.onSubmitStart()
    bridge.onSubmitError(errors)
    bridge.onSubmitSuccess(submission)
    bridge.emitEvent('future', { nested: answers, attribution })
    bridge.onReset()

    expect(messages().map(({ event, payload }) => [event, payload])).toEqual([
      ['ready', { slug: 'demo', id: 42, currentPage: { index: 0, total: 2 }, darkMode: false }],
      ['dataChange', {}],
      ['error', {}],
      ['pageChange', { fromPage: 0, toPage: 1, currentPage: 1, totalPages: 2 }],
      ['nextPage', { currentPage: 1, totalPages: 2 }],
      ['submitStart', {}],
      ['submitError', {}],
      ['submit', { completionTime: 12 }],
      ['future', {}],
      ['reset', {}],
    ])
    expect(JSON.stringify(messages())).not.toContain('private-')
    expect(onChange).toHaveBeenCalledWith(expect.objectContaining({
      changedField: 'email', previousValue: 'private-prefill', newValue: 'private-answer', data: answers,
    }))
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ ...submission, data: answers, meta: { attribution } }))
    expect(local.getErrors()).toEqual(errors)
  })

  it('keeps command acknowledgments but withholds derived state and synchronous and asynchronous errors', async () => {
    const { manager } = start(false)
    receive('handshake', { parentOrigin: origin })
    parent.postMessage.mockClear()
    manager.form.reset.mockImplementation(() => { throw new Error('private-reset-error') })
    vi.spyOn(console, 'error').mockImplementation(() => {})
    command(1, 'setField', { fieldId: 'name', value: 'Demo' })
    command(2, 'isFieldVisible', { fieldId: 'email' })
    command(3, 'clearAll')
    command(4, 'submit')
    await vi.advanceTimersByTimeAsync(0)

    expect(manager.form.name).toBe('Demo')
    expect(manager.fieldState.isFieldVisible).not.toHaveBeenCalled()
    expect(messages()).toEqual([
      expect.objectContaining({ requestId: 1, success: true, data: { success: true } }),
      ...[2, 3, 4].map(requestId => expect.objectContaining({ requestId, success: false, data: null, error: 'Command failed' })),
    ])
    expect(parent.postMessage.mock.calls.every(([, target]) => target === origin)).toBe(true)
  })

  it('does not disclose a pending command error when sharing becomes enabled', async () => {
    const { form } = start(false)
    receive('handshake', { parentOrigin: origin })
    parent.postMessage.mockClear()
    command(1, 'submit')
    form.share_submission_data_with_parent = true
    await vi.advanceTimersByTimeAsync(0)
    expect(messages()).toEqual([
      expect.objectContaining({ requestId: 1, success: false, data: null, error: 'Command failed' }),
    ])
  })

  it('keeps the full local SDK on a standalone form', () => {
    Object.defineProperty(window, 'parent', { configurable: true, value: window })
    const { local, bridge, answers } = start(false)
    const onSubmit = vi.fn()
    local.on('submit', onSubmit)
    bridge.onSubmitSuccess(submission)
    expect(local.isReady()).toBe(true)
    expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ ...submission, data: answers, meta: { attribution } }))
    expect(parent.postMessage).not.toHaveBeenCalled()
  })

  it('shares full events and command results only while explicitly enabled', async () => {
    const { bridge, answers, validation, form } = start(true)
    receive('handshake', { parentOrigin: origin })
    answers.email = 'private-answer'
    validation.value = errors
    await nextTick()
    bridge.onSubmitError(errors)
    bridge.onSubmitSuccess(submission)
    command(1, 'isFieldVisible', { fieldId: 'email' })
    command(2, 'submit')
    await vi.advanceTimersByTimeAsync(0)

    expect(messages()).toEqual([
      expect.objectContaining({ event: 'ready', payload: expect.objectContaining({ data: { email: 'private-prefill' } }) }),
      expect.objectContaining({ type: 'opnform:handshake-ack', success: true }),
      expect.objectContaining({ event: 'dataChange', payload: {
        changedField: 'email', previousValue: 'private-prefill', newValue: 'private-answer', data: answers,
      } }),
      expect.objectContaining({ event: 'error', payload: { errors } }),
      expect.objectContaining({ event: 'submitError', payload: { errors } }),
      expect.objectContaining({ event: 'submit', payload: { ...submission, data: answers, meta: { attribution } } }),
      expect.objectContaining({ requestId: 1, success: true, data: { visible: false } }),
      expect.objectContaining({ requestId: 2, success: false, error: 'private-submit-error' }),
    ])

    parent.postMessage.mockClear()
    command(3, 'submit')
    form.share_submission_data_with_parent = false
    bridge.onSubmitSuccess(submission)
    await vi.advanceTimersByTimeAsync(0)
    expect(JSON.stringify(messages())).not.toContain('private-')
  })
})
