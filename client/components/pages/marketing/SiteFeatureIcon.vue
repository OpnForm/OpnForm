<template>
  <span
    aria-hidden="true"
    class="grid shrink-0 place-items-center"
    :class="[
      small ? 'size-8 rounded-full' : 'size-10 rounded-xl sm:size-12 sm:rounded-2xl',
      colors[color] ?? 'bg-white text-blue-600 shadow-sm',
    ]"
  >
    <slot>
      <UIcon :name="icon" :class="small ? 'size-4' : 'size-5 sm:size-6'" />
    </slot>
  </span>
</template>

<script setup>
const colors = {
  amber: 'bg-amber-50 text-amber-700',
  blue: 'bg-blue-50 text-blue-600',
  emerald: 'bg-emerald-50 text-emerald-700',
  fuchsia: 'bg-fuchsia-50 text-fuchsia-600',
  orange: 'bg-orange-50 text-orange-600',
  pink: 'bg-pink-50 text-pink-600',
  red: 'bg-red-50 text-red-600',
  sky: 'bg-sky-50 text-sky-600',
  violet: 'bg-violet-50 text-violet-600',
}

defineProps({
  icon: { type: String, default: '' },
  color: { type: String, default: '' },
  small: Boolean,
})
</script>
