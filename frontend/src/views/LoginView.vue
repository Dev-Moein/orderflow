<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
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
      <h1 class="text-xl font-bold text-ink-primary mb-1">{{ t('auth.loginTitle') }}</h1>
      <p class="text-sm text-ink-secondary">{{ t('auth.loginSubtitle') }}</p>
    </div>

    <BaseAlert v-if="generalError" variant="error" class="mb-4">
      {{ generalError }}
    </BaseAlert>

    <form class="space-y-4" novalidate @submit.prevent="handleSubmit">
      <div>
        <label for="login-email" class="block text-sm font-medium text-ink-primary mb-1.5">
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
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
          :class="fieldErrors.email ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.email" id="login-email-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.email }}
        </p>
      </div>

      <div>
        <label for="login-password" class="block text-sm font-medium text-ink-primary mb-1.5">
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
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
          :class="fieldErrors.password ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.password" id="login-password-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.password }}
        </p>
      </div>

      <BaseButton type="submit" :disabled="isSubmitting" class="w-full">
        {{ isSubmitting ? t('auth.loggingIn') : t('auth.loginButton') }}
      </BaseButton>
    </form>

    <p class="mt-6 text-center text-sm text-ink-secondary">
      {{ t('auth.noAccount') }}
      <RouterLink
        :to="{ name: 'register' }"
        class="font-semibold text-primary-600 hover:text-primary-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 ms-1"
      >
        {{ t('auth.goToRegister') }}
      </RouterLink>
    </p>
  </AuthLayout>
</template>
