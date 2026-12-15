import { execFileSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { pathToFileURL } from 'node:url'
import { expect, it } from 'vitest'

const require = createRequire(import.meta.url)

it('packages and reinstalls a staged native binary with the patched tar API', () => {
  const cwd = mkdtempSync(join(tmpdir(), 'opnform-node-pre-gyp-'))
  try {
    const remote = join(cwd, 'remote')
    const modulePath = join(cwd, 'native')
    const binary = join(modulePath, 'fixture.node')
    mkdirSync(remote)
    mkdirSync(modulePath)
    writeFileSync(binary, 'synthetic native binary')
    writeFileSync(join(cwd, 'package.json'), JSON.stringify({
      name: 'fixture',
      version: '1.0.0',
      main: 'index.js',
      binary: {
        module_name: 'fixture',
        module_path: './native',
        package_name: 'fixture.tar.gz',
        host: pathToFileURL(remote + '/').href,
      },
    }))

    const cli = require.resolve('@mapbox/node-pre-gyp/bin/node-pre-gyp')
    const run = (command: string) => execFileSync(process.execPath, [cli, command], { cwd, timeout: 5000 })
    run('package')
    copyFileSync(join(cwd, 'build/stage/fixture.tar.gz'), join(remote, 'fixture.tar.gz'))
    rmSync(binary)
    run('install')
    expect(readFileSync(binary, 'utf8')).toBe('synthetic native binary')
  } finally {
    rmSync(cwd, { force: true, recursive: true })
  }
})
