<template>
  <transition
    v-if="name === 'slideInUp'"
    enter-active-class="linear duration-300 overflow-hidden"
    enter-from-class="max-h-0"
    enter-to-class="max-h-screen"
    leave-active-class="linear duration-300 overflow-hidden"
    leave-from-class="max-h-screen"
    leave-to-class="max-h-0"
  >
    <slot />
  </transition>
  <transition
    v-else-if="name === 'fade'"
    mode="out-in"
    enter-active-class="transition-opacity duration-300"
    enter-from-class="opacity-0"
    enter-to-class="opacity-100"
    leave-active-class="transition-opacity duration-300"
    leave-from-class="opacity-100"
    leave-to-class="opacity-0"
  >
    <slot />
  </transition>
  <transition
    v-else-if="name === 'fadeHeight'"
    enter-active-class="transition-all duration-400 ease-in-out overflow-hidden"
    enter-from-class="opacity-0 -translate-y-2"
    enter-to-class="opacity-100 translate-y-0"
    leave-active-class="transition-all duration-400 ease-in-out overflow-hidden"
    leave-from-class="opacity-100 translate-y-0"
    leave-to-class="opacity-0 -translate-y-2"
    @before-enter="startClosed"
    @enter="openToContent"
    @after-enter="releaseHeight"
    @before-leave="holdHeight"
    @leave="close"
    @after-leave="releaseHeight"
    @leave-cancelled="releaseHeight"
  >
    <slot />
  </transition>
  <transition
    v-else-if="name === 'fadeHeightDown'"
    enter-active-class="transition-all duration-400 ease-in-out overflow-hidden"
    enter-from-class="opacity-0 translate-y-2"
    enter-to-class="opacity-100 translate-y-0"
    leave-active-class="transition-all duration-400 ease-in-out overflow-hidden"
    leave-from-class="opacity-100 translate-y-0"
    leave-to-class="opacity-0 translate-y-2"
    @before-enter="startClosed"
    @enter="openToContent"
    @after-enter="releaseHeight"
    @before-leave="holdHeight"
    @leave="close"
    @after-leave="releaseHeight"
    @leave-cancelled="releaseHeight"
  >
    <slot />
  </transition>
</template>

<script setup>
defineProps({
  name: {
    type: String,
    default: "slideInUp"
  }
})

// fadeHeight and fadeHeightDown animate the element's own height, measured as they start.
// Animating max-height to max-h-screen tied the speed to the viewport, not the element: the
// visible height grew for a fraction of the time and then jumped, and shrinking waited before
// it started. In an embedded form the viewport is the iframe, which grows with the form.
const startClosed = (el) => {
  el.style.height = '0px'
}
// Reading scrollHeight lays out the 0px height first, so the change to the full height animates.
const openToContent = (el) => {
  el.style.height = `${el.scrollHeight}px`
}
// Read during an enter that is cut short, offsetHeight is the height reached so far.
const holdHeight = (el) => {
  el.style.height = `${el.offsetHeight}px`
}
const close = (el) => {
  el.style.height = '0px'
}
const releaseHeight = (el) => {
  el.style.height = ''
}
</script>
