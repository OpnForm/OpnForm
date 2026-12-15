import { computed, ref } from 'vue'
import { vi } from 'vitest'
import englishPublicCopy from '../../i18n/lang/site/en.json'

vi.mock('~/middleware/auth', () => ({
  default: () => {},
}))

vi.mock('~/middleware/auth.js', () => ({
  default: () => {},
}))

globalThis.useAuthStore = () => ({
  token: null,
  initStore: vi.fn(),
  clearToken: vi.fn(),
})

globalThis.useQueryClient = () => ({
  getQueryData: vi.fn(),
  clear: vi.fn(),
})

globalThis.useAuth = () => ({
  user: () => ({ suspense: vi.fn() }),
})

globalThis.useWorkspaces = () => ({
  list: () => ({ suspense: vi.fn() }),
})

globalThis.useOverlay = () => ({
  create: () => ({
    open: vi.fn(),
    close: vi.fn(),
  }),
})

globalThis.useRoute = () => ({
  query: {},
})

globalThis.useRouter = () => ({
  currentRoute: ref({ path: "/forms/example" }),
  replace: vi.fn(),
  push: vi.fn(),
})

globalThis.useRouteQuery = () => ref(null)

globalThis.useIsAuthenticated = () => ({
  isAuthenticated: computed(() => false),
})

globalThis.useGtm = () => ({
  trackEvent: vi.fn(),
})

globalThis.navigateTo = vi.fn()

globalThis.useCookie = () => ({
  value: null,
})

globalThis.useLocalePath = () => (target: unknown) => target
globalThis.useI18n = () => ({
  loadLocaleMessages: async () => {},
  te: () => true,
  t: (key: string, values: Record<string, string | number> = {}) => {
    const message = (englishPublicCopy.publicSite as Record<string, string>)[key.replace(/^publicSite\./, '')] ?? key
    return message.replace(/\{(\w+)\}/g, (match, name) => String(values[name] ?? match))
  },
})
