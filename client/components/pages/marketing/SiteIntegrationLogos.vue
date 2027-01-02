<template>
  <div
    class="grid"
    :class="comparison
      ? 'max-w-md grid-cols-4 gap-3 sm:gap-6'
      : 'max-w-86 grid-cols-5 gap-2 sm:max-w-126 sm:gap-4'"
  >
    <div
      v-for="name in names"
      :key="name"
      :title="name"
      class="grid aspect-square place-items-center rounded-xl sm:rounded-2xl"
      :class="comparison ? 'border border-neutral-200' : 'bg-white/5 ring-1 ring-white/10'"
    >
      <UIcon
        :name="apps[name].icon"
        :class="[apps[name].color, comparison ? 'size-9 sm:size-14' : 'size-5 sm:size-12']"
        aria-hidden="true"
      />
    </div>
  </div>
</template>

<script setup>
const props = defineProps({
  comparison: Boolean,
  expanded: Boolean,
})

const apps = {
  Zendesk: { icon: 'i-simple-icons-zendesk', color: 'text-white' },
  Email: { icon: 'i-heroicons-envelope-20-solid', color: 'text-blue-500' },
  Discord: { icon: 'i-ic-baseline-discord', color: 'text-[#5865F2]' },
  Telegram: { icon: 'i-mdi-telegram', color: 'text-[#27A7E7]' },
  Webhook: { icon: 'i-material-symbols-webhook', color: 'text-[#0061FF]' },
  Zapier: { icon: 'i-simple-icons-zapier', color: 'text-[#FF4A00]' },
  n8n: { icon: 'i-simple-icons-n8n', color: 'text-[#EA4B71]' },
  Activepieces: { icon: 'i-opnform-activepieces', color: 'text-[#6366F1]' },
  'Google Sheets': { icon: 'i-mdi-google-spreadsheet', color: 'text-[#34A853]' },
  Zoom: { icon: 'i-simple-icons-zoom', color: 'text-[#2D8CFF]' },
  Linear: { icon: 'i-simple-icons-linear', color: 'text-[#5E6AD2]' },
  Evernote: { icon: 'i-simple-icons-evernote', color: 'text-[#00A82D]' },
  Notion: { icon: 'i-simple-icons-notion', color: 'text-white' },
  Airtable: { icon: 'i-simple-icons-airtable', color: 'text-[#18BFFF]' },
  Meta: { icon: 'i-simple-icons-meta', color: 'text-[#0668E1]' },
  Slack: { icon: 'i-simple-icons-slack', color: 'text-[#4A154B]' },
}

const names = computed(() => {
  if (props.comparison) return ['Email', 'Slack', 'Discord', 'Webhook', 'Telegram', 'Zapier', 'Google Sheets', 'n8n']
  const featured = ['Zendesk', 'Email', 'Discord', 'Telegram', 'Webhook', 'Zapier', 'n8n', 'Activepieces', 'Google Sheets', 'Zoom']
  return props.expanded ? [...featured, 'Linear', 'Evernote', 'Notion', 'Airtable', 'Meta'] : featured
})
</script>
