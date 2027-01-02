<template>
  <nav v-if="hasNavbar" class="relative bg-white dark:bg-notion-dark">
    <div class="max-w-7xl mx-auto px-3 sm:px-8">
      <div class="flex items-center justify-between h-14">
        <div class="flex min-w-0 items-center gap-2">
          <NuxtLink
            :to="publicPath({ name: user ? 'home' : 'index' })"
            class="shrink-0 font-semibold hover:no-underline flex items-center"
          >
            <img :src="isSelfHosted ? instanceLogoUrl : '/img/logo.svg'" :alt="isSelfHosted ? instanceName : 'OpnForm'" class="w-6 h-6 object-contain" />
            <span
              aria-hidden="true"
              class="ml-2 max-w-48 truncate text-md text-neutral-950 dark:text-white"
              :class="showMobileMenu ? 'max-[360px]:hidden' : 'hidden sm:inline'"
              >{{ isSelfHosted ? instanceName : 'OpnForm' }}</span
            >
          </NuxtLink>
          <WorkspaceDropdown v-if="user" class="ml-6">
            <template #default="{ workspace }">
              <button
                v-if="workspace"
                :class="navLinkClasses"
                class="flex items-center"
              >
                <WorkspaceIcon :workspace="workspace" />
                <p
                  class="hidden md:block max-w-10 truncate text-sm ml-2 text-neutral-800 dark:text-neutral-200"
                >
                  {{ workspace.name }}
                </p>
              </button>
            </template>
          </WorkspaceDropdown>
        </div>
        <NuxtLink v-if="showTemplates" :to="publicPath({ name: 'templates' })" :class="navLinkClasses" class="ml-auto !w-auto">
          {{ publicCopy('templates') }}
        </NuxtLink>
        <div class="hidden md:flex items-center gap-x-1 lg:gap-x-2" :class="{ 'ml-auto': !showTemplates }">
          <NuxtLink
            v-if="user"
            :to="{ name: 'home' }"
            :class="navLinkClasses"
            class="hidden lg:block"
          >
            {{ publicCopy('myForms') }}
          </NuxtLink>
          <NuxtLink
            v-if="!isSelfHosted && pageName !== 'enterprise'"
            :to="publicPath({ name: 'enterprise' })"
            :class="navLinkClasses"
            class="hidden lg:block"
          >
            {{ publicCopy('enterprise') }}
          </NuxtLink>
          <NuxtLink
            v-if="!isSelfHosted && pageName !== 'integrations'"
            :to="publicPath({ name: 'integrations' })"
            :class="navLinkClasses"
            class="hidden md:block"
          >
            {{ publicCopy('integrations') }}
          </NuxtLink>
          <NuxtLink
            v-if="!isSelfHosted && pageName !== 'features'"
            :to="publicPath({ name: 'features' })"
            :class="navLinkClasses"
            class="hidden xl:block"
          >
            {{ publicCopy('features') }}
          </NuxtLink>
          <NuxtLink
            v-if="showAiBuilder"
            :to="publicPath({ name: 'ai-form-builder' })"
            :class="navLinkClasses"
            class="hidden lg:inline"
          >
            {{ publicCopy('aiFormBuilder') }}
          </NuxtLink>
          <NuxtLink
            v-if="showPricing"
            :to="publicPath({ name: 'pricing' })"
            :class="navLinkClasses"
          >
            <span
              v-if="user && workspace && !workspaceIsPaid"
              class="text-primary"
              >{{ publicCopy('upgrade') }}</span
            >
            <span v-else>{{ publicCopy('pricing') }}</span>
          </NuxtLink>

          <NuxtLink
            v-if="!branding.hide_docs"
            :href="opnformConfig.links.tech_docs"
            :class="navLinkClasses"
            target="_blank"
            class="hidden 2xl:block"
          >
            {{ publicCopy('documentation') }}
          </NuxtLink>

          <!-- <template v-if="appStore.featureBaseEnabled">
            <button
              v-if="user"
              :class="navLinkClasses"
              class="hidden xl:block"
              @click.prevent="openChangelog"
            >
              What's new?
              <span
                v-if="hasNewChanges"
                id="fb-update-badge"
                class="bg-blue-500 rounded-full px-2 ml-1 text-white"
              />
            </button>
            <a
              v-else
              :href="opnformConfig.links.changelog_url"
              target="_blank"
              :class="navLinkClasses"
              class="hidden xl:block"
            >
              What's new?
            </a>
          </template> -->
        </div>

        <div class="block">
          <div class="flex items-center gap-2">
            <div class="md:ml-6 lg:ml-8 xl:ml-12 relative">
              <div class="relative inline-block text-left">
                <UserDropdown v-if="user">
                  <template #default="{ user }">
                    <button
                      id="dropdown-menu-button"
                      type="button"
                      :class="navLinkClasses"
                      class="flex items-center"
                      dusk="nav-dropdown-button"
                    >
                      <img :src="user.photo_url" class="rounded-full w-6 h-6" :alt="publicCopy('yourProfile')" width="24" height="24" />
                      <p class="ml-2 hidden sm:inline max-w-20 truncate">
                        {{ user.name }}
                      </p>
                    </button>
                  </template>
                </UserDropdown>
                <div v-else class="flex gap-2 sm:gap-4">
                  <UButton
                    v-if="pageName !== 'login'"
                    :class="{ 'hidden md:inline-flex': showMobileMenu }"
                    :to="publicPath({ name: 'login' })"
                    class="bg-neutral-100! text-neutral-950! text-sm leading-5 font-medium"
                    :label="publicCopy('login')"
                  />

                  <TrackClick
                    class="flex items-center"
                    v-if="!isSelfHosted"
                    name="nav_create_form_click"
                  >
                    <UButton
                      :to="publicPath({ name: 'forms-create-guest' })"
                      color="primary"
                      :class="{ 'max-md:min-h-10 max-md:rounded-xl max-md:text-[13px] max-md:[&_.iconify]:hidden': showMobileMenu }"
                      trailing-icon="i-heroicons-arrow-up-right-20-solid"
                      :label="publicCopy('createAForm')"
                    />
                  </TrackClick>
                </div>
              </div>
            </div>
            <SiteMobileMenu v-if="showMobileMenu" :show-pricing="showPricing" :show-ai-builder="showAiBuilder" />
          </div>
        </div>
      </div>
    </div>
  </nav>
