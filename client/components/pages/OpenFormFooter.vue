<template>
  <SelfHostedFooter v-if="isSelfHosted" />
  <template v-else>
    <SiteFooterCta v-if="showCta" :show-pricing="showPricing" />
    <footer class="bg-white">
      <div class="px-4 sm:px-8 lg:px-12 pt-8 sm:pt-14 lg:pt-16 pb-12 sm:pb-16 lg:pb-24">
        <div
          class="max-w-266 mx-auto grid grid-cols-1 gap-10 lg:grid-cols-[minmax(220px,0.8fr)_minmax(0,2.2fr)] lg:gap-14 xl:gap-20"
        >
          <div class="flex flex-col gap-6 lg:gap-8">
            <div>
              <NuxtLink
                :to="publicPath({ name: user ? 'home' : 'index' })"
                class="inline-flex items-center gap-2 hover:no-underline"
              >
                <img src="/img/logo.svg" alt="OpnForm" class="h-10 w-10" />
                <span class="text-2xl font-semibold tracking-tight text-neutral-950"
                  >OpnForm</span
                >
              </NuxtLink>

              <div class="mt-6 flex items-center gap-3 lg:mt-8">
                <a
                  v-for="social in socialLinks"
                  :key="social.label"
                  :href="social.href"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="h-11 w-11 sm:h-10 sm:w-10 rounded-full flex items-center justify-center transition-colors border border-neutral-200 hover:border-neutral-300 hover:bg-neutral-50"
                  :aria-label="social.label"
                >
                  <UIcon :name="social.icon" class="h-4 w-4 text-neutral-600" />
                </a>
              </div>
            </div>

            <div class="text-sm leading-5 font-medium text-neutral-600">
              © {{ currYear }} {{ publicCopy('opnformAllRightsReserved') }}
              <div class="mt-2 flex items-center gap-2">
                <img src="/img/pages/enterprise/eu.svg" alt="" width="21" height="14" class="rounded-xs" />
                {{ publicCopy('madeInEurope') }}
              </div>
              <span v-if="version" class="block mt-1">
                {{ publicCopy('version') }} {{ version }}
              </span>
              <PublicLanguageSwitcher class="mt-4 block text-neutral-600" />
            </div>
          </div>

          <nav :aria-label="publicCopy('footerNavigation')" class="lg:pt-1">
            <div class="grid grid-cols-2 gap-x-4 gap-y-7 sm:gap-x-6 sm:gap-y-9 md:grid-cols-5 md:gap-x-8 lg:gap-x-10 xl:gap-x-12">
              <div
                v-for="group in linkGroups"
                :key="group.title"
                :class="{ 'col-span-2': group.wide, 'max-md:col-span-2': group.wideOnMobile }"
              >
                <div
                  class="text-sm leading-5 font-medium text-neutral-950"
                >
                  {{ group.title }}
                </div>

                <div
                  :class="[
                    'mt-2 gap-1 sm:mt-3 sm:gap-3',
                    group.wide || group.wideOnMobile
                      ? 'grid grid-cols-2 gap-x-4 sm:gap-x-6 md:gap-x-8'
                      : 'flex flex-col items-start',
                    { 'md:grid-cols-1': group.wideOnMobile },
                  ]"
                >
                  <NuxtLink
                    v-for="link in group.links"
                    :key="link.label"
                    :to="link.to ?? link.href"
                    :external="!!link.href"
                    :target="link.href ? '_blank' : undefined"
                    :rel="link.href ? 'noopener noreferrer' : undefined"
                    class="flex min-h-11 max-w-full items-center text-sm leading-5 font-medium text-neutral-600 wrap-anywhere transition-colors hover:text-neutral-950 hover:no-underline sm:min-h-7"
                  >
                    {{ link.label }}
                  </NuxtLink>
                </div>
              </div>
            </div>
          </nav>
        </div>
      </div>
    </footer>
  </template>
</template>

<script setup>
import opnformConfig from "~/opnform.config.js"

