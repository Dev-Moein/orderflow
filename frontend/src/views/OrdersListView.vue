<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import PageHeader from '../components/ui/PageHeader.vue'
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
      <PageHeader
        :title="t('orders.list.title')"
        :subtitle="t('orders.list.subtitle')"
      >
        <template #actions>
          <RouterLink
            to="/orders/new"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{ t('orders.list.createButton') }}
          </RouterLink>
        </template>
      </PageHeader>

      <BaseAlert
        v-if="successMessage"
        variant="success"
        dismissible
        :dismiss-label="t('orders.list.dismissNotice')"
        @dismiss="successMessage = null"
      >
        {{ successMessage }}
      </BaseAlert>

      <BaseCard padding="sm" class="space-y-4">
        <div>
          <label for="orders-search" class="sr-only">
            {{ t('orders.list.searchLabel') }}
          </label>
          <input
            id="orders-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('orders.list.searchPlaceholder')"
            class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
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
            class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            :class="
              statusFilter === ''
                ? 'border-primary-200 bg-primary-50 text-primary-700 font-semibold'
                : 'border-line bg-surface-card text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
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
            class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            :class="
              statusFilter === status
                ? 'border-primary-200 bg-primary-50 text-primary-700 font-semibold'
                : 'border-line bg-surface-card text-ink-secondary hover:bg-surface-subtle hover:text-ink-primary'
            "
            :aria-pressed="statusFilter === status"
            @click="selectStatus(status)"
          >
            {{ t(getOrderStatusLabelKey(status)) }}
          </button>
        </div>
      </BaseCard>

      <BaseAlert v-if="errorMessage" variant="error">
        {{ errorMessage }}
        <template #actions>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoading"
            @click="fetchOrders(currentPage)"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </template>
      </BaseAlert>

      <LoadingSkeleton
        v-if="!hasLoaded || (isLoading && orders.length === 0)"
        :rows="5"
        :aria-label="t('orders.list.loading')"
      />

      <EmptyState
        v-else-if="orders.length === 0 && !errorMessage"
        :description="hasActiveFilters ? t('orders.list.emptyFiltered') : t('orders.empty.orders')"
      >
        <template #actions>
          <BaseButton
            v-if="hasActiveFilters"
            variant="secondary"
            @click="clearFilters"
          >
            {{ t('orders.list.clearFilters') }}
          </BaseButton>

          <RouterLink
            v-else
            to="/orders/new"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
          >
            {{ t('orders.list.createButton') }}
          </RouterLink>
        </template>
      </EmptyState>

      <BaseCard
        v-else-if="orders.length > 0"
        padding="none"
        class="overflow-hidden"
        :class="{ 'opacity-60 pointer-events-none': isLoading }"
        :aria-busy="isLoading ? 'true' : undefined"
      >
        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-start border-collapse">
            <thead>
              <tr class="border-b border-line bg-surface-subtle text-xs font-medium text-ink-secondary">
                <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.orderNumber') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.customer') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.status') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.total') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.createdAt') }}</th>
                <th scope="col" class="px-4 py-3 text-end">{{ t('orders.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line text-sm">
              <tr
                v-for="order in orders"
                :key="order.id"
                class="hover:bg-surface-subtle/60 transition-colors"
              >
                <td class="px-4 py-3.5 font-semibold text-ink-primary whitespace-nowrap text-start">
                  <span dir="ltr">{{ order.order_number }}</span>
                </td>
                <td class="px-4 py-3.5 text-ink-secondary">
                  {{ order.customer?.name ?? '—' }}
                </td>
                <td class="px-4 py-3.5">
                  <OrderStatusBadge :status="order.status" />
                </td>
                <td class="px-4 py-3.5 font-medium text-ink-primary whitespace-nowrap">
                  {{ formatToman(order.total, t('orders.currency')) }}
                </td>
                <td class="px-4 py-3.5 text-ink-muted whitespace-nowrap">
                  {{ formatDate(order.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="`/orders/${order.id}`"
                    class="inline-flex items-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                  >
                    {{ t('orders.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <ul class="md:hidden divide-y divide-line">
          <li v-for="order in orders" :key="order.id" class="p-4 space-y-3 text-sm">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="font-semibold text-ink-primary" dir="ltr">
                  {{ order.order_number }}
                </div>
                <div class="text-xs text-ink-secondary mt-0.5 truncate">
                  {{ order.customer?.name ?? '—' }}
                </div>
              </div>
              <OrderStatusBadge :status="order.status" />
            </div>

            <div class="flex items-center justify-between gap-2 text-xs text-ink-muted">
              <span class="font-semibold text-ink-primary text-sm">
                {{ formatToman(order.total, t('orders.currency')) }}
              </span>
              <span>{{ formatDate(order.created_at) }}</span>
            </div>

            <div class="pt-1">
              <RouterLink
                :to="`/orders/${order.id}`"
                class="inline-flex w-full items-center justify-center rounded-lg border border-line-strong bg-surface-card px-3 py-2 text-xs font-medium text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
              >
                {{ t('orders.list.viewAction') }}
              </RouterLink>
            </div>
          </li>
        </ul>

        <div
          v-if="meta"
          class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-t border-line bg-surface-subtle/60 px-4 py-3 text-xs text-ink-secondary"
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
            <span class="text-line-strong" aria-hidden="true">|</span>
            <span>
              {{
                t('orders.pagination.totalItems', {
                  total: formatInteger(meta.total),
                })
              }}
            </span>
          </div>

          <div class="flex items-center gap-2">
            <BaseButton
              variant="secondary"
              size="sm"
              :disabled="!canGoPrevious"
              @click="goToPage(meta.current_page - 1)"
            >
              {{ t('orders.pagination.previous') }}
            </BaseButton>

            <BaseButton
              variant="secondary"
              size="sm"
              :disabled="!canGoNext"
              @click="goToPage(meta.current_page + 1)"
            >
              {{ t('orders.pagination.next') }}
            </BaseButton>
          </div>
        </div>
      </BaseCard>
    </div>
  </DashboardLayout>
</template>
