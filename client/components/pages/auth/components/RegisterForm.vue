<template>
  <VForm size="md"
    method="POST"
    :form="form"
    @submit.prevent="register"
  >
    <!-- Name -->
    <text-input
      name="name"
      :label="publicCopy('name')"
      :placeholder="publicCopy('yourName')"
      required
    />

    <!-- Email -->
    <text-input
      name="email"
      :label="publicCopy('email')"
      required
      :disabled="disableEmail"
      :placeholder="publicCopy('yourEmailAddress')"
    />

    <select-input
      v-if="!disableEmail && !isSetup"
      name="hear_about_us"
      :options="hearAboutUsOptions"
      :placeholder="publicCopy('selectOption')"
      :label="publicCopy('howDidYouHearAboutUs')"
      required
    />

    <!-- Password -->
    <text-input
      native-type="password"
      :placeholder="publicCopy('enterPassword')"
      name="password"
      :label="publicCopy('password')"
      required
      @focus="isPasswordFocused = true"
      @blur="isPasswordFocused = false"
    />
    <PasswordStrengthIndicator 
      v-show="isPasswordFocused" 
      :password="form.password" 
    />

    <!-- Password Confirmation-->
    <text-input
      native-type="password"
      required
      :placeholder="publicCopy('enterConfirmPassword')"
      name="password_confirmation"
      :label="publicCopy('confirmPassword')"
    />

    <!-- Captcha -->
    <div
      v-if="reCaptchaSiteKey"
      class="my-2 px-2 mx-auto w-max"
    >
      <CaptchaInput
        ref="captcha"
        provider="recaptcha"
        :form="form"
        :language="publicLanguage"
      />
    </div>

    <checkbox-input
      name="agree_terms"
      class="my-2"
      required
      v-if="!useFeatureFlag('self_hosted')"
    >
      <template #label>
        <label for="agree_terms">
          {{ publicCopy('iAgreeWithThe') }}
          <NuxtLink
            :to="publicPath({ name: 'terms-conditions' })"
            target="_blank"
            class="underline"
          >
            {{ publicCopy('termsAndConditions') }}
          </NuxtLink>
          {{ publicCopy('and') }}
          <NuxtLink
            :to="publicPath({ name: 'privacy-policy' })"
            target="_blank"
            class="underline"
          >
            {{ publicCopy('privacyPolicy7ceacd') }}
          </NuxtLink>
          {{ publicCopy('ofTheWebsiteAndIAcceptThem') }}
        </label>
      </template>
    </checkbox-input>

    <!-- Submit Button -->
    <UButton
      class="mt-2 max-sm:min-h-11"
      block
      size="lg"
      :loading="form.busy"
      type="submit"
      :label="publicCopy('createAccount')"
    />

    <template v-if="useFeatureFlag('services.google.auth') && !useFeatureFlag('self_hosted') && !isSetup">
      <p class="text-neutral-500 text-sm text-center my-2">
        {{ publicCopy('or') }}
      </p>
      <UButton
        color="neutral"
        variant="outline"
        size="lg"
        class="space-x-4 flex items-center max-sm:min-h-11"
        block
        :loading="false"
        @click.prevent="signInwithGoogle"
        icon="devicon:google"
        :label="publicCopy('signInWithGoogle')"
      />
    </template>

    <p v-if="!isSetup" class="text-neutral-500 mt-2 text-sm text-center">
      {{ publicCopy('alreadyHaveAnAccount') }}
      <a
        v-if="isQuick"
        href="#"
        class="font-medium ml-1"
        @click.prevent="$emit('openLogin')"
      >{{ publicCopy('logIn') }}</a>
      <NuxtLink
        v-else
        :to="publicPath({ name: 'login' })"
        class="font-semibold ml-1"
      >
        {{ publicCopy('logIn') }}
      </NuxtLink>
    </p>
  </VForm>

  <!-- Google One Tap -->
  <ClientOnly>
    <GoogleOneTap v-if="!isSetup" context="signup" />
  </ClientOnly>
</template>

<script setup>
import GoogleOneTap from "~/components/vendor/GoogleOneTap.vue"
import { WindowMessageTypes } from "~/composables/useWindowMessage"

const { publicCopy, publicLanguage, publicPath, publicRequestOptions } = usePublicSite()
const { withAppName } = useInstanceBranding()

// Props
const props = defineProps({
  isQuick: {
    type: Boolean,
    required: false,
    default: false,
  },
  isSetup: {
    type: Boolean,
    required: false,
    default: false,
  },
})

// Emits
const emit = defineEmits(['openLogin', 'registered'])

