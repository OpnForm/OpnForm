<template>
  <h2
    class="text-3xl leading-tight font-semibold tracking-tight text-balance wrap-anywhere sm:text-4xl"
    :class="[inverse ? 'text-white' : 'text-neutral-950', { 'lg:text-5xl lg:leading-14': !compact }]"
  >
    <slot />
  </h2>
</template>

<script setup>
defineProps({
  compact: Boolean,
  inverse: Boolean,
})
</script>
