import { execFileSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { describe, expect, it, onTestFinished } from 'vitest'

const original = 'document.getElementById("__NUXT_DATA__")'
const scoped = 'document.querySelector("script#__NUXT_DATA__")'
const targets = ['dist/app/entry.js', 'dist/app/composables/payload.js']
const script = 'patch-nuxt-payload-id.mjs'

function fixture(version = '4.7.1') {
  const root = mkdtempSync(join(tmpdir(), 'nuxt-patch-'))
  onTestFinished(() => rmSync(root, { recursive: true, force: true }))
  copyFileSync(join(import.meta.dirname, '../../scripts', script), join(root, script))
  const nuxt = join(root, 'node_modules/nuxt')
  mkdirSync(join(nuxt, 'dist/app/composables'), { recursive: true })
  writeFileSync(join(nuxt, 'package.json'), JSON.stringify({ version }))
  const files = targets.map(entry => join(nuxt, entry))
  for (const file of files) writeFileSync(file, original)
  const run = () => execFileSync(process.execPath, [script], { cwd: root, stdio: 'pipe' })
  return { files, run }
}

describe('Nuxt payload lookup patch', () => {
  it('updates both files and can run again', () => {
    const { files, run } = fixture()
    run()
    run()
    for (const file of files) expect(readFileSync(file, 'utf8')).toBe(scoped)
  })

  it('requires review on a Nuxt upgrade', () => {
    expect(fixture('4.7.2').run).toThrow(/Recheck the Nuxt payload lookup patch/)
  })

  it.each(['', original + original, original + scoped, scoped + scoped])('rejects unexpected source %j before writing', (source) => {
    const { files, run } = fixture()
    writeFileSync(files[1], source)
    expect(run).toThrow(/Expected exactly one Nuxt payload lookup in dist\/app\/composables\/payload.js/)
    expect(readFileSync(files[0], 'utf8')).toBe(original)
  })

  it('applies the scoped lookup in both installed Nuxt client files', () => {
    const nuxt = dirname(createRequire(import.meta.url).resolve('nuxt/package.json'))
    for (const entry of targets) {
      const source = readFileSync(join(nuxt, entry), 'utf8')
      expect(source, entry).not.toContain(original)
      expect(source.split(scoped), entry).toHaveLength(2)
    }
  })
})
