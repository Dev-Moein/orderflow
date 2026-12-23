<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { getDashboard } from '../services/dashboard'
import { useAuthStore } from '../stores/auth'
import type { DashboardResponse } from '../types/dashboard'
import {
  formatInteger,
  formatJalaliDateString,
  formatToman,
} from '../utils/formatters'
import { ORDER_STATUSES } from '../utils/orderStatus'

const { t } = useI18n()
const authStore = useAuthStore()

const dashboardData = ref<DashboardResponse | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const errorMessage = ref<string | null>(null)

let activeRequestId = 0

const summary = computed(() => dashboardData.value?.summary ?? null)
const chartPoints = computed(() => dashboardData.value?.sales_chart ?? [])
const topProducts = computed(() => dashboardData.value?.top_products ?? [])
const statusBreakdown = computed(() => dashboardData.value?.order_status_breakdown ?? null)
const activeChartDate = ref<string | null>(null)
const activeChartPoint = computed(
  () => chartPoints.value.find((point) => point.date === activeChartDate.value) ?? null,
)

const maxChartSales = computed(() => {
  let max = 0
  for (const point of chartPoints.value) {
    if (point.sales > max) {
      max = point.sales
    }
  }
  return max
})

const hasChartSales = computed(() => maxChartSales.value > 0)

const monthComparison = computed<{
  percentText: string
  isPositive: boolean
  isNeutral: boolean
} | null>(() => {
  if (!summary.value || summary.value.previous_month_sales <= 0) {
    return null
  }

  const diff = summary.value.current_month_sales - summary.value.previous_month_sales
  const rawPercent = Math.round((diff / summary.value.previous_month_sales) * 100)
  const sign = rawPercent > 0 ? '+' : rawPercent < 0 ? '−' : ''

  return {
    percentText: `${sign}${formatInteger(Math.abs(rawPercent))}`,
    isPositive: rawPercent > 0,
    isNeutral: rawPercent === 0,
  }
})

function getBarHeightPercent(sales: number): number {
  if (maxChartSales.value <= 0 || sales <= 0) {
    return 0
  }

  return Math.max(4, Math.round((sales / maxChartSales.value) * 100))
}

