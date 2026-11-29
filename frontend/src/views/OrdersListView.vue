<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { listOrders } from '../services/orders'
import { useAuthStore } from '../stores/auth'
import type { Order, OrderListQuery, OrderStatus } from '../types/order'
import type { PaginationMeta } from '../types/pagination'
import { formatDate, formatInteger, formatToman } from '../utils/formatters'
import { ORDER_STATUSES, getOrderStatusLabelKey } from '../utils/orderStatus'

const SEARCH_DEBOUNCE_MS = 350

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const orders = ref<Order[]>([])
const meta = ref<PaginationMeta | null>(null)
const searchQuery = ref('')
const statusFilter = ref<OrderStatus | ''>('')
const currentPage = ref(1)
const successMessage = ref<string | null>(null)

const isLoading = ref(false)
const hasLoaded = ref(false)
const errorMessage = ref<string | null>(null)

let searchTimer: number | null = null
let activeRequestId = 0
let lastFetchedSearch = ''
let lastFetchedStatus: OrderStatus | '' = ''

const hasActiveFilters = computed(
  () => searchQuery.value.trim() !== '' || statusFilter.value !== '',
)

const canGoPrevious = computed(
  () => Boolean(meta.value && meta.value.current_page > 1 && !isLoading.value),
)

const canGoNext = computed(
  () =>
    Boolean(
      meta.value &&
        meta.value.current_page < meta.value.last_page &&
        !isLoading.value,
    ),
)

function clearSearchTimer(): void {
  if (searchTimer !== null) {
    window.clearTimeout(searchTimer)
    searchTimer = null
  }
}

