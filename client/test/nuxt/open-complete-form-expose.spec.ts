import { describe, expect, it, vi } from 'vitest'
import { defineComponent, getCurrentInstance, h, ref } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { loadMentionParser } from '~/lib/forms/mention-parser-loader.js'
import OpenCompleteForm from '~/components/open/forms/OpenCompleteForm.vue'

const { manager, loadLocaleMessages } = vi.hoisted(() => ({ manager: {}, loadLocaleMessages: vi.fn() }))

vi.mock('vue-i18n', async () => {
  const { ref } = await import('vue')
  return {
    useI18n: () => ({
      t: (key, fallback) => fallback || key,
      locale: ref('en'),
      localeCodes: ref(['en']),
      loadLocaleMessages,
    }),
  }
})
vi.mock('~/composables/useForm', () => ({ useForm: () => ({ password: null }) }))
vi.mock('~/composables/useAlert', () => ({ useAlert: () => ({ error: vi.fn() }) }))
vi.mock('~/lib/forms/composables/useFormManager', async () => {
  const { ref } = await import('vue')
  Object.assign(manager, {
    initialize: vi.fn().mockResolvedValue(undefined),
    form: { data: () => ({}) },
    state: { isProcessing: false },
    strategy: ref({ display: { showFormCleanings: false, showFontLink: false }, admin: {} }),
    structure: ref(null),
    pendingSubmission: { enabled: ref(false) },
    restart: vi.fn().mockResolvedValue(undefined),
    setDarkMode: vi.fn(),
    updateConfig: vi.fn(),
  })
  return { useFormManager: () => manager }
})
const formatter = vi.hoisted(() => ({ loaded: false, clear: vi.fn() }))
vi.mock('~/components/forms/components/FormSubmissionFormatter.js', () => {
  formatter.loaded = true
  return { clearFormatterCache: formatter.clear, getCachedFormatter: vi.fn() }
})

describe('OpenCompleteForm in a parent template ref', () => {
  it('only loads the formatter for mentions and clears it for the unmounted form', async () => {
    const mountForm = () => mountSuspended(OpenCompleteForm, {
      props: { form: { id: 4, slug: 'ref-test', language: 'en' } },
      global: { stubs: { OpenForm: true, UAlert: true, OpenFormButton: true, VTransition: true } },
    })

    const plain = await mountForm()
    plain.unmount()
    expect(formatter.loaded).toBe(false)

    const withMentions = await mountForm()
    await loadMentionParser()
    expect(formatter.loaded).toBe(true)
    withMentions.unmount()
    expect(formatter.clear).toHaveBeenCalledExactlyOnceWith('ref-test')
  })

  it('can restart from the parent while locale messages are loading', async () => {
    loadLocaleMessages.mockImplementationOnce(async () => {
      const exposed = getCurrentInstance()!.exposed as { restart: () => Promise<void> }
      await exposed.restart()
    })
    const Parent = defineComponent({
      setup: () => () => h(OpenCompleteForm, { form: { id: 4, slug: 'loading', language: 'en' } }),
    })
    const wrapper = await mountSuspended(Parent, {
      route: '/__open_complete_form_loading',
      global: { stubs: { OpenForm: true, UAlert: true, OpenFormButton: true, VTransition: true } },
    })
    expect(manager.restart).toHaveBeenCalledOnce()
    wrapper.unmount()
  })

  it('exposes restart and the form manager, as the editor preview uses them', async () => {
    const child = ref()
    const Parent = defineComponent({
      setup: () => () => h(OpenCompleteForm, { ref: child, form: { id: 4, slug: 'ref-test', language: 'en' } }),
    })
    const wrapper = await mountSuspended(Parent, {
      route: '/__open_complete_form_ref',
      global: { stubs: { OpenForm: true, UAlert: true, OpenFormButton: true, VTransition: true } },
    })

    expect(child.value.formManager).toBe(manager)
    await child.value.restart()
    expect(manager.restart).toHaveBeenCalledOnce()
    wrapper.unmount()
  }, 5000)
})
