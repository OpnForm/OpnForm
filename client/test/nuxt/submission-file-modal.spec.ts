import { afterEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import FileInput from '~/components/forms/heavy/FileInput.vue'
import ViewSubmissionModal from '~/components/open/components/ViewSubmissionModal.vue'
import EditSubmissionModal from '~/components/open/components/EditSubmissionModal.vue'

vi.mock('~/composables/query/forms/useFormSubmissions', () => ({
  useFormSubmissions: () => ({ updateSubmission: vi.fn(), deleteSubmission: vi.fn() }),
}))

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

it.each([ViewSubmissionModal, EditSubmissionModal])('previews only stored attachments in the submission modal %#', async (modal) => {
  const file = { file_name: 'saved.pdf', file_url: '/saved.pdf?signature=fixture' }
  const submission = {
    id: 1, submission_id: 'stored', old: 'Previous answer',
    link: 'https://example.test/other', keep: [file],
  }
  const fields = ['old', 'link', 'keep'].map(id => ({ id, type: 'files', name: id }))
  const form = {
    id: 1, slug: 'fixture', properties: fields,
    removed_properties: fields.map(field => ({ ...field, type: 'text' })),
  }
  const fetchPreview = vi.fn().mockResolvedValue(new Response(null, { status: 403 }))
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
          template: `<div><FileInput v-for="name in ['old','link','keep']" :key="name" :name="name" :form="formManager.form" /></div>`,
        },
        InputWrapper: { template: '<div><slot /></div>' },
        UploadedFile: true, UButton: true, ClientOnly: { template: '<div><slot /></div>' },
      },
    },
  })
  await flushPromises()
  expect(fetchPreview.mock.calls.map(([url]) => url)).toEqual([file.file_url])
  expect(submission.old).toBe('Previous answer')
  wrapper.unmount()
})
