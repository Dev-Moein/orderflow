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
      <h1 class="text-xl font-bold text-white mb-1">{{ t('auth.registerTitle') }}</h1>
      <p class="text-sm text-charcoal-400">{{ t('auth.registerSubtitle') }}</p>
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
        <label for="register-name" class="block text-sm font-medium text-charcoal-200 mb-1.5">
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
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
          :class="fieldErrors.name ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.name" id="register-name-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.name }}
        </p>
      </div>

      <div>
        <label for="register-email" class="block text-sm font-medium text-charcoal-200 mb-1.5">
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
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
          :class="fieldErrors.email ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.email" id="register-email-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.email }}
        </p>
      </div>

      <div>
        <label for="register-shop-name" class="block text-sm font-medium text-charcoal-200 mb-1.5">
          {{ t('auth.shopName') }}
        </label>
        <input
          id="register-shop-name"
          v-model="form.shop_name"
          type="text"
          :disabled="isSubmitting"
          :aria-invalid="Boolean(fieldErrors.shop_name)"
          :aria-describedby="fieldErrors.shop_name ? 'register-shop-name-error' : 'register-shop-name-hint'"
          :placeholder="t('auth.shopNamePlaceholder')"
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
          :class="fieldErrors.shop_name ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.shop_name" id="register-shop-name-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.shop_name }}
        </p>
        <p v-else id="register-shop-name-hint" class="mt-1.5 text-xs text-charcoal-400">
          {{ t('auth.shopNameHint', { name: form.name.trim() || '...' }) }}
        </p>
      </div>

      <div>
        <label for="register-password" class="block text-sm font-medium text-charcoal-200 mb-1.5">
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
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
          :class="fieldErrors.password ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p v-if="fieldErrors.password" id="register-password-error" class="mt-1.5 text-xs text-red-400">
          {{ fieldErrors.password }}
        </p>
      </div>

      <div>
        <label for="register-password-confirmation" class="block text-sm font-medium text-charcoal-200 mb-1.5">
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
          class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
          :class="fieldErrors.password_confirmation ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
        />
        <p
          v-if="fieldErrors.password_confirmation"
          id="register-password-confirmation-error"
          class="mt-1.5 text-xs text-red-400"
        >
          {{ fieldErrors.password_confirmation }}
        </p>
      </div>

      <button
        type="submit"
        :disabled="isSubmitting"
        class="w-full rounded-lg bg-accent-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 focus-visible:ring-offset-2 focus-visible:ring-offset-charcoal-900 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
      >
        {{ isSubmitting ? t('auth.registering') : t('auth.registerButton') }}
      </button>
    </form>

    <p class="mt-6 text-center text-sm text-charcoal-400">
      {{ t('auth.hasAccount') }}
      <RouterLink
        :to="{ name: 'login' }"
        class="font-medium text-accent-400 hover:text-accent-300 focus-visible:outline-none focus-visible:underline ms-1"
      >
        {{ t('auth.goToLogin') }}
      </RouterLink>
    </p>
  </AuthLayout>
</template>