</template>

<script setup>
import { computed } from "vue"
import { useRoute } from "#imports"
import { getPublicPageLocales } from "~/lib/public-site-routes"

const WorkspaceDropdown = defineAsyncComponent(() => import("../dashboard/WorkspaceDropdown.vue"))
import WorkspaceIcon from "~/components/workspaces/WorkspaceIcon.vue"
const UserDropdown = defineAsyncComponent(() => import("../dashboard/UserDropdown.vue"))

import opnformConfig from "~/opnform.config.js"
import { useFeatureFlag } from "~/composables/useFeatureFlag"
import TrackClick from "~/components/global/TrackClick.vue"

const { publicCopy, publicPath } = usePublicSite()

// Stores & composables
const { current: workspace } = useCurrentWorkspace()

const { data: user } = useAuth().user()
const isIframe = useIsIframe()
const isSelfHosted = computed(() => useFeatureFlag("self_hosted"))
const { branding, instanceName, instanceLogoUrl } = useInstanceBranding()
const { workspaceIsPaid } = useBillingUpsell()
const route = useRoute()
const getRouteBaseName = useRouteBaseName()
const pageName = computed(() => getRouteBaseName(route))
const showTemplates = computed(() => isSelfHosted.value && (!!user.value || !branding.value.hide_templates))
const showPricing = computed(() =>
  !isSelfHosted.value && pageName.value !== 'pricing' && !!useFeatureFlag('billing.enabled'),
)
const showAiBuilder = computed(() =>
  !isSelfHosted.value && !user.value && pageName.value !== 'ai-form-builder' && !!useFeatureFlag('ai_features'),
)
const showMobileMenu = computed(() =>
  !user.value && !isSelfHosted.value &&
  (getPublicPageLocales(route.path).length > 0 || route.path.startsWith('/templates')),
)

// Get current form for forms-slug routes
const isFormSlugRoute = computed(
  () => route.name && route.name.startsWith("forms-slug"),
)
const formSlug = computed(() =>
  isFormSlugRoute.value ? route.params.slug : null,
)
const { data: form } = useForms().detail(formSlug.value, {
  usePrivate: true,
  enabled: computed(() => !!formSlug.value),
})

// Constants / classes
const navLinkClasses =
  "border border-transparent hover:border-neutral-200 text-neutral-600 hover:text-neutral-950 hover:no-underline dark:hover:text-white py-2.5 px-3 hover:bg-neutral-50 rounded-md text-sm leading-5 font-medium transition-colors w-full md:w-auto text-center md:text-left"

const hasNavbar = computed(() => {
  if (isIframe.value) return false
  if (isSelfHosted.value && pageName.value === 'index') return false

  if (route.name && route.name === "forms-slug") {
    if (form.value || import.meta.server) {
      return false
    }
    // Form not found/404 case - show the navbar
    return true
  }
  return true
})

</script>
