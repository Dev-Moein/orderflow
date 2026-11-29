<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AuthLayout from '../layouts/AuthLayout.vue'
import { useAuthStore } from '../stores/auth'
import { extractApiErrors, getSafeRedirectPath, isValidEmail } from '../utils/authForm'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const form = reactive({
  email: '',
  password: '',
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

function clearErrors(): void {
  generalError.value = null
  delete fieldErrors.email
  delete fieldErrors.password
}

function validate(): boolean {
  clearErrors()

  if (!form.email.trim()) {
    fieldErrors.email = t('validation.required')
  } else if (!isValidEmail(form.email)) {
    fieldErrors.email = t('validation.email')
  }

  if (!form.password) {
    fieldErrors.password = t('validation.required')
  }

  return !fieldErrors.email && !fieldErrors.password
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || !validate()) {
    return
  }

  isSubmitting.value = true
  clearErrors()

  try {
    await authStore.login({
      email: form.email.trim(),
      password: form.password,
    })

    const target = getSafeRedirectPath(route.query.redirect) ?? '/dashboard'
    await router.replace(target)
  } catch (error) {
    const parsed = extractApiErrors(error, t, ['email', 'password'])
    generalError.value = parsed.general
    Object.assign(fieldErrors, parsed.fields)
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <AuthLayout>
    <div class="mb-6 text-start">
      <h1 class="text-xl font-bold text-white mb-1">{{ t('auth.loginTitle') }}</h1>
      <p class="text-sm text-charcoal-400">{{ t('auth.loginSubtitle') }}</p>
    </div>

    <div
      v-if="generalError"
      role="alert"
      class="mb-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300"
    >
      {{ generalError }}
    </div>

    <form class="space-y-4" novalidate @submit.prevent="handleSubmit">
      <div>
        <label for="login-email" class="block text-sm font-medium text-charcoal-200 mb-1.5">
          {{ t('auth.email') }}
        </label>
        <input
          id="login-email"
          v-model="form.email"
          type="email"
          dir="ltr"
          autocomplete="email"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.email)"
          :aria-describedby="fieldErrors.email ? 'login-email-error' : undefined"
          :placeholder="t('auth.emailPlaceholder')"
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
          :class="fieldErrors.email ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.email" id="login-email-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.email }}
        </p>
      </div>

      <div>
        <label for="login-password" class="block text-sm font-medium text-charcoal-200 mb-1.5">
          {{ t('auth.password') }}
        </label>
        <input
          id="login-password"
          v-model="form.password"
          type="password"
          dir="ltr"
          autocomplete="current-password"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.password)"
          :aria-describedby="fieldErrors.password ? 'login-password-error' : undefined"
          :placeholder="t('auth.passwordPlaceholder')"
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
          :class="fieldErrors.password ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.password" id="login-password-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.password }}
        </p>
      </div>

      <button
        type="submit"
        :disabled="isSubmitting"
        class="w-full rounded-lg bg-accent-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 focus-visible:ring-offset-2 focus-visible:ring-offset-charcoal-900 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
      >
        {{ isSubmitting ? t('auth.loggingIn') : t('auth.loginButton') }}
      </button>
    </form>

    <p class="mt-6 text-center text-sm text-charcoal-400">
      {{ t('auth.noAccount') }}
      <RouterLink
        :to="{ name: 'register' }"
        class="font-medium text-accent-400 hover:text-accent-300 focus-visible:outline-none focus-visible:underline ms-1"
      >
        {{ t('auth.goToRegister') }}
      </RouterLink>
    </p>
  </AuthLayout>
</template>
