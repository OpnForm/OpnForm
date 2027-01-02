<template>
  <div>
    <div class="flex mt-6 mb-10">
      <div class="w-full md:w-2/3 md:mx-auto md:max-w-md px-4">
        <h1 class="my-6 text-balance text-3xl font-semibold tracking-tight">
          {{ publicCopy('resetPassword') }}
        </h1>
        <form
          @submit.prevent="send"
        >
          <UAlert
            v-if="status"
            color="success"
            variant="subtle"
            :description="status"
            icon="i-heroicons-check-circle"
            class="mb-4"
          />

          <!-- Email -->
          <text-input
            name="email"
            :form="form"
            :label="publicCopy('email')"
            :required="true"
          />

          <!-- Submit Button -->
          <UButton
            class="min-h-11 w-full justify-center"
            :loading="form.busy"
            type="submit"
            :label="publicCopy('sendPasswordResetLink')"
          />
        </form>
      </div>
    </div>
    <open-form-footer />
  </div>
</template>

<script>
export default {
  setup() {
    const { publicCopy, publicRequestOptions } = usePublicSite()
    definePageMeta({
      middleware: "guest",
    })
    useOpnSeoMeta({
      title: publicCopy('resetPassword'),
    })
    return { publicCopy, publicRequestOptions }
  },

  data: () => ({
    status: "",
    form: useForm({
      email: "",
    }),
  }),

  methods: {
    async send() {
      const data = await this.form.post("/password/email", this.publicRequestOptions())

      this.status = data.status

      this.form.reset()
    },
  },
}
</script>
