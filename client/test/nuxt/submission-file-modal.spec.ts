import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import SubmissionHistory from '~/components/open/components/SubmissionHistory.vue'
import FileInput from '~/components/forms/heavy/FileInput.vue'
import ViewSubmissionModal from '~/components/open/components/ViewSubmissionModal.vue'
import EditSubmissionModal from '~/components/open/components/EditSubmissionModal.vue'

const { mutateAsync } = vi.hoisted(() => ({ mutateAsync: vi.fn().mockResolvedValue({ message: 'Saved' }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ success: vi.fn() }) }))
vi.mock('~/composables/query/forms/useFormSubmissions', () => ({
  useFormSubmissions: () => ({ updateSubmission: () => ({ mutateAsync }), deleteSubmission: vi.fn() }),
}))

beforeEach(() => {
  // Real navigation can finish prefetching after Vitest has disposed of the DOM.
  vi.spyOn(useNuxtApp().$router, 'replace').mockResolvedValue(undefined)
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

it.each([ViewSubmissionModal, EditSubmissionModal])('previews only stored attachments in the submission modal %#', async (modal) => {
  const file = { file_name: 'scan#final.png', file_url: '/api/open/forms/1/submissions/file/saved.png?signature=fixture&expires=1000' }
  const second = { file_name: 'scan?initial.pdf', file_url: file.file_url.replace('saved.png', 'second.pdf') }
  const submission = {
    id: 1, submission_id: 'stored', old: 'Previous answer',
    link: 'https://example.test/other', keep: [file, second],
    structured: [{ file_name: 'image.png', file_url: 'https://external.example/forms/42/submissions/file/image.png?signature=example&expires=1000' }],
  }
  const fields = ['old', 'link', 'keep', 'structured'].map(id => ({ id, type: 'files', name: id }))
  const form = {
    id: 1, slug: 'fixture', properties: fields,
    removed_properties: fields.map(field => ({ ...field, type: 'text' })),
  }
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:first-preview')
  const revokePreview = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  const fetchPreview = vi.fn().mockResolvedValueOnce(new Response('file', { headers: { 'Content-Type': 'image/png' } }))
    .mockResolvedValue(new Response(null, { status: 403 }))
  vi.stubGlobal('useClipboard', () => ({ copy: vi.fn() }))
  vi.stubGlobal('fetch', fetchPreview)
  const rowProps = (row: { id: number, submission_id: string, keep?: typeof submission.keep }) =>
    modal === ViewSubmissionModal ? { submissionId: row.id, data: [row] } : { submission: row }
  const wrapper = mount(modal, {
    props: { form, show: true, ...rowProps(submission) },
    global: {
      mocks: { $t: key => key },
      stubs: {
        DownloadPdf: true, SubmissionHistory: true, EditSubmissionModal: modal === ViewSubmissionModal,
        UModal: { template: '<div><slot name="body" /></div>' },
        OpenForm: {
          props: ['formManager'], components: { FileInput },
          template: `<div><FileInput v-for="name in ['old','link','keep','structured']" :key="name" :name="name" :form="formManager.form" /></div>`,
        },
        InputWrapper: { template: '<div><slot /></div>' },
        UploadedFile: true, UButton: true, UDropdownMenu: true, UPagination: true, Icon: true,
        ClientOnly: { template: '<div><slot /></div>' },
      },
    },
  })
  await flushPromises()
  expect(fetchPreview.mock.calls.map(([url]) => url)).toEqual([file.file_url, second.file_url])
  const currentInput = () => wrapper.findAllComponents(FileInput).find(input => input.props('name') === 'keep')
  expect(currentInput().vm.files.map(item => item.file.name)).toEqual([file.file_name, second.file_name])
  expect(submission.old).toBe('Previous answer')

  // Navigating without closing the modal must replace the mounted file list.
  const nextFile = { file_name: 'another.pdf', file_url: file.file_url.replace('saved.png', 'another.pdf') }
  const nextSubmission = { id: 2, submission_id: 'next', keep: [nextFile] }
  const select = async (row: Parameters<typeof rowProps>[0]) => {
    await wrapper.setProps(rowProps(row))
    await flushPromises()
    return currentInput()
  }
  const nextInput = await select(nextSubmission)
  expect(nextInput.vm.files.map(item => item.file.name)).toEqual([nextFile.file_name])
  expect(revokePreview).toHaveBeenCalledWith('blob:first-preview')
  expect(nextInput.vm.compVal).toEqual([nextFile.file_name])
  expect(fetchPreview.mock.calls.map(([url]) => url)).toEqual([file.file_url, second.file_url, nextFile.file_url])
  if (modal === ViewSubmissionModal) {
    const restored = { ...nextSubmission, keep: [second] }
    wrapper.getComponent(SubmissionHistory).vm.$emit('restored', restored)
    await flushPromises()
    expect(currentInput().vm.files.map(item => item.file.name)).toEqual([second.file_name])
    expect(currentInput().vm.compVal).toEqual([second.file_name])
    // The results may still be refreshing, or the link may point outside this page.
    const editor = wrapper.getComponent(EditSubmissionModal)
    expect(editor.props('submission')).toEqual(restored)
    expect(wrapper.emitted('updated')).toEqual([[restored]])
    editor.vm.$emit('close')
    await flushPromises()
    expect(currentInput().vm.compVal).toEqual([second.file_name])
    editor.vm.$emit('updated', nextSubmission)
    await flushPromises()
    expect(currentInput().vm.compVal).toEqual([nextFile.file_name])
    expect(editor.props('submission')).toEqual(nextSubmission)
    editor.vm.$emit('updated', submission)
    await flushPromises()
    expect(editor.props('submission')).toEqual(nextSubmission)
    expect(wrapper.emitted('updated')).toEqual([[restored], [nextSubmission]])
  }
  const emptyInput = await select({ id: 3, submission_id: 'empty' })
  expect(emptyInput.vm.files).toHaveLength(0)
  expect(emptyInput.vm.compVal).toBeFalsy()
  await wrapper.setProps(modal === ViewSubmissionModal ? { data: [] } : { submission: undefined })
  expect(wrapper.findComponent(FileInput).exists()).toBe(false)
  expect(wrapper.emitted('close')).toHaveLength(1)
  wrapper.unmount()
})

it('edits a note without sending historical text or attachment objects as signatures', async () => {
  vi.stubGlobal('useClipboard', () => ({ copy: vi.fn() }))
  const name = 'sign_550e8400-e29b-41d4-a716-446655440000.png'
  const submission = {
    id: 1, old: 'Previous answer', note: 'First',
    0: [{ file_name: name, file_url: '/api/open/forms/1/submissions/file/signature?signature=fixture&expires=1000' }],
  }
  const form = {
    id: 1, slug: 'fixture', properties: [
      { id: 'old', type: 'signature' }, { id: '0', type: 'signature' }, { id: 'note', type: 'text' },
    ],
    removed_properties: [{ id: 'old', type: 'text' }],
  }
  const wrapper = mount(EditSubmissionModal, {
    props: { form, show: true, submission },
    global: { stubs: {
      UModal: { template: '<div><slot name="body" /></div>' },
      OpenForm: {
        props: ['formManager'],
        template: `<button @click="formManager.form.note = 'Updated'; $emit('submit')">Update</button>`,
      },
    } },
  })
  await flushPromises()
  await wrapper.setProps({ show: false })
  await wrapper.setProps({ show: true })
  await flushPromises()
  await wrapper.get('button').trigger('click')
  const payload = mutateAsync.mock.calls.at(-1)[0].data
  expect(payload).toMatchObject({ 0: name, note: 'Updated' })
  expect(payload).not.toHaveProperty('old')

  await wrapper.setProps({ submission: { id: 2, note: 'Second' } })
  await flushPromises()
  const saved = { id: 2, note: 'Updated' }
  mutateAsync.mockResolvedValueOnce({ message: 'Saved', data: { data: saved } })
  await wrapper.get('button').trigger('click')
  await flushPromises()
  expect(wrapper.emitted('updated')).toEqual([[saved]])
  const second = mutateAsync.mock.calls.at(-1)[0]
  expect(second.submissionId).toBe(2)
  expect(second.data).toMatchObject({ id: 2, note: 'Updated' })
  expect(second.data).not.toHaveProperty('0')
  wrapper.unmount()
})

it('keeps the selected response and edit target when the result list refreshes', async () => {
  vi.stubGlobal('useClipboard', () => ({ copy: vi.fn() }))
  const { replace } = useNuxtApp().$router
  const first = { id: 1, submission_id: 'first', note: 'Alice' }
  const second = { id: 2, submission_id: 'second', note: 'Bob' }
  const wrapper = mount(ViewSubmissionModal, {
    props: {
      form: { id: 1, slug: 'fixture', properties: [{ id: 'note', type: 'text' }] },
      show: true, submissionId: 1, data: [first, second],
    },
    global: { stubs: {
      UModal: { template: '<div><slot name="header" /><slot name="body" /></div>' },
      UPagination: { template: '<button id="next" @click="$emit(\'update:page\', 2)">Next</button>' },
      UButton: true, UDropdownMenu: true, TrackClick: true, DownloadPdf: true, SubmissionHistory: true, EditSubmissionModal: true,
      OpenForm: { props: ['formManager'], template: '<div id="note">{{ formManager.form.note }}</div>' },
    } },
  })
  await flushPromises()
  expect(wrapper.get('#note').text()).toBe('Alice')
  expect(replace).toHaveBeenLastCalledWith({ query: { view: 1 } })
  await wrapper.get('#next').trigger('click')
  await flushPromises()
  expect(wrapper.get('#note').text()).toBe('Bob')
  expect(replace).toHaveBeenLastCalledWith({ query: { view: 2 } })

  const updated = { ...second, note: 'Bob updated' }
  await wrapper.setProps({ data: [updated, first] })
  await flushPromises()
  expect(wrapper.get('#note').text()).toBe('Bob updated')
  expect(replace).toHaveBeenLastCalledWith({ query: { view: 2 } })
  expect(wrapper.getComponent(EditSubmissionModal).props('submission')).toEqual(updated)
  await wrapper.setProps({ data: [first] })
  expect(wrapper.findComponent(EditSubmissionModal).exists()).toBe(false)
  expect(wrapper.emitted('close')).toHaveLength(1)
  expect(replace).toHaveBeenLastCalledWith({ query: {} })
  wrapper.unmount()
})
