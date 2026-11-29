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
  <main class="min-h-screen bg-[#0c0d0f] text-zinc-100 flex items-center justify-center p-6">
    <section
      class="w-full max-w-md rounded-2xl border border-zinc-800 bg-[#14161a] p-8 text-center shadow-lg"
    >
      <p class="text-4xl font-bold text-[#ff600a] mb-3" dir="ltr">404</p>
      <h1 class="text-xl font-bold text-white mb-2">
        {{ t('notFound.title') }}
      </h1>
      <p class="text-sm text-zinc-400 mb-6 leading-6">
        {{ t('notFound.description') }}
      </p>
      <RouterLink
        :to="fallbackRoute"
        class="inline-flex items-center justify-center rounded-xl bg-[#ff600a] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#e55609] transition-colors"
      >
        {{ fallbackLabel }}
      </RouterLink>
    </section>
  </main>
</template>
