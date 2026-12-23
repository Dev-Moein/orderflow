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
  name: '',
  email: '',
  shop_name: '',
  password: '',
  password_confirmation: '',
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

function clearErrors(): void {
  generalError.value = null
  delete fieldErrors.name
  delete fieldErrors.email
  delete fieldErrors.shop_name
  delete fieldErrors.password
  delete fieldErrors.password_confirmation
}

function validate(): boolean {
  clearErrors()

  if (!form.name.trim()) {
    fieldErrors.name = t('validation.required')
  }

  if (!form.email.trim()) {
    fieldErrors.email = t('validation.required')
  } else if (!isValidEmail(form.email)) {
    fieldErrors.email = t('validation.email')
  }

  if (!form.password) {
    fieldErrors.password = t('validation.required')
  } else if (form.password.length < 8) {
    fieldErrors.password = t('validation.minPassword')
  }

  if (!form.password_confirmation) {
    fieldErrors.password_confirmation = t('validation.required')
  } else if (form.password !== form.password_confirmation) {
    fieldErrors.password_confirmation = t('validation.passwordMismatch')
  }

  return (
    !fieldErrors.name &&
    !fieldErrors.email &&
    !fieldErrors.password &&
    !fieldErrors.password_confirmation
  )
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || !validate()) {
    return
  }

  isSubmitting.value = true
  clearErrors()

  try {
    const trimmedShopName = form.shop_name.trim()

    await authStore.register({
      name: form.name.trim(),
      email: form.email.trim(),
      password: form.password,
      password_confirmation: form.password_confirmation,
      ...(trimmedShopName ? { shop_name: trimmedShopName } : {}),
    })

    const target = getSafeRedirectPath(route.query.redirect) ?? '/dashboard'
    await router.replace(target)
  } catch (error) {
    const parsed = extractApiErrors(error, t, [
      'name',
      'email',
      'shop_name',
      'password',
      'password_confirmation',
    ])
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
      <h1 class="text-xl font-bold text-ink-primary mb-1">{{ t('auth.registerTitle') }}</h1>
      <p class="text-sm text-ink-secondary">{{ t('auth.registerSubtitle') }}</p>
    </div>

    <BaseAlert v-if="generalError" variant="error" class="mb-4">
      {{ generalError }}
    </BaseAlert>

    <form class="space-y-4" novalidate @submit.prevent="handleSubmit">
      <div>
        <label for="register-name" class="block text-sm font-medium text-ink-primary mb-1.5">
          {{ t('auth.name') }}
        </label>
        <input
          id="register-name"
          v-model="form.name"
          type="text"
          autocomplete="name"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.name)"
          :aria-describedby="fieldErrors.name ? 'register-name-error' : undefined"
          :placeholder="t('auth.namePlaceholder')"
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
          :class="fieldErrors.name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.name" id="register-name-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.name }}
        </p>
      </div>

      <div>
        <label for="register-email" class="block text-sm font-medium text-ink-primary mb-1.5">
          {{ t('auth.email') }}
        </label>
        <input
          id="register-email"
          v-model="form.email"
          type="email"
          dir="ltr"
          autocomplete="email"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.email)"
          :aria-describedby="fieldErrors.email ? 'register-email-error' : undefined"
          :placeholder="t('auth.emailPlaceholder')"
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
          :class="fieldErrors.email ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.email" id="register-email-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.email }}
        </p>
      </div>

      <div>
        <label for="register-shop-name" class="block text-sm font-medium text-ink-primary mb-1.5">
          {{ t('auth.shopName') }}
        </label>
        <input
          id="register-shop-name"
          v-model="form.shop_name"
          type="text"
          autocomplete="organization"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.shop_name)"
          :aria-describedby="fieldErrors.shop_name ? 'register-shop-name-error' : 'register-shop-name-hint'"
          :placeholder="t('auth.shopNamePlaceholder')"
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
          :class="fieldErrors.shop_name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.shop_name" id="register-shop-name-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.shop_name }}
        </p>
        <p v-else id="register-shop-name-hint" class="mt-1.5 text-xs text-ink-muted">
          {{ t('auth.shopNameHint', { name: form.name.trim() || '...' }) }}
        </p>
      </div>

      <div>
        <label for="register-password" class="block text-sm font-medium text-ink-primary mb-1.5">
          {{ t('auth.password') }}
        </label>
        <input
          id="register-password"
          v-model="form.password"
          type="password"
          dir="ltr"
          autocomplete="new-password"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.password)"
          :aria-describedby="fieldErrors.password ? 'register-password-error' : undefined"
          :placeholder="t('auth.passwordPlaceholder')"
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
          :class="fieldErrors.password ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p v-if="fieldErrors.password" id="register-password-error" class="mt-1.5 text-xs text-red-600">
          {{ fieldErrors.password }}
        </p>
      </div>

      <div>
        <label for="register-password-confirmation" class="block text-sm font-medium text-ink-primary mb-1.5">
          {{ t('auth.passwordConfirmation') }}
        </label>
        <input
          id="register-password-confirmation"
          v-model="form.password_confirmation"
          type="password"
          dir="ltr"
          autocomplete="new-password"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.password_confirmation)"
          :aria-describedby="fieldErrors.password_confirmation ? 'register-password-confirmation-error' : undefined"
          :placeholder="t('auth.passwordConfirmationPlaceholder')"
          class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
          :class="fieldErrors.password_confirmation ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
        />
        <p
          v-if="fieldErrors.password_confirmation"
          id="register-password-confirmation-error"
          class="mt-1.5 text-xs text-red-600"
        >
          {{ fieldErrors.password_confirmation }}
        </p>
      </div>

      <BaseButton type="submit" :disabled="isSubmitting" class="w-full">
        {{ isSubmitting ? t('auth.registering') : t('auth.registerButton') }}
      </BaseButton>
    </form>

    <p class="mt-6 text-center text-sm text-ink-secondary">
      {{ t('auth.hasAccount') }}
      <RouterLink
        :to="{ name: 'login' }"
        class="font-semibold text-primary-600 hover:text-primary-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 ms-1"
      >
        {{ t('auth.goToLogin') }}
      </RouterLink>
    </p>
  </AuthLayout>
</template>