function resolveOrdersError(error: unknown): string {
  if (!axios.isAxiosError(error)) {
    return t('errors.generic')
  }

  if (!error.response) {
    return t('errors.network')
  }

  const status = error.response.status
  if (status === 403) {
    return t('orders.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('orders.errors.loadList')
}

let activeAbortController: AbortController | null = null

async function fetchOrders(page = currentPage.value): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const requestId = ++activeRequestId
  const trimmedSearch = searchQuery.value.trim()
  const activeStatus = statusFilter.value

  const query: OrderListQuery = {
    page,
  }

  if (trimmedSearch !== '') {
    query.search = trimmedSearch
  }

  if (activeStatus !== '') {
    query.status = activeStatus
  }

  isLoading.value = true
  errorMessage.value = null

  try {
    const response = await listOrders(query, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    orders.value = response.data
    meta.value = response.meta
    currentPage.value = response.meta.current_page
    lastFetchedSearch = trimmedSearch
    lastFetchedStatus = activeStatus
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    errorMessage.value = resolveOrdersError(error)
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

function handleSearchInput(): void {
  clearSearchTimer()

  searchTimer = window.setTimeout(() => {
    searchTimer = null
    if (searchQuery.value.trim() === lastFetchedSearch && hasLoaded.value) {
      return
    }
    currentPage.value = 1
    void fetchOrders(1)
  }, SEARCH_DEBOUNCE_MS)
}

function selectStatus(status: OrderStatus | ''): void {
  clearSearchTimer()

  if (status === lastFetchedStatus && searchQuery.value.trim() === lastFetchedSearch && hasLoaded.value) {
    return
  }

  statusFilter.value = status
  currentPage.value = 1
  void fetchOrders(1)
}

function clearFilters(): void {
  clearSearchTimer()
  searchQuery.value = ''
  statusFilter.value = ''
  currentPage.value = 1
  void fetchOrders(1)
}

function goToPage(page: number): void {
  if (isLoading.value || !meta.value) {
    return
  }

  if (page < 1 || page > meta.value.last_page || page === meta.value.current_page) {
    return
  }

  currentPage.value = page
  void fetchOrders(page)
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !hasLoaded.value) {
      void fetchOrders(1)
    }
  },
  { immediate: true },
)

watch(
  () => route.query.created,
  (created) => {
    if (created === '1') {
      const orderNumber =
        typeof route.query.order_number === 'string' && route.query.order_number.trim() !== ''
          ? route.query.order_number
          : null

      successMessage.value = orderNumber
        ? t('orders.list.createdSuccess', { orderNumber })
        : t('orders.list.createdSuccessGeneric')

      const nextQuery = { ...route.query }
      delete nextQuery.created
      delete nextQuery.order_number
      void router.replace({ name: 'orders', query: nextQuery })
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  clearSearchTimer()
  activeRequestId++
  activeAbortController?.abort()
  activeAbortController = null
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-6xl space-y-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('orders.list.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('orders.list.subtitle') }}
          </p>
        </div>

        <RouterLink
          to="/orders/new"
          class="inline-flex items-center justify-center rounded-lg bg-accent-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors shrink-0"
        >
          {{ t('orders.list.createButton') }}
        </RouterLink>
      </div>

      <div
        v-if="successMessage"
        role="status"
        class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 flex items-center justify-between gap-3 text-sm text-emerald-300"
      >
        <span>{{ successMessage }}</span>
        <button
          type="button"
          class="rounded-lg border border-emerald-500/30 px-2.5 py-1 text-xs font-medium text-emerald-200 hover:bg-emerald-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
          @click="successMessage = null"
        >
          {{ t('orders.list.dismissNotice') }}
        </button>
      </div>

      <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-4 space-y-4">
        <div>
          <label for="orders-search" class="sr-only">
            {{ t('orders.list.searchLabel') }}
          </label>
          <input
            id="orders-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('orders.list.searchPlaceholder')"
            class="w-full rounded-lg border border-charcoal-700 bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:border-accent-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
            @input="handleSearchInput"
          />
        </div>

        <div
          class="flex flex-wrap items-center gap-2"
          role="group"
          :aria-label="t('orders.list.statusFilterLabel')"
        >
          <button
            type="button"
            class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
            :class="
              statusFilter === ''
                ? 'border-accent-500/30 bg-accent-500/15 text-accent-400'
                : 'border-charcoal-700 bg-charcoal-800/70 text-charcoal-300 hover:bg-charcoal-800 hover:text-white'
            "
            :aria-pressed="statusFilter === ''"
            @click="selectStatus('')"
          >
            {{ t('orders.list.allStatuses') }}
          </button>

          <button
            v-for="status in ORDER_STATUSES"
            :key="status"
            type="button"
            class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
            :class="
              statusFilter === status
                ? 'border-accent-500/30 bg-accent-500/15 text-accent-400'
                : 'border-charcoal-700 bg-charcoal-800/70 text-charcoal-300 hover:bg-charcoal-800 hover:text-white'
            "
            :aria-pressed="statusFilter === status"
            @click="selectStatus(status)"
          >
            {{ t(getOrderStatusLabelKey(status)) }}
          </button>
        </div>
      </section>

      <div
        v-if="errorMessage"
        role="alert"
        class="rounded-xl border border-red-500/30 bg-red-500/10 p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-sm text-red-300">
          {{ errorMessage }}
        </p>
        <button
          type="button"
          class="self-start sm:self-auto rounded-lg border border-red-500/30 bg-red-500/15 px-3.5 py-1.5 text-xs font-medium text-red-200 hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400 transition-colors"
          @click="fetchOrders(currentPage)"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <section
        v-else-if="isLoading || !hasLoaded"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('orders.list.loading') }}
        </p>
        <div class="space-y-3">
          <div
            v-for="row in 5"
            :key="row"
            class="h-11 rounded-lg bg-charcoal-800/60 animate-pulse"
          ></div>
        </div>
      </section>

      <section
        v-else-if="orders.length === 0"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 px-6 py-12 text-center space-y-4"
      >
        <p class="text-sm text-charcoal-300">
          {{ hasActiveFilters ? t('orders.list.emptyFiltered') : t('orders.empty.orders') }}
        </p>

        <div class="flex justify-center">
          <button
            v-if="hasActiveFilters"
            type="button"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
            @click="clearFilters"
          >
            {{ t('orders.list.clearFilters') }}
          </button>

          <RouterLink
            v-else
            to="/orders/new"
            class="rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('orders.list.createButton') }}
          </RouterLink>
        </div>
      </section>

      <section
        v-else
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 overflow-hidden"
      >
        <div class="overflow-x-auto">
          <table class="w-full text-start border-collapse">
            <thead>
              <tr class="border-b border-charcoal-800 bg-charcoal-950/60 text-xs font-medium text-charcoal-400">
                <th class="px-4 py-3 text-start">{{ t('orders.fields.orderNumber') }}</th>
                <th class="px-4 py-3 text-start">{{ t('orders.fields.customer') }}</th>
                <th class="px-4 py-3 text-start">{{ t('orders.fields.status') }}</th>
                <th class="px-4 py-3 text-start">{{ t('orders.fields.total') }}</th>
                <th class="px-4 py-3 text-start">{{ t('orders.fields.createdAt') }}</th>
                <th class="px-4 py-3 text-end">{{ t('orders.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-charcoal-800 text-sm">
              <tr
                v-for="order in orders"
                :key="order.id"
                class="hover:bg-charcoal-800/40 transition-colors"
              >
                <td class="px-4 py-3.5 font-medium text-white whitespace-nowrap" dir="ltr">
                  {{ order.order_number }}
                </td>
                <td class="px-4 py-3.5 text-charcoal-200">
                  {{ order.customer?.name ?? '—' }}
                </td>
                <td class="px-4 py-3.5">
                  <OrderStatusBadge :status="order.status" />
                </td>
                <td class="px-4 py-3.5 text-charcoal-200 whitespace-nowrap">
                  {{ formatToman(order.total, t('orders.currency')) }}
                </td>
                <td class="px-4 py-3.5 text-charcoal-400 whitespace-nowrap">
                  {{ formatDate(order.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="`/orders/${order.id}`"
                    class="inline-flex items-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
                  >
                    {{ t('orders.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div
          v-if="meta"
          class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-t border-charcoal-800 bg-charcoal-950/40 px-4 py-3 text-xs text-charcoal-400"
        >
          <div class="flex items-center gap-3">
            <span>
              {{
                t('orders.pagination.pageOf', {
                  page: formatInteger(meta.current_page),
                  total: formatInteger(meta.last_page),
                })
              }}
            </span>
            <span class="text-charcoal-600">|</span>
            <span>
              {{
                t('orders.pagination.totalItems', {
                  total: formatInteger(meta.total),
                })
              }}
            </span>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              :disabled="!canGoPrevious"
              @click="goToPage(meta.current_page - 1)"
            >
              {{ t('orders.pagination.previous') }}
            </button>

            <button
              type="button"
              class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              :disabled="!canGoNext"
              @click="goToPage(meta.current_page + 1)"
            >
              {{ t('orders.pagination.next') }}
            </button>
          </div>
        </div>
      </section>
    </div>
  </DashboardLayout>
</template>
