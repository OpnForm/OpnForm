<template>
  <SiteSection id="white-label" aria-labelledby="white-label-title">
    <div class="grid items-center gap-7 lg:grid-cols-[5fr_6fr] lg:gap-12">
      <div>
        <p class="mb-3 font-medium text-blue-600">{{ publicCopy('selfHostedEnterprise') }}</p>
        <SiteSectionTitle id="white-label-title">
          {{ publicCopy('brandDemoTitle') }}
          <span class="block text-blue-600">{{ publicCopy('brandDemoAccent') }}</span>
        </SiteSectionTitle>
        <p class="mt-4 text-pretty leading-7 text-neutral-600 sm:text-lg">
          {{ publicCopy('brandDemoDescription') }}
        </p>
        <ul class="mt-6 space-y-3 text-pretty font-medium text-neutral-800">
          <li v-for="item in benefits" :key="item.label" class="flex items-start gap-3">
            <UIcon :name="item.icon" aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-blue-600" />
            {{ item.label }}
          </li>
        </ul>
      </div>

      <div class="min-w-0 lg:col-start-2 lg:row-span-2 lg:row-start-1">
        <div class="flex flex-wrap justify-center gap-1 text-xs font-medium min-[370px]:text-sm sm:gap-3" role="group" :aria-label="publicCopy('licenseBrandingDemo')">
          <button
            v-for="item in screens"
            :key="item.id"
            type="button"
            :aria-pressed="screen === item.id"
            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl px-1.5 py-2 wrap-normal transition-colors min-[370px]:px-2 sm:px-4"
            :class="screen === item.id ? 'bg-blue-50 text-blue-700' : 'text-neutral-600 hover:bg-neutral-100'"
            @click="screen = item.id"
          >
            <UIcon :name="item.icon" class="hidden size-4 sm:block" aria-hidden="true" />
            {{ item.label }}
          </button>
        </div>

        <div class="mt-3 rounded-3xl border border-blue-100 bg-[radial-gradient(ellipse_at_bottom,#cadeff,#f3f8ff_85%)] p-3 sm:p-7">
          <div class="mx-auto flex w-fit max-w-full rounded-xl border border-blue-100 bg-white p-1 shadow-sm" role="group" :aria-label="publicCopy('brandingControl')">
            <button
              v-for="option in brands"
              :key="option.name"
              type="button"
              :aria-pressed="brand === option"
              :class="brand === option ? 'bg-blue-600 text-white' : 'text-neutral-600 hover:bg-neutral-50'"
              class="flex min-h-10 cursor-pointer items-center justify-center gap-2 rounded-lg px-3 text-sm font-medium transition-colors sm:px-5"
              @click="brand = option"
            >
              <img :src="option.logo" alt="" width="22" height="22" class="size-5 rounded-md bg-white p-0.5">
              {{ option.name }}
            </button>
          </div>

          <div class="mt-5 flex min-h-80 flex-col overflow-hidden rounded-2xl bg-white text-sm text-neutral-950 shadow-xl shadow-blue-900/10 ring-1 ring-blue-950/5 sm:min-h-86" aria-live="polite">
            <div v-if="screen === 'login'" class="flex flex-1 flex-col">
              <div class="flex items-center justify-between border-b border-neutral-100 px-5 py-3">
                <span class="flex items-center gap-2 font-semibold">
                  <img :src="brand.logo" alt="" width="24" height="24" class="size-6 rounded-md">
                  {{ brand.name }}
                </span>
                <span class="text-xs text-neutral-600">{{ publicCopy('templates') }}</span>
              </div>
              <div class="mx-auto flex w-full max-w-85 flex-1 flex-col justify-center gap-3 p-4">
                <p class="text-xl font-semibold tracking-tight">{{ publicCopy('logInToOpnform').replace('OpnForm', brand.name) }}</p>
                <div v-for="field in fields" :key="field.label">
                  <span class="block text-xs font-medium">{{ field.label }}</span>
                  <span class="mt-1 block rounded-lg border border-neutral-200 px-3 py-1.5 text-neutral-500">{{ field.value }}</span>
                </div>
                <span class="rounded-lg bg-blue-600 px-2 py-2 text-center font-medium text-white">{{ publicCopy('logInToContinue') }}</span>
              </div>
              <p class="pb-3 text-center text-xs text-neutral-500">
                {{ custom ? publicCopy('brandDemoSupport') : publicCopy('brandDemoPowered') }}
              </p>
            </div>

            <div v-else-if="screen === 'dashboard'" class="flex flex-1 flex-col">
              <div class="flex items-center gap-2 border-b border-neutral-200 px-4 py-3 font-medium">
                <img :src="brand.logo" alt="" width="18" height="18" class="rounded">
                {{ publicCopy('myForms') }} · {{ brand.name }}
              </div>
              <div class="grid flex-1 grid-cols-[40%_1fr] text-xs sm:grid-cols-[35%_1fr] sm:text-sm">
                <div class="flex flex-col gap-3 border-r border-neutral-200 bg-neutral-50 p-2 sm:p-4">
                  <strong class="font-semibold">Design Studio</strong>
                  <span class="-mx-1 rounded-md bg-neutral-200/70 px-1 py-1">{{ publicCopy('home') }}</span>
                  <span>{{ publicCopy('templates') }}</span>
                  <div class="mt-auto space-y-2 text-neutral-600">
                    <p v-if="!custom">{{ publicCopy('documentation') }}</p>
                    <p v-if="!custom">{{ publicCopy('brandDemoRoadmap') }}</p>
                    <p v-else>{{ publicCopy('brandDemoSupport') }}</p>
                    <p class="border-t border-neutral-200 pt-2 text-xs font-medium">{{ brand.name }}</p>
                  </div>
                </div>
                <div class="space-y-3 p-3 sm:p-5">
                  <p class="text-base font-semibold">{{ publicCopy('myForms') }}</p>
                  <div v-for="form in forms" :key="form" class="flex items-center gap-2 rounded-xl border border-neutral-200 p-2 sm:p-3">
                    <UIcon class="size-4 shrink-0 text-blue-600" name="i-heroicons-document-text" aria-hidden="true" />
                    {{ form }}
                    <UIcon class="ml-auto hidden size-4 text-neutral-500 sm:block" name="i-heroicons-ellipsis-horizontal" aria-hidden="true" />
                  </div>
                </div>
              </div>
            </div>

            <div v-else class="flex flex-1 flex-col items-center justify-center gap-4 p-5 text-center sm:px-12">
              <img :src="brand.logo" alt="" width="48" height="48" class="size-12 rounded-xl">
              <p class="text-balance text-xl font-semibold tracking-tight">
                {{ publicCopy('brandDemoInvite', { app: brand.name }) }}
              </p>
              <p class="text-neutral-600">{{ publicCopy('brandDemoJoin') }}</p>
              <span class="rounded-lg bg-blue-600 px-4 py-2 font-medium text-white">{{ publicCopy('brandDemoAccept') }}</span>
              <p class="text-xs text-neutral-500">{{ publicCopy('brandDemoTeam', { app: brand.name }) }}</p>
            </div>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 lg:-mt-4 lg:justify-start lg:self-start">
        <SiteButton
          :to="publicPath({ name: 'self-hosted-form-builder-license' })"
          :label="publicCopy('brandDemoCta')"
          trailing-icon="i-heroicons-arrow-right-20-solid"
        />
        <a
          :href="opnformConfig.links.tech_docs + '/deployment/enterprise-features/white-label-branding'"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-blue-700 hover:underline"
        >
          {{ publicCopy('documentation') }}
          <UIcon name="i-heroicons-arrow-up-right" class="size-4" aria-hidden="true" />
        </a>
      </div>
    </div>
  </SiteSection>
