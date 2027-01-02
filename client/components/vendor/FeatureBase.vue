<template>
  <button
    v-if="eligible"
    v-show="appStore.featureBaseButtonVisible"
    @click="requested = 'feedback'"
    class="fixed -right-9 top-1/2 -translate-y-1/2 z-20 bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-3 rounded-t-lg shadow-lg transition-all duration-200 hover:shadow-xl transform hover:scale-105 flex items-center space-x-1 -rotate-90 origin-center"
  >
    <Icon name="i-heroicons-chat-bubble-left-ellipsis" class="w-4 h-4" />
    <span class="text-xs">Feedback</span>
  </button>
  <UModal
    v-if="hostedWidget"
    :open="true"
    :title="hostedWidget.title"
    :ui="{ content: hostedWidget.wide ? 'sm:max-w-3xl' : 'sm:max-w-lg', body: 'p-0 sm:p-0' }"
    @update:open="open => { if (!open) hostedWidget = null }"
  >
    <template #actions>
      <UButton
        :to="hostedWidget.link"
        target="_blank"
        rel="noopener noreferrer"
        :aria-label="hostedWidget.label"
        icon="i-heroicons-arrow-top-right-on-square"
        color="neutral"
        variant="ghost"
      />
    </template>
    <template #body>
      <iframe
        :title="hostedWidget.title"
        :src="hostedWidget.src"
        class="block w-full h-[min(70dvh,640px)] border-0"
        referrerpolicy="no-referrer"
      />
    </template>
  </UModal>
</template>
<script setup>
import opnformConfig from '~/opnform.config.js'

const authStore = useAuthStore()
const appStore = useAppStore()
const { data: user } = useAuth().user()
const organization = useRuntimeConfig().public.featureBaseOrganization
const portal = organization === 'opnform'
  ? opnformConfig.links.feature_requests
  : `https://${organization}.featurebase.app/`
const eligible = computed(() => Boolean(user.value && organization && !authStore.isImpersonating))

// A navigation click can arrive before this component or the user query is ready.
const requested = useState('featurebase-requested-widget', () => null)
const widgetType = computed(() => requested.value === 'feature' ? 'feedback' : requested.value)
const featureBoard = computed(() => requested.value === 'feature' && organization === 'opnform' ? opnformConfig.featureRequestBoardId : undefined)
const hostedWidget = ref(null)
const ready = new Set()
const stalled = new Set()
let session = null
let disposed = false

function openHostedWidget() {
  if (disposed || !eligible.value || !requested.value) return
  const changelog = requested.value === 'changelog'
  const board = featureBoard.value
  const path = changelog ? 'changelogWidgetSSR' : 'feedbackWidgetSSR'
  const url = new URL(`/en/widget/${path}?theme=light`, portal)
  if (board) url.searchParams.set('defaultBoard', board)
  // The hosted widgets run independently of the SDK. Keep identity out of URLs.
  hostedWidget.value = {
    title: changelog ? "What's new" : board ? 'Request a feature' : 'Feedback',
    src: url.href,
    label: changelog ? 'Open changelog' : 'Open feedback board',
    link: changelog ? new URL('/changelog', portal).href : portal,
    wide: changelog,
  }
  requested.value = null
}

function onAssetError(event) {
  if (event.target?.href !== 'https://do.featurebase.app/js/sdk.css') return
  // The SDK caches an unresolved promise after a failed stylesheet download.
  stalled.add('feedback')
  stalled.add('changelog')
  openHostedWidget()
}

function openReadyWidget() {
  const widget = widgetType.value
  if (!widget || !ready.has(widget)) return
  try {
    if (widget === 'changelog') {
      window.Featurebase('manually_open_changelog_popup')
    } else {
      window.postMessage({
        target: 'FeaturebaseWidget',
        data: { action: 'openFeedbackWidget', setBoard: featureBoard.value },
      }, window.location.origin)
    }
    requested.value = null
  } catch {
    openHostedWidget()
  }
}

