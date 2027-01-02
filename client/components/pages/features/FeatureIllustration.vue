<template>
  <div
    aria-hidden="true"
    class="canvas grid place-items-center rounded-[1.25rem]"
    :class="['bg-[#eaf3ff]', 'bg-[#e1f7f1]', 'bg-[#fff1db]'][index % 3]"
  >
    <div class="w-5/6 overflow-hidden rounded-[1em] bg-white shadow-[0_6px_15px_#1c3e7926]">
      <div class="flex items-center gap-[0.65em] border-b border-slate-100 px-[1.4em] py-[0.85em] text-[1.15em] leading-tight font-semibold">
        <span class="grid size-[1.7em] shrink-0 place-items-center rounded-[0.45em] bg-blue-50 text-blue-600">
          <UIcon :name="panel.icon" class="size-[1.05em]" />
        </span>
        {{ panel.title }}
      </div>
      <div class="flex min-h-[10em] flex-col justify-evenly gap-[0.6em] px-[1.4em] py-[0.8em] leading-tight font-medium wrap-anywhere">
        <template v-if="panel.kind === 'checks' || panel.kind === 'summary'">
          <strong class="text-[1.08em] font-semibold">{{ panel.value }}</strong>
          <div v-for="row in panel.rows" :key="row[0]" class="flex items-center justify-between gap-2 text-[0.9em]">
            <span class="text-slate-600">{{ row[0] }}</span>
            <span v-if="panel.kind === 'summary'" class="rounded-md bg-blue-50 px-[0.55em] py-[0.25em] text-right font-semibold text-blue-700">{{ row[1] }}</span>
            <span v-else class="inline-flex items-center gap-1 rounded-full px-[0.6em] py-[0.35em] font-semibold" :class="row[2] ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700'">
              <UIcon :name="row[2] ? 'i-heroicons-minus' : 'i-heroicons-check'" class="size-[1.1em] shrink-0" />
              {{ row[1] }}
            </span>
          </div>
        </template>
        <template v-else-if="panel.kind === 'fields'">
          <div v-for="row in panel.rows" :key="row[0]">
            <div class="label">{{ row[0] }}</div>
            <div class="field flex items-center justify-between gap-1 py-[0.4em]!">
              {{ row[1] }}
              <UIcon name="i-heroicons-chevron-down" class="size-[1em] shrink-0 text-slate-400" />
            </div>
          </div>
        </template>
        <template v-else-if="panel.kind === 'mapping'">
          <div v-for="row in panel.rows" :key="row[0]" class="grid grid-cols-[1fr_auto_1fr] items-center gap-[0.5em] text-center text-[0.9em]">
            <span class="field bg-slate-50 text-slate-600">{{ row[0] }}</span>
            <UIcon name="i-heroicons-arrow-right" class="size-[1.15em] text-blue-600" />
            <span class="rounded-[0.5em] bg-blue-50 px-[0.35em] py-[0.65em] font-semibold text-blue-700">{{ row[1] }}</span>
          </div>
        </template>
        <template v-else-if="panel.kind === 'table'">
          <div v-for="row in panel.rows" :key="row[0]" class="grid grid-cols-[44%_1fr] items-center gap-1 border-b border-slate-100 pb-[0.6em] last:border-0 last:pb-0">
            <span class="text-[0.9em] text-slate-600">{{ row[0] }}</span>
            <span :class="row[2] ? 'font-semibold text-amber-700' : ''">{{ row[1] }}</span>
          </div>
        </template>
        <template v-else-if="panel.kind === 'toggle' || panel.kind === 'edit'">
          <div v-if="panel.kind === 'edit'" class="field">{{ panel.value }}</div>
          <div class="flex items-center justify-between gap-2 font-semibold" :class="{ 'order-last': panel.kind === 'edit' }">
            {{ panel.label }}
            <div class="cursor relative w-[3em] shrink-0 rounded-full p-[0.18em]" :class="panel.kind === 'edit' ? 'bg-slate-300' : 'bg-blue-600'">
              <div class="size-[1.3em] rounded-full bg-white" :class="{ 'ml-auto': panel.kind !== 'edit' }" />
            </div>
          </div>
          <div class="text-[0.94em] leading-snug text-slate-600">{{ panel.note }}</div>
          <div v-if="panel.kind === 'toggle'" class="flex gap-[0.4em]">
            <span class="h-[0.4em] w-1/3 rounded-full bg-slate-100" />
            <span class="h-[0.4em] w-1/6 rounded-full bg-slate-100" />
          </div>
        </template>
        <template v-else-if="panel.kind === 'mail'">
          <div class="flex items-center gap-[0.6em]">
            <span class="grid size-[2.4em] shrink-0 place-items-center rounded-full bg-blue-50 font-semibold text-blue-600">{{ panel.label[0] }}</span>
            <div>
              <strong class="font-semibold">{{ panel.label }}</strong>
              <div class="text-[0.9em] text-slate-600">{{ panel.value }}</div>
            </div>
          </div>
          <strong class="mt-1 text-[1.04em] font-semibold">{{ panel.note }}</strong>
          <div class="space-y-[0.5em]">
            <div class="h-[0.45em] w-11/12 rounded-full bg-slate-200" />
            <div class="h-[0.45em] w-7/12 rounded-full bg-slate-200" />
          </div>
        </template>
        <template v-else-if="panel.kind === 'settings'">
          <div class="flex gap-[0.6em]">
            <div v-for="row in panel.rows" :key="row[0]" class="grow">
              <div class="label">{{ row[0] }}</div>
              <div class="field">{{ row[1] }}</div>
            </div>
          </div>
          <div>
            <div class="label">{{ panel.label }}</div>
            <div v-if="panel.options" class="flex rounded-[0.45em] bg-slate-100 p-[0.1em] text-center text-slate-600">
              <span v-for="option in panel.options" :key="option" class="flex-1 rounded-[0.45em] py-[0.35em] first:bg-white first:text-blue-600 first:ring-1 first:ring-blue-600">{{ option }}</span>
            </div>
            <div v-else class="field flex items-center gap-2 border-blue-500! font-semibold text-blue-600">
              <UIcon :name="panel.icon" class="size-[1.15em]" />
              {{ panel.value }}
            </div>
          </div>
        </template>
        <template v-else>
          <div>
            <div class="label">{{ panel.label }}</div>
            <div class="flex items-stretch gap-[0.6em]">
              <div class="field grow" :class="{ 'font-mono text-[0.9em]': panel.kind === 'code' }">{{ panel.value }}</div>
              <span v-if="panel.note" class="action cursor relative shrink-0">{{ panel.action }}</span>
            </div>
          </div>
          <div v-if="panel.note" class="flex items-center gap-2 text-slate-600">
            <UIcon :name="panel.icon" class="size-[1.1em]" />
            {{ panel.note }}
          </div>
          <div v-else class="action cursor relative">{{ panel.action }}</div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
defineProps({
  panel: { type: Object, required: true },
  index: { type: Number, required: true },
})
</script>

<style scoped>
.canvas {
  container-type: inline-size;
  background-image: radial-gradient(#8da4bb3b 0.8px, transparent 1px);
  background-size: 13px 13px;
  padding-block: 7.6%;
}
.canvas > div {
  font-size: min(4.05cqw, 18px);
}
.label {
  font-size: 0.9em;
  color: #576782;
  margin-bottom: 0.32em;
}
.field, .action {
  border-radius: 0.5em;
  padding: 0.55em 0.7em;
}
.field {
  border: 1.25px solid #d9e3f0;
}
.action {
  background: #1760ed;
  color: white;
  font-weight: 600;
  text-align: center;
}
.cursor::after {
  content: "";
  position: absolute;
  width: 2em;
  height: 2.45em;
  top: 54%;
  right: 12%;
  transform: translateX(50%) rotate(-12deg);
  background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='-2 -2 38 44'%3E%3Cpath d='M0 0L4 33L12 25L19 39L27 35L20 21L32 20Z' fill='%231760ed' stroke='white' stroke-width='3' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat center / contain;
}
</style>
