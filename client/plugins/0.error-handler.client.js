import { captureException } from '@sentry/nuxt'
import { createChunkErrorRecovery } from '~/lib/chunk-error-recovery.js'

export default defineNuxtPlugin((nuxtApp) => {
  // A reload cannot restore unsaved form fields or editor contents.
  let hasUserInput = false
  const markInput = () => { hasUserInput = true }
  window.addEventListener('input', markInput, { capture: true, once: true })
  window.addEventListener('change', markInput, { capture: true, once: true })

  const recover = createChunkErrorRecovery({
    reload: reloadNuxtApp,
    reportBlockedCss: captureException,
    isReloadBlocked () {
      if (hasUserInput) return true

      // Match the persisted loop guard used by reloadNuxtApp.
      try {
        const previousReload = JSON.parse(sessionStorage.getItem('nuxt:reload'))
        return previousReload?.path === window.location.pathname &&
          previousReload.expires >= Date.now()
      } catch {
        return false
      }
    },
  })

  nuxtApp.hook('app:chunkError', recover)
})
