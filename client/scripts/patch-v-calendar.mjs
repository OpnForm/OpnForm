import { readFileSync, writeFileSync } from 'node:fs'

const dist = new URL('.', import.meta.resolve('v-calendar/dist/style.css'))
const { version } = JSON.parse(readFileSync(new URL('../package.json', dist), 'utf8'))
if (version !== '3.1.2') {
  throw new Error(`Recheck the v-calendar empty day range patch for version ${version}`)
}

// v-calendar clears its pages on unmount. A late day event can still
// recompute attributes, but no range intersects an empty list of days.
const original = 'const startDayIndex = days[0].dayIndex;'
const guarded = 'if (!days.length) return null; ' + original

for (const entry of ['es/index.js', 'mjs/index.mjs', 'cjs/index.js']) {
  const path = new URL(entry, dist)
  const source = readFileSync(path, 'utf8')
  if (source.includes(guarded)) continue
  if (source.split(original).length !== 2) {
    throw new Error(`Recheck the v-calendar empty day range patch for ${entry}`)
  }
  writeFileSync(path, source.replace(original, guarded))
}
