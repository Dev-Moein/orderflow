<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const { t } = useI18n()
const router = useRouter()
const authStore = useAuthStore()

const isLoggingOut = ref(false)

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
  <div class="min-h-screen bg-charcoal-950 text-charcoal-100 flex flex-col md:flex-row">
    <aside class="w-full md:w-64 md:shrink-0 border-b md:border-b-0 md:border-e border-charcoal-800 bg-charcoal-900">
      <div class="flex items-center justify-between md:justify-start gap-2.5 px-5 py-4 border-b border-charcoal-800">
        <div class="flex items-center gap-2.5">
          <span class="h-3 w-3 rounded-sm bg-accent-500"></span>
          <span class="text-lg font-bold tracking-tight text-white">{{ t('app.name') }}</span>
        </div>
        <button
          type="button"
          class="md:hidden rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
          :disabled="isLoggingOut"
          @click="handleLogout"
        >
          {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
        </button>
      </div>

      <nav class="p-3" :aria-label="t('dashboard.mainNavigation')">
        <RouterLink
          :to="{ name: 'dashboard' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium bg-accent-500/10 text-accent-400 border border-accent-500/20"
        >
          <span class="h-1.5 w-1.5 rounded-full bg-accent-500"></span>
          <span>{{ t('dashboard.navTitle') }}</span>
        </RouterLink>
      </nav>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="hidden md:flex items-center justify-between border-b border-charcoal-800 bg-charcoal-900/60 px-6 py-3.5">
        <div class="text-sm text-charcoal-300">
          <span v-if="authStore.user?.shop?.name" class="font-medium text-white">
            {{ authStore.user.shop.name }}
          </span>
        </div>

        <div class="flex items-center gap-4">
          <span v-if="authStore.user?.name" class="text-sm text-charcoal-300">
            {{ authStore.user.name }}
          </span>
          <button
            type="button"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-3.5 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 transition-colors"
            :disabled="isLoggingOut"
            @click="handleLogout"
          >
            {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
          </button>
        </div>
      </header>

      <main class="flex-1 p-4 sm:p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