function initialize(current) {
  if (session !== current || disposed || !eligible.value) return
  function onWidget(widget, readyEvent) {
    return (error, event) => {
      if (session !== current) return
      if (error) {
        ready.delete(widget)
        current.failed.add(widget)
        if (widgetType.value === widget) openHostedWidget()
        return
      }
      if (event?.action !== readyEvent) return
      current.failed.delete(widget)
      stalled.delete(widget)
      ready.add(widget)
      if (widgetType.value === widget) openReadyWidget()
    }
  }

  document.addEventListener('error', onAssetError, true)
  const { id, email, name, photo_url: profilePicture } = user.value
  try {
    window.Featurebase('identify', {
      organization, email, name, id: id != null ? String(id) : undefined, profilePicture,
    })
    window.Featurebase('initialize_changelog_widget', {
      organization, placement: 'right', theme: 'light', alwaysShow: true,
      fullscreenPopup: true, usersName: name ?? undefined,
    }, onWidget('changelog', 'unreadChangelogsCountChanged'))
    window.Featurebase('initialize_feedback_widget', {
      organization, theme: 'light', email: email ?? undefined, usersName: name ?? undefined,
    }, onWidget('feedback', 'widgetReady'))
  } catch {
    stalled.add('feedback')
    stalled.add('changelog')
    openHostedWidget()
  }
}

function startSession() {
  // Featurebase keeps the original callbacks. Initialize only once per session.
  const current = { failed: new Set() }
  session = current
  const existing = document.getElementById('featurebase-sdk')
  if (existing?.dataset.loaded === 'true') return initialize(current)

  const script = existing || document.createElement('script')
  function failed() {
    script.remove()
    if (session !== current) return
    session = null
    openHostedWidget()
  }
  function loaded() {
    if (typeof window.Featurebase !== 'function') return failed()
    script.dataset.loaded = 'true'
    initialize(current)
  }
  script.addEventListener('load', loaded, { once: true })
  script.addEventListener('error', failed, { once: true })
  if (!existing) {
    script.id = 'featurebase-sdk'
    script.src = 'https://do.featurebase.app/js/sdk.js'
    document.head.appendChild(script)
  }
}

function destroyWidgets() {
  ready.clear()
  stalled.clear()
  if (!session) return
  session = null
  document.removeEventListener('error', onAssetError, true)
  if (typeof window.Featurebase === 'function') {
    window.Featurebase('destroy_feedback_widget')
    window.Featurebase('destroy_changelog_widget')
  }
}

function resetSession() {
  requested.value = null
  hostedWidget.value = null
  destroyWidgets()
}

watch([() => user.value?.id, () => authStore.token, eligible], ([id, token, active], [previousId, previousToken, wasActive]) => {
  if ((wasActive && !active) || (previousId != null && id !== previousId) || (previousToken && token !== previousToken)) {
    resetSession()
  }
}, { flush: 'sync' })

watch([requested, eligible], ([, active], _, onCleanup) => {
  const widget = widgetType.value
  if (!widget || !active || import.meta.server) return
  // Only an explicit setup error permits a retry. A slow SDK still owns its callbacks.
  if (session?.failed.has(widget)) destroyWidgets()
  if (stalled.has(widget)) return openHostedWidget()
  if (ready.has(widget)) return openReadyWidget()
  const timer = setTimeout(() => {
    stalled.add(widget)
    openHostedWidget()
  }, 2500)
  onCleanup(() => clearTimeout(timer))
  if (!session) startSession()
}, { immediate: true, flush: 'sync' })

onBeforeUnmount(() => {
  disposed = true
  resetSession()
})
</script>

<style>
/* Hide native FeatureBase button if it appears */
.fb-feedback-widget-feedback-button[data-placement="right"],
.fb-feedback-widget-feedback-button[data-placement="left"] {
  display: none !important;
}
</style>
