import { ref } from 'vue'

// How far the server's clock is ahead of this browser's, in milliseconds
let serverOffset = 0
// When this browser received each server time, as forms can be shown long after they were loaded
const receivedAt = new Map()
// Bumped to have logic that depends on the current time decided again
const tick = ref(0)

/**
 * Note when a form's server_time arrived in this browser. Call it as the response arrives.
 * @param {string} serverTime - The server's current time, as an ISO 8601 string
 */
export function noteServerTime(serverTime) {
  if (!serverTime) return
  receivedAt.set(serverTime, Date.now())
  if (receivedAt.size > 20) receivedAt.delete(receivedAt.keys().next().value)
}

/**
 * Follow the server's clock, which decides time conditions when the form is submitted, rather than
 * this device's, which may be wrong.
 * @param {string} serverTime - The server's current time, as an ISO 8601 string. If noteServerTime was
 *   not called for it, e.g. for a form rendered on the server, it is taken as having just arrived.
 */
export function setServerTime(serverTime) {
  const time = Date.parse(serverTime)
  if (Number.isFinite(time)) serverOffset = time - (receivedAt.get(serverTime) ?? Date.now())
}

/**
 * The current time by the server's clock. Computed values that call it are computed again each time
 * refreshCurrentTime is called.
 */
export function currentTime() {
  void tick.value
  return new Date(Date.now() + serverOffset)
}

export function refreshCurrentTime() {
  tick.value++
}
