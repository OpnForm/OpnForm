<template>
  <div class="px-8 lg:px-12">
    <div
      class="mx-auto w-full max-w-336 rounded-[32px] bg-linear-to-br from-neutral-950 via-neutral-900 to-neutral-950 shadow-2xl overflow-hidden"
    >
      <div
        class="grid grid-cols-1 xl:grid-cols-2 gap-12 md:gap-16 items-center py-8 md:py-10 lg:py-14 xl:py-24 px-5 sm:px-8 md:px-10 lg:px-14 xl:px-35"
      >
        <div class="max-w-124">
          <div
            class="text-blue-400 text-base tracking-[-1.1%] font-medium leading-7"
          >
            {{ publicCopy('integrations') }}
          </div>
          <h3
            class="my-4 wrap-anywhere text-3xl leading-tight sm:text-5xl sm:leading-14 font-semibold text-white tracking-[-1%]"
          >
            {{ publicCopy('connectOpnformToYourWorkflow') }}
          </h3>
          <p
            class="text-base tracking-[-1.1%] font-medium leading-7 text-gray-400"
          >
            {{ publicCopy('sendResponsesInstantlyToYourToolsAutomate') }}
          </p>

          <div class="mt-12">
            <UButton
              :to="publicPath({ name: 'integrations' })"
              :label="publicCopy('exploreAllIntegrations')"
              trailing-icon="i-heroicons-arrow-up-right-20-solid"
              :ui="{ label: 'whitespace-normal wrap-anywhere' }"
              class="max-w-full pl-4 pr-3.5 py-2.5 rounded-[12px] text-base leading-7 tracking-[-1.1%] font-medium"
            />
          </div>
        </div>

        <div class="flex justify-center xl:justify-end">
          <div class="grid w-full max-w-86 grid-cols-5 gap-2 sm:max-w-126 sm:gap-4">
            <div
              v-for="app in integrationApps"
              :key="app.icon"
              class="aspect-square rounded-xl sm:rounded-[24px] bg-white/5 ring-1 ring-white/10 flex items-center justify-center backdrop-blur-sm"
            >
              <UIcon
                :name="app.icon"
                class="size-5 sm:size-12"
                :class="app.iconClass"
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>

const { publicCopy, publicPath } = usePublicSite()

const integrationApps = [
  { icon: "i-simple-icons-zendesk", iconClass: "text-[#ffffff]" },

  { icon: "heroicons:envelope-20-solid", iconClass: "text-[#3B82F6]" },
  { icon: "ic:baseline-discord", iconClass: "text-[#5865F2]" },
  { icon: "mdi:telegram", iconClass: "text-[#27A7E7]" },
  { icon: "material-symbols:webhook", iconClass: "text-[#0061FF]" },
  { icon: "i-simple-icons-zapier", iconClass: "text-[#FF4A00]" },

  { icon: "simple-icons:n8n", iconClass: "text-[#EA4B71]" },
  { icon: "opnform:activepieces", iconClass: "text-[#6366F1]" },
  { icon: "mdi:google-spreadsheet", iconClass: "text-[#34A853]" },
  { icon: "i-simple-icons-zoom", iconClass: "text-[#2D8CFF]" },
  { icon: "i-simple-icons-linear", iconClass: "text-[#5E6AD2]" },

  { icon: "i-simple-icons-evernote", iconClass: "text-[#00A82D]" },
  { icon: "i-simple-icons-notion", iconClass: "text-white" },
  { icon: "i-simple-icons-airtable", iconClass: "text-[#18BFFF]" },
  { icon: "i-simple-icons-meta", iconClass: "text-[#0668E1]" },
]
</script>
