<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const isLoggingOut = ref(false)

const isDashboardActive = computed(() => route.name === 'dashboard')
const isOrdersActive = computed(() => route.path.startsWith('/orders'))
const isCustomersActive = computed(
  () => route.path === '/customers' || route.path.startsWith('/customers/'),
)
const isProductsActive = computed(
  () => route.path === '/products' || route.path.startsWith('/products/'),
)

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
  <div
    v-if="authStore.isAuthenticated"
    class="min-h-screen bg-charcoal-950 text-charcoal-100 flex flex-col md:flex-row"
  >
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

      <div
        v-if="authStore.user?.shop?.name || authStore.user?.name"
        class="md:hidden flex items-center justify-between gap-2 px-5 py-2 border-b border-charcoal-800 bg-charcoal-900/50 text-xs text-charcoal-300"
      >
        <span v-if="authStore.user?.shop?.name" class="font-medium text-white truncate">
          {{ authStore.user.shop.name }}
        </span>
        <span v-if="authStore.user?.name" class="text-charcoal-400 truncate">
          {{ authStore.user.name }}
        </span>
      </div>

      <nav class="p-3 space-y-1" :aria-label="t('dashboard.mainNavigation')">
        <RouterLink
          :to="{ name: 'dashboard' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium border transition-colors"
          :class="
            isDashboardActive
              ? 'bg-accent-500/10 text-accent-400 border-accent-500/20'
              : 'border-transparent text-charcoal-300 hover:bg-charcoal-800/70 hover:text-white'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isDashboardActive ? 'bg-accent-500' : 'bg-charcoal-500'"
          ></span>
          <span>{{ t('dashboard.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'orders' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium border transition-colors"
          :class="
            isOrdersActive
              ? 'bg-accent-500/10 text-accent-400 border-accent-500/20'
              : 'border-transparent text-charcoal-300 hover:bg-charcoal-800/70 hover:text-white'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isOrdersActive ? 'bg-accent-500' : 'bg-charcoal-500'"
          ></span>
          <span>{{ t('orders.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'customers' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium border transition-colors"
          :class="
            isCustomersActive
              ? 'bg-accent-500/10 text-accent-400 border-accent-500/20'
              : 'border-transparent text-charcoal-300 hover:bg-charcoal-800/70 hover:text-white'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isCustomersActive ? 'bg-accent-500' : 'bg-charcoal-500'"
          ></span>
          <span>{{ t('customers.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'products' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium border transition-colors"
          :class="
            isProductsActive
              ? 'bg-accent-500/10 text-accent-400 border-accent-500/20'
              : 'border-transparent text-charcoal-300 hover:bg-charcoal-800/70 hover:text-white'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full"
            :class="isProductsActive ? 'bg-accent-500' : 'bg-charcoal-500'"
          ></span>
          <span>{{ t('products.navTitle') }}</span>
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
