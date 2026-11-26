<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { useAuthStore } from '../stores/auth'

const { t } = useI18n()
const router = useRouter()
const authStore = useAuthStore()

const isLoggingOut = ref(false)

async function handleRetry(): Promise<void> {
  if (authStore.isVerifying) {
    return
  }

  const user = await authStore.fetchUser()

  if (!user && !authStore.token) {
    await router.replace({ name: 'login' })
  }
}

async function handleLogout(): Promise<void> {
  if (isLoggingOut.value) {
    return
  }

  isLoggingOut.value = true
  try {
    await authStore.logout()
    await router.replace({ name: 'login' })
  } finally {
    isLoggingOut.value = false
  }
}
</script>

<template>
  <DashboardLayout v-if="authStore.isAuthenticated">
    <div class="max-w-3xl space-y-6">
      <div>
        <h1 class="text-2xl font-bold text-white">
          {{ t('dashboard.welcome', { name: authStore.user?.name ?? '' }) }}
        </h1>
      </div>

      <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6">
        <h2 class="text-base font-semibold text-white mb-4">
          {{ t('dashboard.accountSummary') }}
        </h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-lg border border-charcoal-800 bg-charcoal-950/60 p-4">
            <dt class="text-xs text-charcoal-400 mb-1">{{ t('dashboard.userName') }}</dt>
            <dd class="text-sm font-medium text-white">
              {{ authStore.user?.name }}
            </dd>
          </div>

          <div class="rounded-lg border border-charcoal-800 bg-charcoal-950/60 p-4">
            <dt class="text-xs text-charcoal-400 mb-1">{{ t('dashboard.userEmail') }}</dt>
            <dd class="text-sm font-medium text-white truncate" dir="ltr">
              {{ authStore.user?.email }}
            </dd>
          </div>

          <div class="rounded-lg border border-charcoal-800 bg-charcoal-950/60 p-4">
            <dt class="text-xs text-charcoal-400 mb-1">{{ t('dashboard.shopName') }}</dt>
            <dd class="text-sm font-medium text-accent-400">
              {{ authStore.user?.shop?.name ?? t('dashboard.noShop') }}
            </dd>
          </div>
        </dl>
      </section>
    </div>
  </DashboardLayout>

  <div
    v-else
    class="min-h-screen bg-charcoal-950 text-charcoal-100 flex items-center justify-center px-4 py-8"
  >
    <div class="w-full max-w-md rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 sm:p-8 shadow-xl text-start">
      <div v-if="authStore.isVerifying" class="text-sm text-charcoal-300">
        {{ t('dashboard.verifyingSession') }}
      </div>

      <div v-else-if="authStore.sessionError" class="space-y-4">
        <h1 class="text-lg font-bold text-white">
          {{ t('dashboard.sessionVerifyErrorTitle') }}
        </h1>
        <p class="text-sm text-charcoal-300 leading-relaxed">
          {{ t('dashboard.sessionVerifyError') }}
        </p>

        <div class="flex flex-wrap items-center gap-3 pt-2">
          <button
            type="button"
            class="rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 disabled:opacity-50 transition-colors"
            :disabled="authStore.isVerifying"
            @click="handleRetry"
          >
            {{ t('dashboard.retry') }}
          </button>

          <button
            type="button"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 transition-colors"
            :disabled="isLoggingOut"
            @click="handleLogout"
          >
            {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
