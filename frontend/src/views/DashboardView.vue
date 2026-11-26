<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { useAuthStore } from '../stores/auth'

const { t } = useI18n()
const authStore = useAuthStore()
</script>

<template>
  <DashboardLayout>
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
</template>
