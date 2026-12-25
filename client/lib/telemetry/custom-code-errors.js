import { failedAsset } from './browser-noise.js'
import { blockScriptPosition, containsBlockPosition } from './custom-code-positions.js'

const inlineSource = 'opnform-custom-code:///inline.js'
const sourceComment = `//# sourceURL=${inlineSource}\n`
const parseErrors = new WeakSet()
const handlerErrors = new WeakMap()
const blockPositions = []
let documentPath
let customScripts
let dispatch

// WebKit reports the document URL for injected scripts. Locate the end of the
// server's inline code in the browser's own coordinates, without reading form HTML.
export const customCodeBoundary = {
  id: 'opnform-custom-code-boundary',
  tagPosition: 'bodyClose',
  innerHTML: 'document.currentScript.dataset.line = new Error().line || 0',
}

// Record the original error before Sentry's global listener sees it.
export function trackCustomCodeErrors () {
  if (customScripts) return
  customScripts = new WeakMap()
  documentPath = location.pathname
  window.addEventListener('error', rememberInlineError, true)
}

function rememberInlineError ({ error, filename, lineno }) {
  if (!(error instanceof Error)) return
  const active = dispatch?.event.deref()
  if (active?.currentTarget && active.currentTarget === dispatch.target.deref() && filename === document.URL) {
    handlerErrors.set(error, 'on' + active.type)
  }

  // A rethrow can change ErrorEvent.filename without changing the stack.
  // A real parse failure starts at append(), still on the synchronous stack.
  if (!(error instanceof SyntaxError)) return
  const source = customScripts.get(document.currentScript)
  if (!source?.firstLine || lineno < source.firstLine || (filename !== inlineSource && filename !== document.URL)) return
  const stack = error.stack
  if (typeof stack !== 'string' || stack.includes(inlineSource)) return
  // V8 puts the message on the first line. Firefox and WebKit start with a frame.
  const origin = stack.split('\n', 2)[filename === inlineSource ? 1 : 0]
  if (origin && new Error().stack?.split('\n').includes(origin)) parseErrors.add(error)
}

function rememberDispatch (event) {
  // currentTarget changes as the event bubbles through application listeners.
  dispatch = { event: new WeakRef(event), target: new WeakRef(event.currentTarget) }
}

// Observe actual dispatch instead of rewriting handler attributes. A function
// named "onerror" elsewhere in the document is not evidence of ownership.
export function trackCustomCodeHandlers (root) {
  if (!customScripts || typeof WeakRef === 'undefined') return
  for (const element of root.querySelectorAll('*')) {
    // Named form controls can shadow attributes and addEventListener.
    for (const name of Element.prototype.getAttributeNames.call(element)) {
      if (name.startsWith('on') && name in element && Element.prototype.getAttribute.call(element, name)) {
        EventTarget.prototype.addEventListener.call(element, name.slice(2), rememberDispatch, true)
      }
    }
  }
}

// SSR scripts have already executed. Match the original source position without
// changing their content or running them a second time during hydration.
export function trackCustomCodeBlock (root, html) {
  trackCustomCodeHandlers(root)
  if (!customScripts || !root.dataset.opnformCode || typeof html !== 'string') return
  const content = html.replace(/\r\n?/g, '\n')
  registerScripts(root, script => {
    const position = blockScriptPosition(root.dataset.opnformCode, content, script.text)
    // Vue removes the block before form-submitted reaches window listeners.
    // Retain only numeric positions for this document, never the node or HTML.
    if (position) blockPositions.push(position)
    return position
  })
}

function registerScripts (root, inlinePosition) {
  for (const script of root.querySelectorAll('script')) {
    if (!isJavaScript(script)) continue
    if (script.hasAttribute('src')) {
      if (script.getAttribute('src').trim()) customScripts.set(script, { url: script.src })
      continue
    }
    const position = inlinePosition(script)
    if (position) customScripts.set(script, { url: location.origin + location.pathname, ...position })
  }
}

function isJavaScript (script) {
  if (!(script instanceof HTMLScriptElement)) return false
  if (!script.hasAttribute('type') && script.getAttribute('language')) {
    return /^(?:java|ecma)script$/i.test(script.getAttribute('language'))
  }
  const type = script.type.trim().toLowerCase()
  return !type || type === 'module' || /^(?:application|text)\/(?:x-)?(?:java|ecma)script$/.test(type)
}

