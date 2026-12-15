<template>
  <div>
    <div class="flex mt-6">
      <div class="w-full md:w-2/3 md:mx-auto md:max-w-md">
        <img
          alt=""
          src="/img/icons/plant.png"
          class="w-56 mb-5"
        >

        <h1 class="mb-6 font-semibold text-3xl text-neutral-900">
          {{ publicCopy('publicPageNotFound') }} (404)
        </h1>

        <div class="links">
          <UButton
            :to="publicPath({ name: 'index' })"
            class="hover:underline"
          >
            {{ publicCopy('publicBackHome') }}
          </UButton>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { getPublicFallbackRedirect } from "~/lib/public-site-routes"

const { publicPath, publicCopy } = usePublicSite()

definePageMeta({
  middleware: [
    (to) => {
      const target = getPublicFallbackRedirect(to.fullPath)
      if (target) return navigateTo(target, { redirectCode: 301 })
    },
    'root-redirect',
  ]
})

useOpnSeoMeta({
  title: publicCopy('publicPageNotFound'),
})

const event = useRequestEvent()
setResponseStatus(event, 404, 'Page Not Found')
</script>