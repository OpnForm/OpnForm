if (process.env.NODE_ENV === 'production' && (
  process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN === 'true' ||
  process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN_EMAIL || process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN_PASSWORD
)) {
  throw new Error('Development auto-login credentials must be removed before a production build.')
}

function parseNumber(value, defaultValue = 0) {
  const parsedValue = parseFloat(value)
  return isNaN(parsedValue) ? defaultValue : parsedValue
}

export default {
  // Keys within public, will be also exposed to the client-side
  public: {
    gtm: {
      id: process.env.NUXT_PUBLIC_GTM_CODE || 'GTM-XXXXXX',
      enabled: false,
    },
    apiBase: process.env.NUXT_PUBLIC_API_BASE || '',
    appUrl: process.env.NUXT_PUBLIC_APP_URL || '',
    env: process.env.NUXT_PUBLIC_ENV || 'local',
    codexAutoLogin: process.env.NODE_ENV !== 'production' && process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN === 'true',
    codexAutoLoginEmail: process.env.NODE_ENV !== 'production' ? (process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN_EMAIL || null) : null,
    codexAutoLoginPassword: process.env.NODE_ENV !== 'production' ? (process.env.NUXT_PUBLIC_CODEX_AUTO_LOGIN_PASSWORD || null) : null,
    hCaptchaSiteKey: process.env.NUXT_PUBLIC_H_CAPTCHA_SITE_KEY || null,
    reCaptchaSiteKey: process.env.NUXT_PUBLIC_RE_CAPTCHA_SITE_KEY || null,
    // A self-hosted Cap server's endpoint for one site key, ending in a slash: https://cap.example.com/<site key>/
    capApiEndpoint: process.env.NUXT_PUBLIC_CAP_API_ENDPOINT || null,
    amplitudeCode: process.env.NUXT_PUBLIC_AMPLITUDE_CODE || null,
    crispWebsiteId: process.env.NUXT_PUBLIC_CRISP_WEBSITE_ID || null,
    rootRedirectUrl: process.env.NUXT_PUBLIC_ROOT_REDIRECT_URL || null,
    selfHostedName: process.env.NUXT_PUBLIC_SELF_HOSTED_NAME || '',
    selfHostedLogoUrl: process.env.NUXT_PUBLIC_SELF_HOSTED_LOGO_URL || '',
    selfHostedPrivacyPolicyUrl: process.env.NUXT_PUBLIC_SELF_HOSTED_PRIVACY_POLICY_URL || '',
    selfHostedTermsUrl: process.env.NUXT_PUBLIC_SELF_HOSTED_TERMS_URL || '',
    
    featureBaseOrganization: process.env.NUXT_PUBLIC_FEATURE_BASE_ORGANISATION || null,

    // Config within public will be also exposed to the client
    SENTRY_DSN_PUBLIC: process.env.SENTRY_DSN_PUBLIC,
    SENTRY_TRACES_SAMPLE_RATE: parseNumber(process.env.SENTRY_TRACES_SAMPLE_RATE),
    SENTRY_REPLAY_SAMPLE_RATE: parseNumber(process.env.SENTRY_REPLAY_SAMPLE_RATE),
    SENTRY_ERROR_REPLAY_SAMPLE_RATE: parseNumber(process.env.SENTRY_ERROR_REPLAY_SAMPLE_RATE),

    clarityProjectId: process.env.NUXT_PUBLIC_CLARITY_PROJECT_ID || null,

    /** Cloud API base URL. Used for self-hosted license checkout from the client. */
    licenseApiEndpoint: process.env.NUXT_PUBLIC_LICENSE_API_ENDPOINT || 'https://api.opnform.com',
  },

  /**
   * Used to authenticate that the requests are coming from the server - not from a client.
   */
  apiSecret: process.env.NUXT_API_SECRET || '',
  privateApiBase: process.env.NUXT_PRIVATE_API_BASE || null,
  // Comma-separated list of domains allowed to embed the entire platform (server-only)
  allowedEmbedDomains: process.env.NUXT_ALLOWED_EMBED_DOMAINS || process.env.NUXT_PUBLIC_ALLOWED_EMBED_DOMAINS || '',
}