// Composables
const { $utm } = useNuxtApp()
const oAuth = useOAuth({ publicCopy, publicRequestOptions })
const runtimeConfig = useRuntimeConfig()
const { register: registerMutationFactory } = useAuth()
const router = useRouter()
const consumeIntendedUrl = useIntendedUrl()
const route = useRoute()

const registerMutation = registerMutationFactory({
  publicCopy,
  requestOptions: publicRequestOptions,
})

// Reactive data
const form = useForm({
  name: "",
  email: "",
  hear_about_us: "",
  password: "",
  password_confirmation: "",
  agree_terms: false,
  appsumo_license: null,
  utm_data: null,
  'g-recaptcha-response': null
})

const disableEmail = ref(false)
const captcha = ref(null)

// Password field focus state
const isPasswordFocused = ref(false)

// Computed
const reCaptchaSiteKey = computed(() => {
  return runtimeConfig.public.reCaptchaSiteKey
})

const hearAboutUsOptions = computed(() => {
  const options = [
    {name: "Facebook", value: "facebook"},
    {name: "Twitter", value: "twitter"},
    {name: "Reddit", value: "reddit"},
    {name: "Github", value: "github"},
    {
      name: publicCopy('referralSearchEngine'),
      value: "search_engine",
    },
    {name: publicCopy('referralAiAssistant'), value: "ai_assistant"},
    {name: publicCopy('referralFriendOrColleague'), value: "friend_colleague"},
    {name: publicCopy('referralArticle'), value: "blog_article"},
  ]
    .map((value) => ({value, sort: Math.random()}))
    .sort((a, b) => a.sort - b.sort)
    .map(({value}) => value)
  options.push({name: publicCopy('referralOther'), value: "other"})
  return options
})

// Lifecycle
onMounted(() => {
  // Use the window message composable
  const windowMessage = useWindowMessage(WindowMessageTypes.LOGIN_COMPLETE)
  
  // Listen for login complete messages
  windowMessage.listen(() => {
    redirect()
  })

  // Set appsumo license
  if (
    route.query.appsumo_license !== undefined &&
    route.query.appsumo_license
  ) {
    form.appsumo_license = route.query.appsumo_license
  }

  if (route.query?.invite_token) {
    if (route.query?.email) {
      form.email = route.query?.email
      form.hear_about_us = 'invite'
      disableEmail.value = true
    }
    form.invite_token = route.query?.invite_token
  }

  // Set default hear_about_us for setup mode
  if (props.isSetup) {
    form.hear_about_us = 'setup'
  }
})

// Methods
const register = () => {
  form.utm_data = {...$utm.value}
  $utm.value = null
  
  form.mutate(registerMutation, {
    data: {
      formData: form.data(),
      source: form.hear_about_us
    }
  }).then(() => {
    if (props.isSetup) {
      // In setup mode, emit registered event instead of showing alert/redirecting
      emit('registered')
    } else {
    useAlert().success({
      title: withAppName(publicCopy('welcomeToOpnform')),
      ...!props.isQuick ? {description: publicCopy('timeToCreateYourFirstForm')} : {}
    })
    redirect()
    }
  }).catch((err) => {
    console.error(err)
    useAlert().error(err.response?._data?.message ?? publicCopy('publicUnexpectedError'))
  }).finally(() => {
    // Reset captcha after submission
    if (import.meta.client && reCaptchaSiteKey.value) {
      captcha.value.reset()
    }
  })
}

const redirect = () => {
  if (props.isQuick) {
    // Use window message instead of event
    const afterLoginMessage = useWindowMessage(WindowMessageTypes.AFTER_LOGIN)
    afterLoginMessage.send(window)
  } else {
    const intendedUrl = consumeIntendedUrl()
    if (intendedUrl) {
      router.push(intendedUrl)
      return
    }

    // If is invite just redirect to home
    if (form.invite_token) {
      useAlert().success(publicCopy('youHaveSuccessfullyAcceptedTheInviteAnd'))
      router.push({name: "home"})
    } else {
      router.push({name: "forms-create"})
    }
  }
}

const showOAuthError = (error) => {
  if (error.response?.status === 422 && error.response?.data?.message) {
    useAlert().error(error.response.data.message)
  } else {
    useAlert().error(publicCopy('signInFailedPleaseTryAgain'))
  }
}

const signInwithGoogle = () => {
  try {
    // guestConnect now always captures and sends utm_data
    const additionalData = {
      ...(form.invite_token ? { invite_token: form.invite_token } : {})
    }
    oAuth.guestConnect('google', true, additionalData)
  } catch (error) {
    showOAuthError(error)
  }
}
</script>
