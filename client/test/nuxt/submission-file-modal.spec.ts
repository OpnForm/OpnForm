import { afterEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import FileInput from '~/components/forms/heavy/FileInput.vue'
import ViewSubmissionModal from '~/components/open/components/ViewSubmissionModal.vue'
import EditSubmissionModal from '~/components/open/components/EditSubmissionModal.vue'

const { mutateAsync } = vi.hoisted(() => ({ mutateAsync: vi.fn().mockResolvedValue({ message: 'Saved' }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ success: vi.fn() }) }))
vi.mock('~/composables/query/forms/useFormSubmissions', () => ({
  useFormSubmissions: () => ({ updateSubmission: () => ({ mutateAsync }), deleteSubmission: vi.fn() }),
}))

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

it.each([ViewSubmissionModal, EditSubmissionModal])('previews only stored attachments in the submission modal %#', async (modal) => {
  const file = { file_name: 'scan#final.pdf', file_url: '/api/open/forms/1/submissions/file/saved.pdf?signature=fixture&expires=1000' }
  const second = { file_name: 'scan?initial.pdf', file_url: file.file_url.replace('saved.pdf', 'second.pdf') }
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
  const fetchPreview = vi.fn().mockResolvedValueOnce(new Response('file', { headers: { 'Content-Type': 'application/pdf' } }))
    .mockResolvedValue(new Response(null, { status: 403 }))
  vi.stubGlobal('useClipboard', () => ({ copy: vi.fn() }))
  vi.stubGlobal('fetch', fetchPreview)
  const wrapper = mount(modal, {
    props: { form, show: true, submissionId: 1, data: [submission], submission },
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
        UploadedFile: true, UButton: true, ClientOnly: { template: '<div><slot /></div>' },
      },
    },
  })
  await flushPromises()
  expect(fetchPreview.mock.calls.map(([url]) => url)).toEqual([file.file_url, second.file_url])
  const input = wrapper.findAllComponents(FileInput).find(input => input.props('name') === 'keep')
  expect(input.vm.files.map(item => item.file.name)).toEqual([file.file_name, second.file_name])
  expect(submission.old).toBe('Previous answer')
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
  await wrapper.get('button').trigger('click')
  const second = mutateAsync.mock.calls.at(-1)[0]
  expect(second.submissionId).toBe(2)
  expect(second.data).toMatchObject({ id: 2, note: 'Updated' })
  expect(second.data).not.toHaveProperty('0')
  wrapper.unmount()
})
