<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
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
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('dashboard.welcome', { name: authStore.user?.name ?? '' }) }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('dashboard.analytics.subtitle') }}
          </p>
        </div>

        <div class="flex items-center gap-3 self-start sm:self-auto">
          <span v-if="isLoading && hasLoaded" class="text-xs text-charcoal-400">
            {{ t('dashboard.analytics.updating') }}
          </span>
          <button
            type="button"
            :disabled="isLoading"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-3.5 py-2 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 transition-colors"
            @click="fetchDashboard"
          >
            {{ t('dashboard.analytics.refresh') }}
          </button>
        </div>
      </div>

      <!-- Error Banner (keeps previous data visible if already loaded) -->
      <div
        v-if="errorMessage"
        role="alert"
        class="rounded-xl border border-red-500/30 bg-red-500/10 p-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-sm text-red-300">
          {{ errorMessage }}
        </p>
        <button
          type="button"
          :disabled="isLoading"
          class="self-start sm:self-auto rounded-lg border border-red-500/30 bg-red-500/15 px-3.5 py-1.5 text-xs font-medium text-red-200 hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400 disabled:opacity-50 transition-colors"
          @click="fetchDashboard"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Initial Loading Skeleton -->
      <section v-if="!hasLoaded" class="space-y-6" aria-busy="true">
        <p class="text-sm text-charcoal-400">
          {{ t('dashboard.analytics.loading') }}
        </p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div
            v-for="card in 4"
            :key="card"
            class="h-28 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"
          ></div>
        </div>
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div class="h-64 rounded-xl border border-charcoal-800 bg-charcoal-900 lg:col-span-2 animate-pulse"></div>
          <div class="h-64 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"></div>
        </div>
      </section>

      <!-- Analytics Content -->
      <template v-else-if="dashboardData && summary">
        <!-- KPI Cards -->
        <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <!-- Today Sales -->
          <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-2">
            <div class="text-xs font-medium text-charcoal-400">
              {{ t('dashboard.analytics.todaySales') }}
            </div>
            <div class="text-xl font-bold text-white">
              {{ formatToman(summary.today_sales, t('orders.currency')) }}
            </div>
            <div class="text-xs text-charcoal-400">
              {{ t('dashboard.analytics.ordersCount', { count: formatInteger(summary.today_orders_count) }) }}
            </div>
          </div>

          <!-- Current Month Sales -->
          <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-2">
            <div class="text-xs font-medium text-charcoal-400">
              {{ t('dashboard.analytics.currentMonthSales') }}
            </div>
            <div class="text-xl font-bold text-accent-400">
              {{ formatToman(summary.current_month_sales, t('orders.currency')) }}
            </div>
            <div class="text-xs text-charcoal-400">
              {{ t('dashboard.analytics.ordersCount', { count: formatInteger(summary.current_month_orders_count) }) }}
            </div>
            <div
              v-if="monthComparison"
              class="text-[11px] font-medium pt-0.5"
              :class="
                monthComparison.isPositive
                  ? 'text-emerald-400'
                  : monthComparison.isNeutral
                    ? 'text-charcoal-400'
                    : 'text-red-400'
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

          <!-- Pending Orders -->
          <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-2">
            <div class="text-xs font-medium text-charcoal-400">
              {{ t('dashboard.analytics.pendingOrders') }}
            </div>
            <div class="text-xl font-bold text-amber-300">
              {{ formatInteger(summary.pending_orders_count) }}
            </div>
            <div class="text-xs text-charcoal-400">
              {{ t('dashboard.analytics.pendingHint') }}
            </div>
          </div>

          <!-- Delivered & Cancelled -->
          <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-2">
            <div class="text-xs font-medium text-charcoal-400">
              {{ t('dashboard.analytics.deliveredAndCancelled') }}
            </div>
            <div class="flex items-baseline gap-2">
              <span class="text-xl font-bold text-emerald-300">
                {{ formatInteger(summary.delivered_orders_count) }}
              </span>
              <span class="text-charcoal-600">/</span>
              <span class="text-lg font-semibold text-red-300">
                {{ formatInteger(summary.cancelled_orders_count) }}
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-charcoal-400">
              <span>
                {{ t('dashboard.analytics.deliveredCount', { count: formatInteger(summary.delivered_orders_count) }) }}
              </span>
              <span>
                {{ t('dashboard.analytics.cancelledCount', { count: formatInteger(summary.cancelled_orders_count) }) }}
              </span>
            </div>
          </div>
        </section>

        <!-- Sales Chart & Order Status Breakdown -->
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <!-- 14-Day Sales Bar Chart (Tailwind CSS only) -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4 lg:col-span-2">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-white">
                {{ t('dashboard.analytics.salesChartTitle') }}
              </h2>
            </div>

            <p v-if="!hasChartSales" class="text-xs text-charcoal-400">
              {{ t('dashboard.analytics.salesChartEmpty') }}
            </p>

            <div class="overflow-x-auto pb-1" aria-hidden="true">
              <div
                dir="ltr"
                class="min-w-[520px] flex items-end gap-1.5 h-48 pt-4 border-b border-charcoal-800"
              >
                <div
                  v-for="point in chartPoints"
                  :key="point.date"
                  class="flex-1 min-w-0 flex flex-col items-center justify-end h-full gap-1.5"
                  :title="
                    t('dashboard.analytics.chartTooltip', {
                      date: formatJalaliDateString(point.date),
                      sales: formatToman(point.sales, t('orders.currency')),
                      count: formatInteger(point.orders_count),
                    })
                  "
                >
                  <div class="w-full flex-1 flex items-end justify-center px-0.5">
                    <div
                      class="w-full max-w-[22px] rounded-t transition-all"
                      :class="point.sales > 0 ? 'bg-accent-500 hover:bg-accent-400' : 'bg-charcoal-800/50'"
                      :style="{ height: point.sales > 0 ? `${getBarHeightPercent(point.sales)}%` : '2px' }"
                    ></div>
                  </div>
                  <span class="text-[10px] text-charcoal-400 whitespace-nowrap" dir="ltr">
                    {{ formatJalaliDateString(point.date, { short: true }) }}
                  </span>
                </div>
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
          </section>

          <!-- Order Status Breakdown -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-white">
                {{ t('dashboard.analytics.statusBreakdownTitle') }}
              </h2>
              <RouterLink
                :to="{ name: 'orders' }"
                class="text-xs font-medium text-accent-400 hover:text-accent-300"
              >
                {{ t('dashboard.analytics.viewAllOrders') }}
              </RouterLink>
            </div>

            <ul v-if="statusBreakdown" class="divide-y divide-charcoal-800">
              <li
                v-for="status in ORDER_STATUSES"
                :key="status"
                class="py-2.5 flex items-center justify-between gap-3 text-sm"
              >
                <OrderStatusBadge :status="status" />
                <span class="font-semibold text-white">
                  {{ formatInteger(statusBreakdown[status]) }}
                </span>
              </li>
            </ul>
          </section>
        </div>

        <!-- Top 5 Products -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
          <h2 class="text-base font-semibold text-white">
            {{ t('dashboard.analytics.topProductsTitle') }}
          </h2>

          <p v-if="topProducts.length === 0" class="text-sm text-charcoal-400">
            {{ t('dashboard.analytics.topProductsEmpty') }}
          </p>

          <ul v-else class="divide-y divide-charcoal-800">
            <li
              v-for="(item, index) in topProducts"
              :key="item.product_id ?? `deleted-${index}-${item.product_name}`"
              class="py-3 flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between"
            >
              <div class="flex items-center gap-2.5 min-w-0">
                <span class="text-xs font-semibold text-charcoal-500 w-5 shrink-0">
                  {{ formatInteger(index + 1) }}.
                </span>

                <RouterLink
                  v-if="item.product_id !== null"
                  :to="{ name: 'products-show', params: { id: item.product_id } }"
                  class="text-sm font-medium text-white hover:text-accent-400 truncate transition-colors"
                >
                  {{ item.product_name }}
                </RouterLink>

                <span v-else class="text-sm font-medium text-charcoal-300 truncate">
                  {{ item.product_name }}
                  <span class="text-xs text-charcoal-500 ms-1">
                    ({{ t('dashboard.analytics.deletedProduct') }})
                  </span>
                </span>
              </div>

              <div class="flex items-center gap-4 text-xs sm:text-sm shrink-0">
                <span class="text-charcoal-300">
                  {{ t('dashboard.analytics.unitsSold', { count: formatInteger(item.total_quantity) }) }}
                </span>
                <span class="font-semibold text-accent-400">
                  {{ formatToman(item.total_sales, t('orders.currency')) }}
                </span>
              </div>
            </li>
          </ul>
        </section>
      </template>

      <!-- Existing Account Summary -->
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
