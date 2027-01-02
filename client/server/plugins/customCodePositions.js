import { locateCustomCodeBlocks } from '~/lib/telemetry/custom-code-positions.js'

export default defineNitroPlugin((nitroApp) => {
  nitroApp.hooks.hook('render:response', (response, { event }) => {
    const marker = event.context.customCodeMarker
    if (marker && typeof response.body === 'string') {
      response.body = locateCustomCodeBlocks(response.body, marker)
    }
  })
})
