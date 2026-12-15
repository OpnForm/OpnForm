<template>
  <div>
    <div class="mt-6 flex flex-col">
      <div class="mx-auto w-full max-w-3xl px-4 pb-8 leading-7 wrap-anywhere md:pt-16">
        <h1 class="text-balance text-3xl font-semibold tracking-tight sm:text-5xl">
          {{ publicCopy('privacyPolicy') }}
        </h1>
        <section class="my-8 space-y-4" aria-labelledby="plugin-privacy">
          <h2 id="plugin-privacy" class="text-2xl font-semibold">
            {{ publicCopy('opnformPluginForChatgptAndCodex') }}
          </h2>
          <p>
            {{ publicCopy('whenYouUseTheOpnformPluginOpnform') }}
          </p>
          <ul class="list-disc space-y-2 pl-6">
            <li>
              {{ publicCopy('draftingAndEditingCanInvolveFormTitles') }}
            </li>
            <li>
              {{ publicCopy('afterYouConnectYourAccountThePlugin') }}
            </li>
            <li>
              {{ publicCopy('readingSubmissionsCanReturnResponseIdentifiersStatus') }}
            </li>
          </ul>
          <p>
            {{ publicCopy('opnformRecordsOperationalDetailsSuchAsThe') }}
          </p>
          <p>
            {{ publicCopy('guestDraftsExpireAfterSevenDaysAnd') }}
          </p>
          <i18n-t keypath="publicSite.mcpPrivacyDisconnect" :locale="publicLocale" scope="global" tag="p">
            <template #documentation>
              <a href="https://docs.opnform.com/integrations/mcp" class="underline">{{ publicCopy('opnformMcpDocumentation') }}</a>
            </template>
          </i18n-t>
        </section>
        <NotionPage :block-map="blocks" :loading="loading" />
      </div>
    </div>
    <open-form-footer />
  </div>
</template>

<script setup>


const { publicCopy, publicLocale } = usePublicSite()

definePageMeta({
  middleware: ["self-hosted"]
})
const { blocks, loading } = await usePublicLegalDocument('privacy')

useOpnSeoMeta({
  title: publicCopy('privacyPolicy'),
  description: publicCopy('privacyPolicyDescription'),
})
</script>