function allowsInlineLabels (fragment) {
  // CSP may whitelist the exact bytes of both the SSR marker and the original
  // scripts. Only label if the browser also permits a fresh inline script.
  if (fragment.querySelector('meta[http-equiv="content-security-policy" i]')) return false
  const probe = document.createElement('script')
  try {
    probe.text = `document.currentScript.dataset.allowed = 1 // ${performance.now()}`
    document.head.append(probe)
    return probe.dataset.allowed === '1'
  } catch {
    return false
  } finally {
    probe.remove()
  }
}

export function appendCustomCode (html) {
  const fragment = document.createRange().createContextualFragment(html)
  if (!customScripts) return document.head.append(fragment)

  trackCustomCodeHandlers(fragment)
  // If the server marker is absent or blocked by CSP, preserve the original bytes.
  const boundary = Number(document.getElementById(customCodeBoundary.id)?.dataset.line)
  const canLabel = Number.isSafeInteger(boundary) && boundary >= 0 && boundary <= 65536 &&
    fragment.querySelector('script:not([src])') && allowsInlineLabels(fragment)
  const prefix = canLabel ? '\n'.repeat(boundary) + sourceComment : null
  registerScripts(fragment, script => {
    if (!prefix || !script.text.trim()) return
    // Preserve top-level declarations, strict mode, hashbangs and module URLs.
    const firstLine = boundary + 2 + Number(script.text.startsWith('#!'))
    script.text = script.text.replace(/^(#![^\n]*\n?)?/, `$1${prefix}`)
    return { firstLine }
  })
  document.head.append(fragment)
}

function isCustomSource (frames, error) {
  const frame = throwingFrame(frames)
  if (!frame) return false
  const { filename, lineno, colno } = frame
  if (filename === inlineSource) return true
  if (!/^https?:\/\//.test(filename) || /\/(?:_nuxt|widgets)\//.test(filename)) return false
  if (filename !== location.origin + location.pathname && filename !== document.URL) {
    return exclusivelyCustom(filename, script => script.src === filename)
  }
  const handler = handlerErrors.get(error)
  if (handler) {
    // The handler may itself call a page function with the same name.
    const matches = ({ function: name }) => name === handler || name?.endsWith('.' + handler)
    if (matches(frame)) return frames.filter(matches).length === 1
  }

  if (!(lineno > 0 && colno > 0)) return false
  const inBlock = documentPath === location.pathname &&
    blockPositions.some(position => containsBlockPosition(position, lineno, colno))
  const webkit = error?.sourceURL === filename && error.line === lineno && error.column === colno
  if (!webkit) return inBlock

  // WebKit can also report the page URL for dynamically injected scripts.
  // A competing origin at these coordinates must keep the event visible.
  return exclusivelyCustom(location.origin + location.pathname, (script, source) => {
    if (source?.firstColumn || script.hasAttribute('src') || !isJavaScript(script)) return false
    const line = script.text.split(/\r\n?|\n|\u2028|\u2029/, lineno)[lineno - 1]
    return line && colno <= line.length + 1
  }, lineno, inBlock)
}

function exclusivelyCustom (filename, matches, lineno, matched = false) {
  for (const script of document.scripts) {
    const source = customScripts.get(script)
    if (!matches(script, source)) continue
    if (source?.url !== filename || (lineno && !(lineno >= source.firstLine))) return false
    matched = true
  }
  return matched
}

function throwingFrame (frames = []) {
  for (let i = frames.length - 1; i >= 0; i--) {
    const { filename, function: name, lineno, colno } = frames[i]
    if (filename === '[native code]') continue
    // V8 represents built-ins such as JSON.parse as unlocated native calls.
    if (filename === '<anonymous>' && !lineno && !colno && /^[A-Z]\w*\.\w+$/.test(name)) continue
    return frames[i]
  }
}

export function shouldDropCustomCodeError (event, originalException) {
  const exceptions = event.exception?.values
  // Keep failed imports and CSS preloads on their existing recovery/reporting path.
  if (!customScripts || !exceptions?.length || exceptions.some(failedAsset)) return false
  if (exceptions.length === 1 && parseErrors.has(originalException)) return true

  // Sentry orders frames from caller to callee. A customer callback can call
  // OpnForm (or vice versa), so only the throwing JS frame identifies the owner.
  return exceptions.every(({ stacktrace }) =>
    isCustomSource(stacktrace?.frames, exceptions.length === 1 ? originalException : null))
}
