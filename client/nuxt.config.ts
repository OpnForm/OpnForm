// https://nuxt.com/docs/api/configuration/nuxt-config
import runtimeConfig from "./runtimeConfig"
import sitemap from "./sitemap"
import { configurePublicSiteRoutes, defaultPublicLocale, getPublicLocale } from "./lib/public-site-routes.js"
import { sentryVitePlugin } from "@sentry/vite-plugin"
import { SENTRY_APPLICATION_KEY } from "./lib/telemetry/third-party-errors"

const isUnitTestMode = !!process.env.VITEST
const isE2EMode = process.env.E2E === '1'
const isDevtoolsEnabled =
  process.env.NUXT_DEVTOOLS === '1' && !isE2EMode && process.env.NODE_ENV !== 'production'
const buildDir = process.env.NUXT_BUILD_DIR
const viteCacheDir = process.env.NUXT_VITE_CACHE_DIR
const sentryBundleSizeOptimizations = {
  excludeDebugStatements: true,
  excludeTracing: true,
  excludeReplayShadowDom: true,
  excludeReplayIframe: true,
  excludeReplayWorker: true,
}

export default defineNuxtConfig({
  // Keep the existing app paths while using Nuxt 4 runtime behavior.
  srcDir: '.',
  dir: { app: 'app' },
  loglevel: process.env.NUXT_LOG_LEVEL || 'info',
  devtools: {enabled: isDevtoolsEnabled},
  buildDir: buildDir || '.nuxt',
  ...(viteCacheDir ? {vite: {cacheDir: viteCacheDir}} : {}),
  css: ['~/css/app.css'],
  nitro: { awsAmplify: { runtime: 'nodejs24.x' }, compressPublicAssets: { gzip: true, brotli: true } },
  routeRules: {
      '/_nuxt/**': { headers: { 'cache-control': 'public, max-age=31536000, immutable' } },
      '/_nuxt/builds/latest.json': { headers: { 'cache-control': 'no-store' } },
      '/fonts/**': { headers: { 'cache-control': 'public, max-age=3600' } },
      '/img/**': { headers: { 'cache-control': 'public, max-age=3600' } },
  },
  content: {
    experimental: { sqliteConnector: 'native' },
  },
  // Process component styles as well as Nuxt UI's global Tailwind entry.
  postcss: { plugins: { '@tailwindcss/postcss': {} } },

  hooks: {
      'pages:extend': configurePublicSiteRoutes,
      // Our .mdx files use Markdown with Vue components (MDC).
      'content:file:beforeParse': ({ file }) => {
          if (file.extension === '.mdx') file.extension = '.md'
      },
      'vite:extendConfig': (config, { isClient }) => {
          if (!isClient) return
          // The Nuxt Sentry module only installs its build plugin when source maps are enabled.
          if (process.env.NODE_ENV === 'production' && !isE2EMode && !isUnitTestMode && !process.env.SENTRY_AUTH_TOKEN) {
              config.plugins ??= []
              config.plugins.push(sentryVitePlugin({
                  applicationKey: SENTRY_APPLICATION_KEY,
                  bundleSizeOptimizations: sentryBundleSizeOptimizations,
                  sourcemaps: { disable: true },
                  release: { inject: false, create: false, finalize: false },
                  telemetry: false,
              }))
          }
          config.build ||= {}
          config.build.rolldownOptions ||= {}
          config.build.rolldownOptions.output = {
              ...config.build.rolldownOptions.output,
              codeSplitting: {
                  groups: [{
                      name: 'i18n-runtime',
                      test: /node_modules\/(?:@nuxtjs\/i18n\/dist\/runtime\/|vue-i18n\/|@intlify\/)/,
                      includeDependenciesRecursively: false,
                  }, {
                      name: 'nuxt-app-runtime',
                      // These Nuxt utilities are loaded by the app entry on every page.
                      test: /node_modules\/nuxt\/dist\/app\/(?:composables\/(?:ready|server-prefetch|state|url)|compat\/idle-callback|diagnostics\/state)\.js$/,
                      includeDependenciesRecursively: false,
                  }, {
                      name: 'vueuse-runtime',
                      // Core reads shared's isClient at module load. Splitting them across
                      // the entry and runtime can leave storage and visibility observers disabled.
                      test: /node_modules\/@vueuse\/(?:core|shared)\/dist\/index\.js$/,
                      includeDependenciesRecursively: false,
                  }, {
                      name: 'shared-runtime',
                      // Share Nuxt UI's standalone utilities with the other common libraries.
                      test: /node_modules\/(?:@vue\/|vue\/|vue-router\/|pinia\/|@vueuse\/|@unhead\/|unhead\/|@tanstack\/|reka-ui\/|defu\/|destr\/|ufo\/|ofetch\/|h3\/|unctx\/|hookable\/|klona\/|tailwind-variants\/|tailwind-merge\/|@nuxt\/ui\/dist\/runtime\/utils\/index\.js$)/,
                      minShareCount: 20,
                      includeDependenciesRecursively: false,
                  }],
              },
          }
      },
      'build:manifest': (manifest) => {
          // Nuxt follows every dynamicImports edge while generating resource hints,
          // including all route middleware, locales and optional form/editor code.
          // Keep those chunks on-demand; modules actually rendered during SSR are
          // still tracked and emitted through their regular manifest imports.
          Object.values(manifest).forEach((entry) => {
              if (entry.dynamicImports) entry.dynamicImports = []
          })
      },
  },

  // Disable certain plugins during testing
  modules: isUnitTestMode ? [] : [
      '@pinia/nuxt', 
      '@vueuse/nuxt', 
      '@nuxtjs/sitemap',
      '@nuxt/content',
      '@nuxt/ui', 
      'nuxt-utm', 
      '@nuxtjs/i18n',
      '@nuxt/icon', 
      ...(isE2EMode ? [] : ['@sentry/nuxt/module']),
      '~/modules/ui-locale-chunks.js',
  ],

  // Skip plugin initialization during tests
  plugins: isUnitTestMode ? [
      // Only include plugins safe for testing
  ] : [
      // Full plugin list for production/dev
  ],

  build: {
      transpile: ["vue-notion", "vue-signature-pad", "@zxing/library"],
  },

  i18n: {
      locales: [
        { code: 'ar', name: 'Arabic', iso: 'ar-EG', file: 'ar.json' },
        { code: 'bn', name: 'Bengali', iso: 'bn-BD', file: 'bn.json' },
        { code: 'ca', name: 'Valencian/Catalan', iso: 'ca-ES', file: 'ca.json' },
        { code: 'cs', name: 'Czech', iso: 'cs-CZ', file: 'cs.json' },
        { code: 'de', name: 'German', iso: 'de-DE', file: 'de.json' },
        { code: 'en', name: 'English', iso: 'en-US', file: 'en.json' },
        { code: 'es', name: 'Spanish', iso: 'es-ES', file: 'es.json' },
        { code: 'eu', name: 'Basque', iso: 'eu-ES', file: 'eu.json' },
        { code: 'fr', name: 'French', iso: 'fr-FR', file: 'fr.json' },
        { code: 'gl', name: 'Galician', iso: 'gl-ES', file: 'gl.json' },
        { code: 'hi', name: 'Hindi', iso: 'hi-IN', file: 'hi.json' },
        { code: 'hu', name: 'Hungarian', iso: 'hu-HU', file: 'hu.json' },
        { code: 'it', name: 'Italian', iso: 'it-IT', file: 'it.json' },
        { code: 'ja', name: 'Japanese', iso: 'ja-JP', file: 'ja.json' },
        { code: 'jv', name: 'Javanese', iso: 'jv-ID', file: 'jv.json' },
        { code: 'ko', name: 'Korean', iso: 'ko-KR', file: 'ko.json' },
        { code: 'mr', name: 'Marathi', iso: 'mr-IN', file: 'mr.json' },
        { code: 'nl', name: 'Dutch', iso: 'nl-NL', file: 'nl.json' },
        { code: 'pa', name: 'Punjabi', iso: 'pa-IN', file: 'pa.json' },
        { code: 'pl', name: 'Polish', iso: 'pl-PL', file: 'pl.json' },
        { code: 'pt', name: 'Portuguese', iso: 'pt-BR', file: 'pt.json' },
        { code: 'ru', name: 'Russian', iso: 'ru-RU', file: 'ru.json' },
        { code: 'sk', name: 'Slovak', iso: 'sk-SK', file: 'sk.json' },
        { code: 'sr', name: 'Serbian', iso: 'sr-RS', file: 'sr.json' },
        { code: 'sv', name: 'Swedish', iso: 'sv-SE', file: 'sv.json' },
        { code: 'ta', name: 'Tamil', iso: 'ta-IN', file: 'ta.json' },
        { code: 'te', name: 'Telugu', iso: 'te-IN', file: 'te.json' },
        { code: 'tr', name: 'Turkish', iso: 'tr-TR', file: 'tr.json' },
        { code: 'uk', name: 'Ukrainian', iso: 'uk-UA', file: 'uk.json' },
        { code: 'ur', name: 'Urdu', iso: 'ur-PK', file: 'ur.json' },
        { code: 'vi', name: 'Vietnamese', iso: 'vi-VN', file: 'vi.json' },
        { code: 'zh', name: 'Chinese', iso: 'zh-CN', file: 'zh.json' },
      ].map((locale) => {
        const site = getPublicLocale(locale.code)
        return site ? {
          code: locale.code,
          name: locale.name,
          iso: locale.iso,
          language: site.language,
          files: [locale.file, `site/${locale.code}.json`],
        } : locale
      }),
      defaultLocale: defaultPublicLocale,
      langDir: 'lang/',
      strategy: 'prefix_except_default',
      detectBrowserLanguage: false,
  },

  experimental: {
      inlineRouteRules: true,
      defaults: { nuxtLink: { prefetchOn: { visibility: false, interaction: true } } },
      emitRouteChunkError: 'manual'
  },

  sentry: {
      applicationKey: SENTRY_APPLICATION_KEY,
      authToken: process.env.SENTRY_AUTH_TOKEN,
      org: process.env.SENTRY_ORG || 'opnform',
      project: process.env.SENTRY_PROJECT || 'opnform-vue',
      sourcemaps: {
          disable: !process.env.SENTRY_AUTH_TOKEN,
          filesToDeleteAfterUpload: ['./.output/public/**/*.map', './.nuxt/dist/client/**/*.map'],
      },
      bundleSizeOptimizations: sentryBundleSizeOptimizations,
  },

  sourcemap: { client: process.env.SENTRY_AUTH_TOKEN ? 'hidden' : false },

  gtag: {
      id: process.env.NUXT_PUBLIC_GOOGLE_ANALYTICS_CODE,
  },

  ui: {
    theme: {
        colors: [
            'primary',
            'secondary',
            'success',
            'error',
            'warning',
            'info',
            'neutral',
            'form'
        ]
    }
  },

  components: [
      {
          path: '~/components/forms/core',
          pathPrefix: false,
          global: true,
      },
      {
          path: '~/components/forms/heavy',
          pathPrefix: false,
          global: false,
      },
      {
          path: '~/components/global',
          pathPrefix: false,
      },
      {
          path: '~/components/pages',
          pathPrefix: false,
      },
      '~/components',
  ],

  colorMode: {
      preference: 'light',
      fallback: 'light',
      classPrefix: '',
  },

  icon: {
      // Keep Nuxt's icon endpoint outside /api, which proxies route to Laravel.
      localApiEndpoint: '/_nuxt_icon',
      // Managed E2E worktrees place buildDir outside client/node_modules, so
      // locally-installed JSON collections cannot be resolved at runtime there.
      serverBundle: (isE2EMode || buildDir) ? 'remote' : { externalizeIconsJson: true },
      customCollections: [
          {
              prefix: 'opnform',
              dir: './public/icons'
          },
      ],
      clientBundle: {
          icons: [
              'ix:mandatory',
          ],
          includeCustomCollections: true,
          scan: false,
      },
    },

  devServer: {
    host: process.env.NUXT_HOST || 'localhost',
    port: Number(process.env.NUXT_PORT) || 3000,
  },

  sitemap,
  runtimeConfig,
  compatibilityDate: '2024-10-30'
})
