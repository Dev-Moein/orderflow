<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '../stores/auth'

const { t } = useI18n()
const authStore = useAuthStore()

const fallbackRoute = computed(() =>
  authStore.isAuthenticated ? { name: 'dashboard' } : { name: 'login' },
)
const fallbackLabel = computed(() =>
  authStore.isAuthenticated ? t('notFound.backToDashboard') : t('notFound.backToLogin'),
)
</script>

<template>
  <main class="min-h-screen bg-surface-canvas text-ink-primary flex items-center justify-center p-6">
    <section
      class="w-full max-w-md rounded-2xl border border-line bg-surface-card p-8 text-center shadow-sm"
    >
      <p class="text-4xl font-bold text-primary-600 mb-3" dir="ltr">404</p>
      <h1 class="text-xl font-bold text-ink-primary mb-2">
        {{ t('notFound.title') }}
      </h1>
      <p class="text-sm text-ink-secondary mb-6 leading-6">
        {{ t('notFound.description') }}
      </p>
      <RouterLink
        :to="fallbackRoute"
        class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
      >
        {{ fallbackLabel }}
      </RouterLink>
    </section>
  </main>
</template>
