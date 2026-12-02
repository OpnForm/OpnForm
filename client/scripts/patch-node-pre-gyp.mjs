import { readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'

const require = createRequire(import.meta.url)
const manifest = require.resolve('@mapbox/node-pre-gyp/package.json')
const { version } = require(manifest)
if (version !== '2.0.3') {
  throw new Error(`Recheck the node-pre-gyp tar compatibility patch for version ${version}`)
}

const { version: tarVersion } = createRequire(manifest)('tar/package.json')
if (!tarVersion.startsWith('8.')) {
  throw new Error(`Recheck the node-pre-gyp compatibility patch for tar ${tarVersion}`)
}

// node-pre-gyp 2.0.3 expects tar v7. Keep this patch scoped to its two
// incompatible commands until upstream uses tar v8's promise-based API.
const patches = {
  'package': [[
    `      tar.create({`,
    `      return tar.create({`,
  ], [
    `      }, files, (err2) => {
        if (err2)  console.error('[' + package_json.name + '] ' + err2.message);
        else log.info('package', 'Binary staged at "' + tarball + '"');
        return callback(err2);
      });`,
    `      }, files).then(() => {
        log.info('package', 'Binary staged at "' + tarball + '"');
        callback();
      });`,
  ]],
  install: [[
    `      dataStream.pipe(extract(targetDir, countExtractions))
        .on('error', (e) => {
          callback(e);
        })
        .on('close', () => {
          log.info('install', \`extracted file count: \${extractions}\`);
          callback();
        });`,
    `      extract(dataStream, targetDir, countExtractions).then(() => {
        log.info('install', \`extracted file count: \${extractions}\`);
        callback();
      }, callback);`,
  ], [
    `      return new Promise((resolve, reject) => {
        let extractions = 0;
        const countExtractions = (entry) => {
          extractions += 1;
          log.info('install', \`unpacking \${entry.path}\`);
        };

        dataStream.pipe(extract(targetDir, countExtractions))
          .on('error', (e) => {
            reject(e);
          });
        dataStream.on('end', () => {
          resolve(\`extracted file count: \${extractions}\`);
        });
        dataStream.on('error', (e) => {
          reject(e);
        });
      });`,
    `      let extractions = 0;
      const countExtractions = (entry) => {
        extractions += 1;
        log.info('install', \`unpacking \${entry.path}\`);
      };

      return extract(dataStream, targetDir, countExtractions)
        .then(() => \`extracted file count: \${extractions}\`);`,
  ], [
    `function extract(to, onentry) {
  return tar.extract({
    cwd: to,
    strip: 1,
    onentry`,
    `function extract(input, to, onEntry) {
  return tar.extract({
    input,
    cwd: to,
    strip: 1,
    onEntry`,
  ], [
    `  fs.createReadStream(from).pipe(extract(targetDir, countExtractions))
    .on('close', afterExtract)
    .on('error', afterExtract);`,
    `  extract(fs.createReadStream(from), targetDir, countExtractions)
    .then(() => afterExtract(), afterExtract);`,
  ]],
}

for (const [module, replacements] of Object.entries(patches)) {
  const file = require.resolve(`@mapbox/node-pre-gyp/lib/${module}.js`)
  const original = readFileSync(file, 'utf8')
  let updated = original
  for (const [before, after] of replacements) {
    if (updated.includes(after)) continue
    if (!updated.includes(before)) throw new Error(`Unexpected node-pre-gyp source in ${module}.js`)
    updated = updated.replace(before, after)
  }
  if (updated !== original) writeFileSync(file, updated)
}