</template>

<script setup>
import opnformConfig from '~/opnform.config.js'

const { publicCopy, publicPath } = usePublicSite()
const benefits = [
  { icon: 'i-heroicons-photo', label: publicCopy('brandDemoIdentity') },
  { icon: 'i-heroicons-envelope', label: publicCopy('brandDemoMail') },
  { icon: 'i-heroicons-lifebuoy', label: publicCopy('brandDemoHelp') },
]
const screens = [
  { id: 'login', icon: 'i-heroicons-lock-closed', label: publicCopy('login') },
  { id: 'dashboard', icon: 'i-heroicons-squares-2x2', label: publicCopy('brandDemoDashboard') },
  { id: 'invitation', icon: 'i-heroicons-envelope', label: publicCopy('brandDemoInvitation') },
]
const brands = [
  { name: 'OpnForm', logo: '/img/logo.svg' },
  { name: 'Atelier Forms', logo: '/img/pages/enterprise/atelier.png' },
]
const fields = [
  { label: publicCopy('email'), value: 'alex@studio.example' },
  { label: publicCopy('password'), value: '••••••••' },
]
const forms = [publicCopy('contactForm'), publicCopy('feedback'), publicCopy('chatgptFeedbackTitle')]
const screen = ref('login')
const brand = shallowRef(brands[1])
const custom = computed(() => brand.value === brands[1])
</script>
