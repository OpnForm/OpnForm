<template>
  <div>
    <NuxtLayout>
      <div class="flex mt-6">
        <div class="w-full md:w-2/3 md:mx-auto md:max-w-md">
          <img
            alt=""
            src="/img/icons/plant.png"
            class="w-56 mb-5"
          >

          <h1 class="mb-6 font-semibold text-3xl text-neutral-900">
            {{ errorTitle }} ({{ error?.statusCode || 404 }})
          </h1>

          <div class="links">
            <NuxtLink
              :to="publicPath({ name: 'index' })"
              class="hover:underline text-neutral-700"
            >
              {{ publicCopy('publicBackHome') }}
            </NuxtLink>
          </div>
        </div>
      </div>
    </NuxtLayout>
  </div>
</template>

<script setup>
import { captureException } from '@sentry/core'
import { hasChunkReload } from '~/lib/chunk-error-recovery.js'

const props = defineProps({
  error: { type: Object, default: null }
})
const { publicPath, publicCopy, publicLanguage } = usePublicSite()
const errorTitle = computed(() => publicCopy(props.error?.statusCode === 404 ? 'publicPageNotFound' : 'publicUnexpectedError'))

useHead({ htmlAttrs: { lang: publicLanguage } })
useOpnSeoMeta({ title: errorTitle })

// Check the original cause chain before constructing a new exception for Sentry.
if (props.error?.statusCode === 500 && !hasChunkReload(props.error)) {
  const exception = new Error(props.error?.message ?? props.error?.statusMessage)
  exception.code = props.error?.statusCode
  exception.stack = props.error?.stack
  captureException(exception, {
    message: props.error?.message ?? props.error?.statusMessage,
    type: '500_error',
    user_id: useAuth().user().data.value?.id
  })
}
</script>
