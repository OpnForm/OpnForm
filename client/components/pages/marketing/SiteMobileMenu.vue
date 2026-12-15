<template>
  <div ref="menu" class="md:hidden" @keydown.esc="closeMenu" @focusout="onFocusOut">
    <button
      ref="toggle"
      type="button"
      :aria-label="publicCopy('mainMenu')"
      :aria-expanded="open"
      :aria-controls="panelId"
      class="flex size-11 items-center justify-center rounded-xl text-neutral-800 hover:bg-neutral-100"
      @click="open = !open"
    >
      <UIcon :name="open ? 'i-heroicons-x-mark' : 'i-heroicons-bars-3'" class="size-6" />
    </button>
    <div
      v-if="open"
      :id="panelId"
      class="absolute inset-x-0 top-full z-50 max-h-[calc(100dvh-3.5rem)] overflow-auto border-y border-neutral-200 bg-white p-3 shadow-lg"
    >
      <NuxtLink
        v-for="link in links"
        :key="link.name"
        :to="publicPath({ name: link.name })"
        class="flex min-h-12 items-center gap-3 rounded-xl px-3 font-medium text-neutral-800 hover:bg-neutral-50 hover:no-underline"
        active-class="bg-blue-50 text-blue-700"
        @click="open = false"
      >
        <UIcon :name="link.icon" class="size-5 shrink-0 text-blue-600" />
        {{ publicCopy(link.label) }}
      </NuxtLink>
      <UButton
        class="mt-2 min-h-11 w-full justify-center rounded-xl"
        :to="publicPath({ name: 'login' })"
        variant="outline"
        color="neutral"
        :label="publicCopy('login')"
        @click="open = false"
      />
    </div>
  </div>
</template>

<script setup>
const props = defineProps({
  showPricing: Boolean,
  showAiBuilder: Boolean,
})

const { publicCopy, publicPath } = usePublicSite()
const route = useRoute()
const menu = useTemplateRef('menu')
const toggle = useTemplateRef('toggle')
const panelId = useId()
const open = ref(false)

const links = computed(() => [
  { name: 'templates', label: 'templates', icon: 'i-heroicons-squares-2x2' },
  { name: 'features', label: 'features', icon: 'i-heroicons-rectangle-stack' },
  { name: 'integrations', label: 'integrations', icon: 'i-heroicons-puzzle-piece' },
  ...(props.showAiBuilder ? [{ name: 'ai-form-builder', label: 'aiFormBuilder', icon: 'i-heroicons-sparkles' }] : []),
  { name: 'enterprise', label: 'enterprise', icon: 'i-heroicons-building-office' },
  ...(props.showPricing ? [{ name: 'pricing', label: 'pricing', icon: 'i-heroicons-tag' }] : []),
])

onClickOutside(menu, () => { open.value = false })
watch(() => route.path, () => { open.value = false })

function onFocusOut({ currentTarget, relatedTarget }) {
  if (relatedTarget && !currentTarget.contains(relatedTarget)) open.value = false
}

function closeMenu() {
  open.value = false
  toggle.value?.focus()
}
</script>
