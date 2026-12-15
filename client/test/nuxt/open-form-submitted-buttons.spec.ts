import { describe, expect, it } from 'vitest'
import { reactive, ref, shallowRef } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import OpenForm from '~/components/open/forms/OpenForm.vue'
import { FormMode } from '~/lib/forms/FormModeStrategy.js'

// A two-page form on its last page, as the editor preview shows it (admin controls on).
const manager = (isSubmitted) => ({
  config: ref({ id: 1, title: 'Preview', no_branding: true, width: 'centered' }),
  state: reactive({ currentPage: 1, isSubmitted, isProcessing: false }),
  strategy: ref({ admin: { showAdminControls: true, allowDragging: false }, display: { showBranding: false } }),
  structure: shallowRef({
    pageCount: ref(2),
    isLastPage: ref(true),
    getPageFields: () => [],
    currentPageBreak: ref(null),
    previousPageBreak: ref({ previous_btn_text: 'Previous' }),
    currentPageHasPaymentBlock: ref(false),
  }),
  mode: ref(FormMode.PREVIEW),
  form: { data: () => ({}) },
})

const mount = (isSubmitted) => mountSuspended(OpenForm, {
  props: { formManager: manager(isSubmitted) },
  slots: { 'after-submit': () => 'Thank you' },
  global: { stubs: { FormProgressbar: true }, mocks: { $t: key => key } },
})

describe('OpenForm in the editor preview', () => {
  it('shows the page buttons before the form is submitted', async () => {
    const wrapper = await mount(false)
    expect(wrapper.text()).toContain('Previous')
    expect(wrapper.text()).not.toContain('Thank you')
  })

  it('shows only the after-submit view once the form is submitted, without Previous or Submit', async () => {
    const wrapper = await mount(true)
    expect(wrapper.text()).toContain('Thank you')
    expect(wrapper.text()).not.toContain('Previous')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })
})
