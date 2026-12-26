<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BaseButton from '../components/ui/BaseButton.vue'
import ShopLogo from '../components/ui/ShopLogo.vue'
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
const isShopSettingsActive = computed(
  () => route.path === '/shop' || route.path.startsWith('/shop/'),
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
    class="min-h-screen bg-surface-canvas text-ink-primary flex flex-col md:flex-row"
  >
    <aside class="w-full md:w-64 md:shrink-0 border-b md:border-b-0 md:border-e border-line bg-surface-card">
      <div class="flex items-center justify-between md:justify-start gap-2.5 px-5 py-4 border-b border-line">
        <div class="flex items-center gap-2.5">
          <span
            class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-primary-600 text-white text-xs font-bold"
            aria-hidden="true"
          >
            O
          </span>
          <span class="text-lg font-bold tracking-tight text-ink-primary">{{ t('app.name') }}</span>
        </div>
        <BaseButton
          variant="secondary"
          size="sm"
          class="md:hidden"
          :disabled="isLoggingOut"
          @click="handleLogout"
        >
          {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
        </BaseButton>
      </div>

      <div
        v-if="authStore.user?.shop?.name || authStore.user?.name"
        class="md:hidden flex items-center justify-between gap-2 px-5 py-2 border-b border-line bg-surface-subtle/70 text-xs text-ink-secondary"
      >
        <div v-if="authStore.user?.shop?.name" class="flex items-center gap-2 min-w-0">
          <ShopLogo
            :logo-url="authStore.user.shop.logo_url"
            :shop-name="authStore.user.shop.name"
            size="sm"
          />
          <span class="font-semibold text-ink-primary truncate">
            {{ authStore.user.shop.name }}
          </span>
        </div>
        <span v-if="authStore.user?.name" class="text-ink-muted truncate">
          {{ authStore.user.name }}
        </span>
      </div>

      <nav
        class="p-3 grid grid-cols-2 gap-1.5 md:block md:space-y-1"
        :aria-label="t('dashboard.mainNavigation')"
      >
        <RouterLink
          :to="{ name: 'dashboard' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
          :class="
            isDashboardActive
              ? 'bg-primary-50 text-primary-700 border-primary-200 font-semibold'
              : 'border-transparent font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full shrink-0"
            :class="isDashboardActive ? 'bg-primary-600' : 'bg-ink-muted/60'"
          ></span>
          <span>{{ t('dashboard.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'orders' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
          :class="
            isOrdersActive
              ? 'bg-primary-50 text-primary-700 border-primary-200 font-semibold'
              : 'border-transparent font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full shrink-0"
            :class="isOrdersActive ? 'bg-primary-600' : 'bg-ink-muted/60'"
          ></span>
          <span>{{ t('orders.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'customers' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
          :class="
            isCustomersActive
              ? 'bg-primary-50 text-primary-700 border-primary-200 font-semibold'
              : 'border-transparent font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full shrink-0"
            :class="isCustomersActive ? 'bg-primary-600' : 'bg-ink-muted/60'"
          ></span>
          <span>{{ t('customers.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'products' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
          :class="
            isProductsActive
              ? 'bg-primary-50 text-primary-700 border-primary-200 font-semibold'
              : 'border-transparent font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full shrink-0"
            :class="isProductsActive ? 'bg-primary-600' : 'bg-ink-muted/60'"
          ></span>
          <span>{{ t('products.navTitle') }}</span>
        </RouterLink>

        <RouterLink
          :to="{ name: 'shop-settings' }"
          class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
          :class="
            isShopSettingsActive
              ? 'bg-primary-50 text-primary-700 border-primary-200 font-semibold'
              : 'border-transparent font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
          "
        >
          <span
            class="h-1.5 w-1.5 rounded-full shrink-0"
            :class="isShopSettingsActive ? 'bg-primary-600' : 'bg-ink-muted/60'"
          ></span>
          <span>{{ t('shopSettings.navTitle') }}</span>
        </RouterLink>
      </nav>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="hidden md:flex items-center justify-between border-b border-line bg-surface-card px-6 py-3.5">
        <div class="flex items-center gap-2.5 min-w-0 text-sm text-ink-secondary">
          <template v-if="authStore.user?.shop?.name">
            <ShopLogo
              :logo-url="authStore.user.shop.logo_url"
              :shop-name="authStore.user.shop.name"
              size="sm"
            />
            <span class="font-semibold text-ink-primary truncate">
              {{ authStore.user.shop.name }}
            </span>
          </template>
        </div>

        <div class="flex items-center gap-4">
          <span v-if="authStore.user?.name" class="text-sm text-ink-secondary">
            {{ authStore.user.name }}
          </span>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoggingOut"
            @click="handleLogout"
          >
            {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
          </BaseButton>
        </div>
      </header>

      <main class="flex-1 p-4 sm:p-6">
        <slot />
      </main>
    </div>
  </div>

  <div
    v-else
    class="min-h-screen bg-surface-canvas text-ink-primary flex items-center justify-center px-4 py-8"
  >
    <div class="w-full max-w-md rounded-2xl border border-line bg-surface-card p-6 sm:p-8 shadow-sm text-start">
      <div
        v-if="authStore.isVerifying"
        role="status"
        aria-busy="true"
        class="flex items-center gap-3 text-sm text-ink-secondary"
      >
        <span class="h-2.5 w-2.5 rounded-full bg-primary-600 animate-pulse shrink-0" aria-hidden="true"></span>
        <span>{{ t('dashboard.verifyingSession') }}</span>
      </div>

      <div v-else-if="authStore.sessionError" role="alert" class="space-y-4">
        <h1 class="text-lg font-bold text-ink-primary">
          {{ t('dashboard.sessionVerifyErrorTitle') }}
        </h1>
        <p class="text-sm text-ink-secondary leading-relaxed">
          {{ t('dashboard.sessionVerifyError') }}
        </p>

        <div class="flex flex-wrap items-center gap-3 pt-2">
          <BaseButton
            variant="primary"
            size="sm"
            :disabled="authStore.isVerifying"
            @click="handleRetry"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>

          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoggingOut"
            @click="handleLogout"
          >
            {{ isLoggingOut ? t('auth.loggingOut') : t('auth.logout') }}
          </BaseButton>
        </div>
      </div>
    </div>
  </div>
</template>