const { publicCopy, publicPath } = usePublicSite()

defineProps({
  showCta: {
    type: Boolean,
    default: true,
  },
  showPricing: {
    type: Boolean,
    default: true,
  },
})

const isSelfHosted = computed(() => !!useFeatureFlag('self_hosted'))
const { data: user } = useAuth().user()
const currYear = new Date().getFullYear()

const version = computed(() => useFeatureFlag("version"))

const socialLinks = [
  { label: "X", href: opnformConfig.links.twitter, icon: "i-simple-icons-x" },
  {
    label: "Discord",
    href: opnformConfig.links.discord,
    icon: "i-simple-icons-discord",
  },
  {
    label: "GitHub",
    href: opnformConfig.links.github_url,
    icon: "i-simple-icons-github",
  },
]

const linkGroups = computed(() => [
  {
    title: publicCopy('product'),
    wideOnMobile: true,
    links: [
      { label: publicCopy('pricing'), to: publicPath({ name: "pricing" }) },
      { label: publicCopy('features'), to: publicPath({ name: "features" }) },
      { label: publicCopy('integrations'), to: publicPath({ name: "integrations" }) },
      { label: "ChatGPT", to: publicPath({ name: "form-builder-for-chatgpt" }) },
      { label: publicCopy('enterprise'), to: publicPath({ name: "enterprise" }) },
      { label: publicCopy('industry'), to: publicPath({ name: "industry" }) },
      { label: publicCopy('templates'), to: publicPath({ name: "templates" }) },
    ],
  },
  {
    title: publicCopy('comparisons'),
    wide: true,
    links: [
      { label: publicCopy('vsGoogleForms'), to: publicPath({ name: "opnform-vs-googleforms" }) },
      { label: publicCopy('vsTypeform'), to: publicPath({ name: "opnform-vs-typeform" }) },
      { label: publicCopy('vsFillout'), to: publicPath({ name: "opnform-vs-fillout" }) },
      { label: publicCopy('vsJotform'), to: publicPath({ name: "opnform-vs-jotform" }) },
      { label: publicCopy('vsTally'), to: publicPath({ name: "opnform-vs-tally" }) },
      { label: publicCopy('vsYouform'), to: publicPath({ name: "opnform-vs-youform" }) },
      { label: publicCopy('vsHeyform'), to: publicPath({ name: "opnform-vs-heyform" }) },
      { label: publicCopy('vsFormIo'), to: publicPath({ name: "opnform-vs-formio" }) },
      { label: publicCopy('vsFormbricks'), to: publicPath({ name: "opnform-vs-formbricks" }) },
      { label: publicCopy('vs123formbuilder'), to: publicPath({ name: "opnform-vs-123formbuilder" }) },
    ],
  },
  {
    title: publicCopy('developers'),
    links: [
      { label: publicCopy('mcpForAiAgents'), to: publicPath({ name: "mcp" }) },
      { label: publicCopy('openSource'), to: publicPath({ name: "open-source-form-builder" }) },
      { label: publicCopy('selfHostedPlanName'), to: publicPath({ name: "self-hosted-form-builder" }) },
      { label: publicCopy('viewSelfHostingDocs'), href: opnformConfig.links.self_hosting },
      { label: publicCopy('documentation'), href: opnformConfig.links.tech_docs },
      { label: "GitHub", href: opnformConfig.links.github_url },
    ],
  },
  {
    title: publicCopy('updates'),
    links: [
      { label: publicCopy('feedback'), href: "https://feedback.opnform.com/" },
      { label: publicCopy('changelog'), href: "https://feedback.opnform.com/changelog" },
      { label: publicCopy('reportAbuse'), to: publicPath({ name: "report-abuse" }) },
      { label: publicCopy('privacyPolicy'), to: publicPath({ name: "privacy-policy" }) },
      { label: publicCopy('termsConditions'), to: publicPath({ name: "terms-conditions" }) },
    ],
  },
])
</script>
