<template>
  <div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-4 sm:gap-12">
    <img
      v-for="logo in logos"
      :key="logo.file"
      :src="'/img/pages/welcome/' + logo.file"
      :width="logo.width"
      :height="logo.height"
      :alt="publicCopy(logo.alt)"
      class="h-auto max-h-7 w-auto max-w-[25%] object-contain sm:max-h-10"
      loading="lazy"
      decoding="async"
    />
  </div>
</template>

<script setup>
const { publicCopy } = usePublicSite()
const logos = [
  { file: 'vanguard-1.png', width: 94, height: 20, alt: 'vanguardLogo' },
  { file: 'logo-berkeley-2.png', width: 100, height: 19, alt: 'ucBerkeleyLogo' },
  { file: 'UN_emblem_blue-2.png', width: 47, height: 40, alt: 'unitedNationsLogo' },
  { file: 'Frame-47.png', width: 90, height: 21, alt: 'americanRedCrossLogo' },
  { file: 'Zomato_Logo-2.png', width: 94, height: 20, alt: 'zomatoLogo' },
]
</script>
