<script setup>

const { publicCopy, publicPath } = usePublicSite()

definePageMeta({
  middleware: 'auth'
})

onMounted(() => {
  useAlert().error(publicCopy('billingCheckoutCanceled'))
  navigateTo(publicPath({ name: 'pricing' }))
})
</script>
