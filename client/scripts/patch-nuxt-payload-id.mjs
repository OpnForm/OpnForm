import { readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, join } from 'node:path'

const require = createRequire(import.meta.url)
const manifest = require.resolve('nuxt/package.json')
const { version } = require(manifest)
if (version !== '4.7.1') {
  throw new Error(`Recheck the Nuxt payload lookup patch for version ${version}`)
}

// Keep SSR detection and payload loading in sync until Nuxt scopes both
// lookups to the script. Existing form blocks retain their original DOM ids.
const original = 'document.getElementById("__NUXT_DATA__")'
const scoped = 'document.querySelector("script#__NUXT_DATA__")'
const targets = ['dist/app/entry.js', 'dist/app/composables/payload.js']

// Check both files before changing either one.
const updates = targets.map((entry) => {
  const file = join(dirname(manifest), entry)
  const source = readFileSync(file, 'utf8')
  const originalCount = source.split(original).length - 1
  const scopedCount = source.split(scoped).length - 1
  if (originalCount + scopedCount !== 1) {
    throw new Error(`Expected exactly one Nuxt payload lookup in ${entry}`)
  }
  return { file, source, updated: source.replace(original, scoped) }
})

for (const { file, source, updated } of updates) {
  if (updated !== source) writeFileSync(file, updated)
}
