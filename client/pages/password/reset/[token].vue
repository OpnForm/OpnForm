<template>
  <div>
    <div class="flex mt-6 mb-10">
      <div class="w-full md:w-2/3 md:mx-auto md:max-w-md px-4">
        <h1 class="my-6 text-balance text-3xl font-semibold tracking-tight">
          {{ publicCopy('resetPassword') }}
        </h1>
        <form
          @submit.prevent="reset"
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

          <!-- Password -->
          <text-input
            native-type="password"
            name="password"
            :form="form"
            :label="publicCopy('password')"
            :required="true"
          />

          <!-- Password Confirmation-->
          <text-input
            native-type="password"
            class="mb-5"
            name="password_confirmation"
            :form="form"
            :label="publicCopy('confirmPassword')"
            :required="true"
          />

          <!-- Submit Button -->
          <UButton
            class="min-h-11 w-full justify-center"
            :loading="form.busy"
            type="submit"
            :label="publicCopy('resetPassword')"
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
      token: "",
      email: "",
      password: "",
      password_confirmation: "",
    }),
  }),

  created() {
    this.form.email = this.$route.query.email
    this.form.token = this.$route.params.token
  },

  methods: {
    async reset() {
      
      const data  = await this.form.post("/password/reset", this.publicRequestOptions())
      this.status = data.status

      this.form.reset()
    },
  },
}
</script>
