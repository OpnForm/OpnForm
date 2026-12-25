import * as Sentry from "@sentry/nuxt";
import { getActivePinia } from "pinia";
import { hasChunkReload } from "./lib/chunk-error-recovery.js";
import { createBrowserNoiseFilter } from "./lib/telemetry/browser-noise.js";
import { shouldDropCustomCodeError, trackCustomCodeErrors } from "./lib/telemetry/custom-code-errors.js";
import { SENTRY_APPLICATION_KEY, shouldDropThirdPartyError } from "./lib/telemetry/third-party-errors.js";

const runtimeConfig = useRuntimeConfig()
const shouldDropBrowserNoise = createBrowserNoiseFilter()

if (runtimeConfig.public.SENTRY_DSN_PUBLIC) trackCustomCodeErrors()

Sentry.init({
  // If set up, you can use your runtime config here
  // dsn: useRuntimeConfig().public.sentry.dsn,
  dsn: runtimeConfig.public.SENTRY_DSN_PUBLIC ?? null,

  integrations: [
    Sentry.thirdPartyErrorFilterIntegration({
      filterKeys: [SENTRY_APPLICATION_KEY],
      behaviour: 'apply-tag-if-exclusively-contains-third-party-frames',
    }),
  ],
  
  // Setting this option to true will print useful information to the console while you're setting up Sentry.
  debug: false,

  // Ensure that source maps are properly handled
  attachStacktrace: true,
  initialScope: { tags: { nuxt_build: runtimeConfig.app.buildId } },

  beforeSend (event, hint) {
    if (hasChunkReload(hint.originalException) || shouldDropCustomCodeError(event, hint.originalException)) {
      return null
    }
    if (shouldDropThirdPartyError(event, [
      window.location.origin, runtimeConfig.public.appUrl, runtimeConfig.app.cdnURL,
    ])) {
      return null
    }
    if (shouldDropBrowserNoise(event)) {
      return null
    }
    // The SDK tag only means it found no marked frame. Kept events may be ours.
    delete event.tags?.third_party_code

    // Avoid useAuth()/vue-query here: beforeSend runs outside Vue injection context.
    const pinia = getActivePinia()
    const authStore = pinia ? useAuthStore(pinia) : null
    if (authStore?.token && authStore.user) {
      Sentry.setUser({
        id: authStore.user?.id,
        email: authStore.user?.email
      })
    }
    return event
  }
});
