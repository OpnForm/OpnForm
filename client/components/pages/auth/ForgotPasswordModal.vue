<template>
  <!--  Forgot password modal  -->
  <UModal
    v-model:open="isOpen"
    :ui="{ content: 'sm:max-w-lg' }"
    :title="resetStatus ? publicCopy('checkYourEmail') : publicCopy('forgotPassword')"
    :description="resetStatus ? '' : publicCopy('noWorriesWeLlSendYouReset')"
  >
    <template #body>
      <template v-if="resetStatus">
        <div class="text-center">
          {{ resetStatus }}
        </div>
        <div class="w-full mt-4 text-center">
          <UButton
            icon="heroicons:arrow-path"
            variant="outline"
            color="neutral"
            :label="publicCopy('resendEmail')"
            @click="send"
          />
        </div>
      </template>
      <template v-else>
        <form
          @submit.prevent="send"
        >
          <text-input
            :id="emailInputId"
            name="email"
            :form="form"
            :label="publicCopy('email')"
            :placeholder="publicCopy('yourEmailAddress')"
            :required="true"
          />

          <div class="w-full mt-6">
            <UButton
              type="submit"
              block
              :loading="form.busy"
              :label="publicCopy('sendPasswordResetLink')"
            />
          </div>
        </form>
      </template>
    </template>

    <template #footer>
      <UButton
        block
        icon="heroicons:arrow-left"
        variant="link"
        color="neutral"
        @click="close"
        :label="publicCopy('backToLogIn')"
      />
    </template>
  </UModal>
</template>

<script setup>

const { publicCopy, publicRequestOptions } = usePublicSite()

const props = defineProps({
  show: {
    type: Boolean,
    required: true,
  },
})

const emit = defineEmits(['close'])

const resetStatus = ref('')
const emailInputId = useId()
const form = useForm({
  email: "",
})

const isOpen = computed({
  get() {
    return props.show
  },
  set(value) {
    if (!value) {
      close()
    }
  }
})

const send = () => {
  form.post("/password/email", publicRequestOptions()).then(({ status }) => {
    resetStatus.value = status
  }).catch(error => {
    if(error?.data?.email){
      useAlert().error(error.data?.email)
      resetStatus.value = ''
    }
  })
}

const close = () => {
  emit("close")
  resetStatus.value = ''
}
</script>
