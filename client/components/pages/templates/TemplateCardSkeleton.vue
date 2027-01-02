<template>
  <div aria-hidden="true" class="overflow-hidden rounded-2xl border border-neutral-200 sm:rounded-3xl">
    <USkeleton class="aspect-video w-full rounded-none sm:aspect-[4/3]" />
    <div class="p-4 sm:p-5">
      <USkeleton class="h-6 w-4/5" />
      <USkeleton class="mt-3 h-4 w-full" />
      <USkeleton class="mt-2 h-4 w-3/4" />
      <div class="mt-4 flex gap-2">
        <USkeleton class="h-6 w-16 rounded-full" />
        <USkeleton class="h-6 w-20 rounded-full" />
      </div>
    </div>
  </div>
</template>
