<template>
  <div class="stage relative isolate flex min-h-112 flex-col items-center justify-center gap-4 rounded-[20px] py-11 max-sm:min-h-0 max-sm:py-8">
    <div class="paper flex w-[82%] rotate-2 flex-col overflow-hidden rounded-2xl bg-white text-base max-sm:w-[88%] max-sm:text-sm" aria-live="polite">
      <img
        :src="`/img/pages/features/${demo.scene}.webp`"
        width="860"
        height="344"
        fetchpriority="high"
        alt=""
        class="aspect-[3.1] h-auto w-full object-cover"
      />
      <div class="flex flex-wrap items-center gap-x-2 gap-y-1 px-5 py-4 max-sm:px-3 max-sm:py-3">
        <FeatureMark :mark="demo.mark || demo.scene" class="h-[22px] w-[26px]" />
        <strong class="font-semibold">{{ demo.brand }}</strong>
        <span>· {{ demo.event }}</span>
      </div>
      <FeatureResult
        v-if="!['domain', 'partial', 'sender', 'change'].includes(demo.variant)"
        :demo="demo"
        :active="active"
        class="mx-5 max-sm:mx-3"
      />
      <div
        v-else
        :class="{ 'order-first': demo.variant === 'domain' }"
        class="flex flex-wrap items-center gap-2.5 border-y border-[#edf1f8] bg-[#f8fbff] px-5 py-3.5 font-medium max-sm:px-3 max-sm:py-3"
      >
        <UIcon :name="demo.icon" class="size-5 shrink-0 text-slate-500" />
        <span v-if="demo.label && demo.variant !== 'domain' && demo.variant !== 'partial'">{{ demo.label }}</span>
        <span class="wrap-anywhere">
          <strong v-if="active" class="rounded-md bg-blue-100 px-1 py-0.5 font-semibold text-blue-600">{{ demo.after }}</strong>
          <span v-else class="text-slate-600">{{ demo.before }}</span><template v-if="demo.variant === 'domain'">{{ demo.detail }}</template>
        </span>
        <span v-if="demo.variant === 'partial' && active" class="ml-auto rounded-lg bg-orange-100 px-2 py-1 text-xs text-amber-800">{{ demo.label }}</span>
      </div>
      <div v-if="demo.variant === 'domain'" class="px-5 pb-4 text-[0.94em] max-sm:px-3">
        {{ demo.label }}
        <div class="mt-1 rounded-lg border border-slate-200 px-3 py-2 text-slate-500">sam@example.com</div>
      </div>
      <div v-else class="min-h-13 px-5 py-4 text-[0.94em] wrap-anywhere max-sm:px-3 max-sm:py-3">
        <span v-if="active || demo.variant === 'sender'">{{ demo.detail }}</span>
        <span v-else class="text-slate-500">{{ demo.fallback }}</span>
      </div>
    </div>
    <button
      type="button"
      role="switch"
      :aria-checked="active"
      class="paper z-1 flex max-w-[86%] cursor-pointer items-center gap-6 rounded-2xl bg-white px-4.5 py-3 text-left text-[15px] font-medium focus-visible:outline-2 focus-visible:outline-blue-600 max-sm:gap-3 max-sm:text-sm"
      @click="active = !active"
    >
      {{ demo.toggle }}
      <span class="w-[38px] shrink-0 rounded-full p-[3px]" :class="active ? 'bg-blue-600' : 'bg-slate-400'">
        <span class="block size-4 rounded-full bg-white motion-safe:transition-transform" :class="{ 'translate-x-4': active }" />
      </span>
    </button>
    <svg aria-hidden="true" class="pointer-events-none absolute right-[4%] bottom-[10%] w-[14%] text-blue-600 max-lg:hidden" viewBox="0 0 84 80" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
      <path d="M5 72C80 80 93 23 54 28S42 75 58 7m-13 9L59 5l7 16" />
    </svg>
  </div>
</template>

<script setup>
defineProps({ demo: { type: Object, required: true } })

const active = ref(true)
</script>

<style scoped>
.stage {
  background: radial-gradient(#bed3fa 0.8px, transparent 1px) 0 0 / 14px 14px, #edf4ff;
}
.stage::before {
  content: "";
  position: absolute;
  inset: 10% 10% 22%;
  z-index: -1;
  background: #fffaf0;
  border: 1px solid #e4dcca;
  transform: rotate(-6deg);
  box-shadow: 0 8px 18px #3f4b6020;
}
.paper {
  border: 1px solid #dfe5ef;
  box-shadow: 0 10px 24px -8px #28436928, 0 2px 4px #28436909;
}
</style>
