<template>
  <UButton
    size="lg"
    :color="color"
    :variant="variant"
    :label="label"
    class="min-h-12 max-w-full justify-center rounded-xl px-4 py-2.5 text-center text-base leading-7 font-medium max-sm:w-full"
    :class="{
      'bg-white text-blue-700 hover:bg-blue-50 active:bg-blue-100': inverse,
      'bg-blue-600 text-white hover:bg-blue-700 active:bg-blue-800': !inverse && color === 'primary' && variant === 'solid',
      'bg-white text-neutral-950 hover:bg-neutral-50': color === 'neutral' && variant === 'outline',
    }"
    :ui="{ label: 'whitespace-normal wrap-anywhere' }"
  />
</template>

<script setup>
defineProps({
  label: { type: String, required: true },
  inverse: Boolean,
  color: { type: String, default: 'primary' },
  variant: { type: String, default: 'solid' },
})
</script>
