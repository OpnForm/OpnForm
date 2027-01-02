<template>
  <div
    aria-hidden="true"
    class="flex items-center justify-center font-normal text-slate-900"
    :class="related ? 'min-h-[242px] rounded-[13px] bg-[#edf4ff] py-3 text-sm' : 'dots min-h-35 rounded-[11px] py-2.5 text-xs'"
  >
    <div
      class="w-[88%] overflow-hidden border border-slate-200 bg-white shadow-[0_10px_24px_-8px_#28436928]"
      :class="related ? 'max-w-75 -rotate-2 rounded-[13px] pb-2 group-even:rotate-2' : 'max-w-66 rounded-[10px]'"
    >
      <div class="flex items-center gap-2 border-b border-slate-100 font-semibold" :class="related ? 'px-3.5 py-2' : 'px-3 py-1.5'">
        <FeatureMark :mark="demo.mark || demo.scene" :class="related ? 'size-[22px]' : 'size-4.5'" />
        {{ demo.brand }}
      </div>
      <template v-if="related && demo.variant === 'partial'">
        <div class="flex items-center justify-between gap-2 px-3.5 py-2">
          <strong>{{ demo.event }}</strong>
          <small class="rounded-md bg-amber-100 px-2 py-1 text-amber-900">{{ demo.label }} · 2/3</small>
        </div>
        <div v-for="line in demo.detail.split(' · ').slice(0, 2)" :key="line" class="flex items-center gap-2 px-3.5 py-2">
          <UIcon name="i-heroicons-check" class="size-4.5 rounded-full bg-emerald-100 p-0.5 text-emerald-700" />
          {{ line }}
        </div>
        <div class="flex items-center gap-2 px-3.5 py-2 text-slate-500">
          <span class="size-4.5 rounded-full border border-dashed border-slate-400" />
          {{ demo.fallback }}
        </div>
      </template>
      <template v-else>
        <div v-if="related && demo.variant === 'sender'" class="flex flex-wrap items-center gap-2 px-3.5 py-2">
          {{ demo.label }}
          <strong class="rounded bg-blue-100 px-1 font-semibold text-blue-600 wrap-anywhere">{{ demo.after }}</strong>
        </div>
        <img :src="`/img/pages/features/${demo.scene}.webp`" loading="lazy" decoding="async" alt="" width="860" height="344" class="w-full object-cover" :class="related ? 'h-16' : 'h-12'" />
        <div v-if="!related" class="flex min-h-9 flex-col justify-center px-3 py-1 font-medium wrap-anywhere">
          <FeatureControl v-if="demo.control" :demo="demo" />
          <div v-else class="flex items-center gap-1.5">
            <UIcon :name="demo.icon" class="size-4 shrink-0 text-blue-600" />
            <span v-if="demo.variant === 'domain'"><strong class="rounded bg-blue-100 px-1 text-blue-700">{{ demo.after }}</strong>{{ demo.detail }}</span>
            <template v-else-if="demo.variant === 'sender'">
              {{ demo.label }}
              <strong class="rounded bg-blue-100 px-1 text-blue-700">{{ demo.after }}</strong>
            </template>
            <template v-else>
              {{ demo.after }}
              <span v-if="demo.variant === 'partial'" class="ml-auto rounded bg-amber-100 px-1.5 text-amber-900">2/3</span>
              <UIcon v-if="demo.variant === 'notification'" name="i-heroicons-check-circle-solid" class="ml-auto size-4 shrink-0 text-emerald-500" />
            </template>
          </div>
        </div>
        <FeatureResult v-else-if="!['domain', 'sender', 'change'].includes(demo.variant)" :demo="demo" class="mx-3.5 mt-2.5 mb-0.5" />
        <template v-else>
          <div class="flex items-center gap-2 px-3.5 pt-2 wrap-anywhere" :class="demo.variant === 'sender' ? 'pb-1' : 'text-slate-500'">
            <UIcon :name="demo.icon" class="size-4.5 shrink-0" />
            <span v-if="demo.variant === 'domain'">{{ demo.before }}{{ demo.detail }}</span>
            <span v-else-if="demo.variant === 'sender'">{{ demo.detail }}</span>
            <span v-else>{{ demo.before }}</span>
          </div>
          <div v-if="demo.variant !== 'sender'" class="flex items-center gap-2 px-3.5 pt-2 pb-1">
            <UIcon name="i-heroicons-arrow-down" class="size-4.5 shrink-0 text-blue-600" />
            <span class="wrap-anywhere">
              <strong class="rounded bg-blue-100 px-1 py-0.5 font-semibold text-blue-600">{{ demo.after }}</strong><template v-if="demo.variant === 'domain'">{{ demo.detail }}</template>
            </span>
          </div>
        </template>
      </template>
    </div>
  </div>
</template>

<script setup>
defineProps({
  demo: { type: Object, required: true },
  related: Boolean,
})
</script>

<style scoped>
.dots {
  background: radial-gradient(#bed3fa 0.8px, transparent 1px) 0 0 / 14px 14px, #edf4ff;
}
</style>