function resolveDashboardError(error: unknown): string {
  if (!axios.isAxiosError(error)) {
    return t('errors.generic')
  }

  if (!error.response) {
    return t('errors.network')
  }

  const status = error.response.status
  if (status === 403) {
    return t('dashboard.analytics.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('dashboard.analytics.loadError')
}

let activeAbortController: AbortController | null = null

async function fetchDashboard(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const requestId = ++activeRequestId
  isLoading.value = true
  errorMessage.value = null

  try {
    const response = await getDashboard({ signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    dashboardData.value = response
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    errorMessage.value = resolveDashboardError(error)
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !hasLoaded.value) {
      void fetchDashboard()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  activeRequestId++
  activeAbortController?.abort()
  activeAbortController = null
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-6xl space-y-6">
      <!-- Page Header -->
      <PageHeader
        :title="t('dashboard.welcome', { name: authStore.user?.name ?? '' })"
        :subtitle="t('dashboard.analytics.subtitle')"
      >
        <template #actions>
          <span v-if="isLoading && hasLoaded" class="text-xs text-ink-secondary">
            {{ t('dashboard.analytics.updating') }}
          </span>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoading"
            @click="fetchDashboard"
          >
            {{ t('dashboard.analytics.refresh') }}
          </BaseButton>
        </template>
      </PageHeader>

      <!-- Error Banner (keeps previous data visible if already loaded) -->
      <BaseAlert v-if="errorMessage" variant="error">
        {{ errorMessage }}
        <template #actions>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoading"
            @click="fetchDashboard"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </template>
      </BaseAlert>

      <!-- Initial Loading Skeleton -->
      <section v-if="!hasLoaded" class="space-y-6" aria-busy="true">
        <p class="text-sm text-ink-secondary">
          {{ t('dashboard.analytics.loading') }}
        </p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div
            v-for="card in 4"
            :key="card"
            class="h-28 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"
          ></div>
        </div>
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div class="h-64 rounded-xl border border-line bg-surface-card shadow-sm lg:col-span-2 animate-pulse"></div>
          <div class="h-64 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"></div>
        </div>
      </section>

      <!-- Analytics Content -->
      <template v-else-if="dashboardData && summary">
        <!-- KPI Cards -->
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <!-- Today Sales -->
          <BaseCard padding="md" class="flex flex-col justify-between gap-2">
            <div class="text-xs font-medium text-ink-secondary">
              {{ t('dashboard.analytics.todaySales') }}
            </div>
            <div class="text-xl font-bold text-ink-primary">
              {{ formatToman(summary.today_sales, t('orders.currency')) }}
            </div>
            <div class="text-xs text-ink-muted">
              {{ t('dashboard.analytics.ordersCount', { count: formatInteger(summary.today_orders_count) }) }}
            </div>
          </BaseCard>

          <!-- Current Month Sales -->
          <BaseCard padding="md" class="flex flex-col justify-between gap-2">
            <div class="text-xs font-medium text-ink-secondary">
              {{ t('dashboard.analytics.currentMonthSales') }}
            </div>
            <div class="text-xl font-bold text-primary-600">
              {{ formatToman(summary.current_month_sales, t('orders.currency')) }}
            </div>
            <div class="space-y-1">
              <div class="text-xs text-ink-muted">
                {{ t('dashboard.analytics.ordersCount', { count: formatInteger(summary.current_month_orders_count) }) }}
              </div>
              <div
                v-if="monthComparison"
                class="text-xs font-medium"
                :class="
                  monthComparison.isPositive
                    ? 'text-emerald-700'
                    : monthComparison.isNeutral
                      ? 'text-ink-secondary'
                      : 'text-red-600'
                "
              >
                {{
                  t('dashboard.analytics.previousMonthComparison', {
                    percent: monthComparison.percentText,
                    amount: formatToman(summary.previous_month_sales, t('orders.currency')),
                  })
                }}
              </div>
            </div>
          </BaseCard>

          <!-- Pending Orders -->
          <BaseCard padding="md" class="flex flex-col justify-between gap-2">
            <div class="text-xs font-medium text-ink-secondary">
              {{ t('dashboard.analytics.pendingOrders') }}
            </div>
            <div class="text-xl font-bold text-amber-700">
              {{ formatInteger(summary.pending_orders_count) }}
            </div>
            <div class="text-xs text-ink-muted">
              {{ t('dashboard.analytics.pendingHint') }}
            </div>
          </BaseCard>

          <!-- Delivered & Cancelled -->
          <BaseCard padding="md" class="flex flex-col justify-between gap-2">
            <div class="text-xs font-medium text-ink-secondary">
              {{ t('dashboard.analytics.deliveredAndCancelled') }}
            </div>
            <div class="flex items-baseline gap-2">
              <span class="text-xl font-bold text-emerald-700">
                {{ formatInteger(summary.delivered_orders_count) }}
              </span>
              <span class="text-line-strong" aria-hidden="true">/</span>
              <span class="text-lg font-semibold text-red-600">
                {{ formatInteger(summary.cancelled_orders_count) }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
              <span>
                {{ t('dashboard.analytics.deliveredCount', { count: formatInteger(summary.delivered_orders_count) }) }}
              </span>
              <span>
                {{ t('dashboard.analytics.cancelledCount', { count: formatInteger(summary.cancelled_orders_count) }) }}
              </span>
            </div>
          </BaseCard>
        </section>

        <!-- Sales Chart & Order Status Breakdown -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <!-- 14-Day Sales Bar Chart (Tailwind CSS only) -->
          <BaseCard padding="md" class="space-y-4 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-ink-primary">
                {{ t('dashboard.analytics.salesChartTitle') }}
              </h2>
              <div
                v-if="activeChartPoint"
                class="rounded-lg border border-primary-200 bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700"
              >
                {{
                  t('dashboard.analytics.chartTooltip', {
                    date: formatJalaliDateString(activeChartPoint.date),
                    sales: formatToman(activeChartPoint.sales, t('orders.currency')),
                    count: formatInteger(activeChartPoint.orders_count),
                  })
                }}
              </div>
            </div>

            <p v-if="!hasChartSales" class="text-xs text-ink-secondary">
              {{ t('dashboard.analytics.salesChartEmpty') }}
            </p>

            <div class="overflow-x-auto pb-1">
              <div
                dir="ltr"
                class="min-w-[560px] flex items-end gap-1.5 h-48 pt-4 border-b border-line"
              >
                <button
                  v-for="point in chartPoints"
                  :key="point.date"
                  type="button"
                  class="flex-1 min-w-0 flex flex-col items-center justify-end h-full gap-1.5 rounded-t focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                  :aria-label="
                    t('dashboard.analytics.chartTooltip', {
                      date: formatJalaliDateString(point.date),
                      sales: formatToman(point.sales, t('orders.currency')),
                      count: formatInteger(point.orders_count),
                    })
                  "
                  :title="
                    t('dashboard.analytics.chartTooltip', {
                      date: formatJalaliDateString(point.date),
                      sales: formatToman(point.sales, t('orders.currency')),
                      count: formatInteger(point.orders_count),
                    })
                  "
                  @mouseenter="activeChartDate = point.date"
                  @focus="activeChartDate = point.date"
                  @click="activeChartDate = point.date"
                >
                  <div class="w-full flex-1 flex items-end justify-center px-0.5">
                    <div
                      class="w-full max-w-[24px] rounded-t transition-colors"
                      :class="
                        point.sales > 0
                          ? activeChartDate === point.date
                            ? 'bg-primary-700'
                            : 'bg-primary-600 hover:bg-primary-700'
                          : 'bg-surface-subtle'
                      "
                      :style="{ height: point.sales > 0 ? `${getBarHeightPercent(point.sales)}%` : '3px' }"
                    ></div>
                  </div>
                  <span class="text-[11px] text-ink-secondary whitespace-nowrap" dir="ltr">
                    {{ formatJalaliDateString(point.date, { short: true }) }}
                  </span>
                </button>
              </div>
            </div>

            <ul class="sr-only">
              <li v-for="point in chartPoints" :key="`sr-${point.date}`">
                {{
                  t('dashboard.analytics.chartTooltip', {
                    date: formatJalaliDateString(point.date),
                    sales: formatToman(point.sales, t('orders.currency')),
                    count: formatInteger(point.orders_count),
                  })
                }}
              </li>
            </ul>
          </BaseCard>

          <!-- Order Status Breakdown -->
          <BaseCard padding="md" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-ink-primary">
                {{ t('dashboard.analytics.statusBreakdownTitle') }}
              </h2>
              <RouterLink
                :to="{ name: 'orders' }"
                class="text-xs font-semibold text-primary-600 hover:text-primary-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
              >
                {{ t('dashboard.analytics.viewAllOrders') }}
              </RouterLink>
            </div>

            <ul v-if="statusBreakdown" class="divide-y divide-line">
              <li
                v-for="status in ORDER_STATUSES"
                :key="status"
                class="py-2.5 flex items-center justify-between gap-3 text-sm"
              >
                <OrderStatusBadge :status="status" />
                <span class="font-semibold text-ink-primary">
                  {{ formatInteger(statusBreakdown[status]) }}
                </span>
              </li>
            </ul>
          </BaseCard>
        </div>

        <!-- Top 5 Products -->
        <BaseCard padding="md" class="space-y-4">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('dashboard.analytics.topProductsTitle') }}
          </h2>

          <p v-if="topProducts.length === 0" class="text-sm text-ink-secondary">
            {{ t('dashboard.analytics.topProductsEmpty') }}
          </p>

          <ul v-else class="divide-y divide-line">
            <li
              v-for="(item, index) in topProducts"
              :key="item.product_id ?? `deleted-${index}-${item.product_name}`"
              class="py-3 flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between"
            >
              <div class="flex items-center gap-2.5 min-w-0">
                <span class="text-xs font-semibold text-ink-muted w-5 shrink-0">
                  {{ formatInteger(index + 1) }}.
                </span>

                <RouterLink
                  v-if="item.product_id !== null"
                  :to="{ name: 'products-show', params: { id: item.product_id } }"
                  class="text-sm font-medium text-ink-primary hover:text-primary-600 truncate rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                >
                  {{ item.product_name }}
                </RouterLink>

                <span v-else class="text-sm font-medium text-ink-secondary truncate">
                  {{ item.product_name }}
                  <span class="text-xs text-ink-muted ms-1">
                    ({{ t('dashboard.analytics.deletedProduct') }})
                  </span>
                </span>
              </div>

              <div class="flex items-center gap-4 text-xs sm:text-sm shrink-0">
                <span class="text-ink-secondary">
                  {{ t('dashboard.analytics.unitsSold', { count: formatInteger(item.total_quantity) }) }}
                </span>
                <span class="font-semibold text-primary-600">
                  {{ formatToman(item.total_sales, t('orders.currency')) }}
                </span>
              </div>
            </li>
          </ul>
        </BaseCard>
      </template>

      <!-- Existing Account Summary -->
      <BaseCard padding="md" class="space-y-4">
        <h2 class="text-base font-semibold text-ink-primary">
          {{ t('dashboard.accountSummary') }}
        </h2>

        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-lg border border-line bg-surface-subtle/60 p-4">
            <dt class="text-xs text-ink-secondary mb-1">{{ t('dashboard.userName') }}</dt>
            <dd class="text-sm font-semibold text-ink-primary">
              {{ authStore.user?.name }}
            </dd>
          </div>

          <div class="rounded-lg border border-line bg-surface-subtle/60 p-4">
            <dt class="text-xs text-ink-secondary mb-1">{{ t('dashboard.userEmail') }}</dt>
            <dd class="text-sm font-semibold text-ink-primary truncate text-end">
              <span dir="ltr">{{ authStore.user?.email }}</span>
            </dd>
          </div>

          <div class="rounded-lg border border-line bg-surface-subtle/60 p-4">
            <dt class="text-xs text-ink-secondary mb-1">{{ t('dashboard.shopName') }}</dt>
            <dd class="text-sm font-semibold text-primary-600">
              {{ authStore.user?.shop?.name ?? t('dashboard.noShop') }}
            </dd>
          </div>
        </dl>
      </BaseCard>
    </div>
  </DashboardLayout>
</template>
