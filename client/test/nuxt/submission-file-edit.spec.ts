import { afterEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent } from 'vue'
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { apiService, formsApi } from '~/api'
import EditSubmissionModal from '~/components/open/components/EditSubmissionModal.vue'
import FileInput from '~/components/forms/heavy/FileInput.vue'
import { useFormManager } from '~/lib/forms/composables/useFormManager'

vi.mock('~/composables/useAmplitude', () => ({ useAmplitude: () => ({ logEvent: vi.fn() }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ success: vi.fn() }) }))

const inputStubs = {
  Icon: true, InputWrapper: { template: '<div><slot /></div>' }, UploadedFile: true, UButton: true,
}

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

it.each(['files', 'url'])('keeps mounted and hidden %s references in partial and final POSTs after 11 minutes', async type => {
  vi.useFakeTimers({ toFake: ['Date'] })
  const expires = Math.floor(Date.now() / 1000) + 600
  const files = ['first', 'second', 'hidden'].map((name, index) => ({
    file_name: `${name}_550e8400-e29b-41d4-a716-44665544000${index}.pdf`,
    file_url: `/api/open/forms/1/submissions/file/${name}?signature=fixture&expires=${expires}`,
  }))
  const data = { visible: files.slice(0, 2), hidden: [files[2]], previous: 'old answer', note: 'First' }
  const get = vi.spyOn(apiService, 'get').mockResolvedValue({ data })
  const mutate = vi.spyOn(apiService, 'mutate').mockResolvedValue({})
  const preview = vi.fn()
    .mockResolvedValueOnce(new Response(new Blob(['first'], { type: 'application/pdf' })))
    .mockResolvedValueOnce(new Response(null, { status: 403 }))
  vi.stubGlobal('fetch', preview)
  const wrapper = mount(defineComponent({
    components: { FileInput },
    setup() {
      const manager = useFormManager({
        slug: 'fixture', editable_submissions: true, enable_partial_submissions: true,
        properties: [
          ...['visible', 'hidden', 'previous'].map(id => ({ id, type, file_upload: true, hidden: id === 'hidden' })),
          { id: 'note', type: 'text' },
        ],
      })
      return { manager }
    },
    template: '<FileInput name="visible" :form="manager.form" />',
  }), {
    global: {
      mocks: { $t: key => key },
      stubs: inputStubs,
    },
  })
  const { manager } = wrapper.vm
  await manager.initialize({ submissionId: 'stored', deferBackgroundSync: true })
  await flushPromises()
  expect(get).toHaveBeenCalledWith('/forms/fixture/submissions/stored', undefined)
  expect(preview.mock.calls.map(([url]) => url)).toEqual(files.slice(0, 2).map(file => file.file_url))

  expect(wrapper.getComponent(FileInput).vm.files.map(item => item.file.name)).toEqual(files.slice(0, 2).map(file => file.file_name))
  vi.setSystemTime(Date.now() + 11 * 60 * 1000)
  manager.form.note = 'Updated'
  manager.partialSubmission.startSync()
  await manager.partialSubmission.syncImmediately()
  manager.partialSubmission.stopSync({ skipFinalSync: true })
  const answers = {
    submission_id: 'stored', note: 'Updated',
    visible: files.slice(0, 2).map(file => file.file_name), hidden: [files[2].file_name],
  }
  expect(mutate).toHaveBeenCalledWith('/forms/fixture/answer', expect.objectContaining({
    method: 'POST', body: expect.objectContaining({ ...answers, is_partial: true }),
  }))
  expect(mutate.mock.calls[0][1].body).not.toHaveProperty('previous')

  wrapper.getComponent(FileInput).vm.clearFile(0)
  await flushPromises()
  await manager.submit({ submissionId: 'stored' })
  expect(mutate).toHaveBeenLastCalledWith('/forms/fixture/answer', expect.objectContaining({
    method: 'post', body: expect.objectContaining({ ...answers, visible: [files[1].file_name], completion_time: 660 }),
  }))
  wrapper.unmount()
})

it('sends only durable names through the edit modal PUT after preview expiry', async () => {
  vi.useFakeTimers({ toFake: ['Date'] })
  const file = { file_name: 'legacy.pdf', file_url: '/api/open/forms/1/submissions/file/legacy?signature=fixture&expires=1000' }
  const data = { id: 2, note: 'First', attachment: [file], link: [file] }
  vi.spyOn(apiService, 'get').mockResolvedValue({ data })
  const mutate = vi.spyOn(apiService, 'mutate').mockResolvedValue({ message: 'Saved' })
  vi.stubGlobal('useClipboard', () => ({ copy: vi.fn() }))
  const preview = vi.fn().mockResolvedValue(new Response(null, { status: 403 }))
  vi.stubGlobal('fetch', preview)
  const form = {
    id: 1, slug: 'fixture', properties: [
      { id: 'note', type: 'text' }, { id: 'attachment', type: 'files', hidden: true },
      { id: 'link', type: 'url', file_upload: true },
    ],
  }
  const response = await formsApi.submissions.fetch(form.id, data.id)
  const wrapper = mount(EditSubmissionModal, {
    props: { form, show: true, submission: response.data },
    global: {
      plugins: [[VueQueryPlugin, { queryClient: new QueryClient() }]],
      mocks: { $t: key => key },
      stubs: {
        ...inputStubs,
        UModal: { template: '<div><slot name="body" /></div>' },
        OpenForm: {
          props: ['formManager'], components: { FileInput },
          template: `<div>
            <FileInput name="link" :form="formManager.form" />
            <button id="submit" @click="formManager.form.note = 'Updated'; $emit('submit')">Update</button>
          </div>`,
        },
      },
    },
  })
  await flushPromises()
  expect(preview.mock.calls.map(([url]) => url)).toEqual([file.file_url])
  vi.setSystemTime(Date.now() + 11 * 60 * 1000)
  await wrapper.get('#submit').trigger('click')
  await flushPromises()
  expect(mutate).toHaveBeenCalledWith('/open/forms/1/submissions/2', {
    method: 'PUT', body: { id: 2, note: 'Updated', attachment: [file.file_name], link: [file.file_name] },
  })
  wrapper.unmount()
})
