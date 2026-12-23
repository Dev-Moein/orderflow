<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { listProducts } from '../services/products'
import { useAuthStore } from '../stores/auth'
import type { Product, ProductListQuery } from '../types/product'
import type { PaginationMeta } from '../types/pagination'
import { formatDate, formatInteger, formatToman } from '../utils/formatters'

type ProductFilterMode = 'all' | 'active' | 'inactive' | 'archived'

const SEARCH_DEBOUNCE_MS = 350

const FILTER_OPTIONS: readonly { value: ProductFilterMode; labelKey: string }[] = [
  { value: 'all', labelKey: 'products.list.allTab' },
  { value: 'active', labelKey: 'products.list.activeTab' },
  { value: 'inactive', labelKey: 'products.list.inactiveTab' },
  { value: 'archived', labelKey: 'products.list.archivedTab' },
]

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const products = ref<Product[]>([])
const meta = ref<PaginationMeta | null>(null)
const searchQuery = ref('')
const statusFilter = ref<ProductFilterMode>('all')
const currentPage = ref(1)
const successMessage = ref<string | null>(null)

const isLoading = ref(false)
const hasLoaded = ref(false)
const errorMessage = ref<string | null>(null)

let searchTimer: number | null = null
let activeRequestId = 0
let lastFetchedSearch = ''
let lastFetchedFilter: ProductFilterMode = 'all'

const hasSearchQuery = computed(() => searchQuery.value.trim() !== '')

const emptyStateMessage = computed(() => {
  if (hasSearchQuery.value) {
    return t('products.list.emptySearch')
  }
  switch (statusFilter.value) {
    case 'active':
      return t('products.list.emptyActive')
    case 'inactive':
      return t('products.list.emptyInactive')
    case 'archived':
      return t('products.list.emptyArchived')
    default:
      return t('products.list.emptyAll')
  }
})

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

function getStatusLabel(product: Product): string {
  if (product.deleted_at) {
    return t('products.status.archived')
  }
  return product.is_active
    ? t('products.status.active')
    : t('products.status.inactive')
}

function getStatusVariant(product: Product): 'neutral' | 'success' | 'warning' {
  if (product.deleted_at) {
    return 'neutral'
  }
  return product.is_active ? 'success' : 'warning'
}

function buildFilterQuery(mode: ProductFilterMode): Pick<ProductListQuery, 'archived' | 'is_active'> {
  switch (mode) {
    case 'active':
      return { archived: 0, is_active: 1 }
    case 'inactive':
      return { archived: 0, is_active: 0 }
    case 'archived':
      return { archived: 1 }
    default:
      return { archived: 0 }
  }
}

function resolveProductsError(error: unknown): string {
  if (!axios.isAxiosError(error)) {
    return t('errors.generic')
  }

  if (!error.response) {
    return t('errors.network')
  }

  const status = error.response.status
  if (status === 403) {
    return t('products.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('products.errors.loadList')
}

let activeAbortController: AbortController | null = null

async function fetchProducts(page = currentPage.value): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const requestId = ++activeRequestId
  const trimmedSearch = searchQuery.value.trim()
  const activeFilter = statusFilter.value

  const query: ProductListQuery = {
    page,
    ...buildFilterQuery(activeFilter),
  }

  if (trimmedSearch !== '') {
    query.search = trimmedSearch
  }

  isLoading.value = true
  errorMessage.value = null

  try {
    const response = await listProducts(query, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    products.value = response.data
    meta.value = response.meta
    currentPage.value = response.meta.current_page
    lastFetchedSearch = trimmedSearch
    lastFetchedFilter = activeFilter
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    errorMessage.value = resolveProductsError(error)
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
    if (
      searchQuery.value.trim() === lastFetchedSearch &&
      statusFilter.value === lastFetchedFilter &&
      hasLoaded.value
    ) {
      return
    }
    currentPage.value = 1
    void fetchProducts(1)
  }, SEARCH_DEBOUNCE_MS)
}

function selectFilter(mode: ProductFilterMode): void {
  clearSearchTimer()

  if (
    mode === lastFetchedFilter &&
    searchQuery.value.trim() === lastFetchedSearch &&
    hasLoaded.value
  ) {
    return
  }

  statusFilter.value = mode
  currentPage.value = 1
  void fetchProducts(1)
}

function clearSearch(): void {
  clearSearchTimer()
  searchQuery.value = ''
  currentPage.value = 1
  void fetchProducts(1)
}

function goToPage(page: number): void {
  if (isLoading.value || !meta.value) {
    return
  }

  if (page < 1 || page > meta.value.last_page || page === meta.value.current_page) {
    return
  }

  currentPage.value = page
  void fetchProducts(page)
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !hasLoaded.value) {
      void fetchProducts(1)
    }
  },
  { immediate: true },
)

watch(
  () => route.query.created,
  (created) => {
    if (created === '1') {
      const productName =
        typeof route.query.name === 'string' && route.query.name.trim() !== ''
          ? route.query.name
          : null

      successMessage.value = productName
        ? t('products.list.createdSuccess', { name: productName })
        : t('products.list.createdSuccessGeneric')

      const nextQuery = { ...route.query }
      delete nextQuery.created
      delete nextQuery.name
      void router.replace({ name: 'products', query: nextQuery })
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
      <!-- Header -->
      <PageHeader
        :title="t('products.list.title')"
        :subtitle="t('products.list.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'products-create' }"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{ t('products.list.createButton') }}
          </RouterLink>
        </template>
      </PageHeader>

      <!-- Success Banner -->
      <BaseAlert
        v-if="successMessage"
        variant="success"
        dismissible
        :dismiss-label="t('products.list.dismissNotice')"
        @dismiss="successMessage = null"
      >
        {{ successMessage }}
      </BaseAlert>

      <!-- Search & Filters -->
      <BaseCard padding="sm" class="space-y-4">
        <div>
          <label for="products-search" class="sr-only">
            {{ t('products.list.searchLabel') }}
          </label>
          <input
            id="products-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('products.list.searchPlaceholder')"
            class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
            @input="handleSearchInput"
          />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div
            class="inline-flex flex-wrap items-center gap-1 rounded-lg border border-line bg-surface-subtle p-1"
            role="group"
            :aria-label="t('products.list.filterLabel')"
          >
            <button
              v-for="option in FILTER_OPTIONS"
              :key="option.value"
              type="button"
              class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
              :class="
                statusFilter === option.value
                  ? 'bg-primary-600 text-white shadow-sm'
                  : 'text-ink-secondary hover:text-ink-primary'
              "
              :aria-pressed="statusFilter === option.value"
              @click="selectFilter(option.value)"
            >
              {{ t(option.labelKey) }}
            </button>
          </div>

          <span v-if="isLoading && hasLoaded" class="text-xs text-ink-secondary">
            {{ t('products.list.updating') }}
          </span>
        </div>
      </BaseCard>

      <!-- Error State -->
      <BaseAlert v-if="errorMessage" variant="error">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <span>{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="self-start sm:self-auto"
            @click="fetchProducts(currentPage)"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </div>
      </BaseAlert>

      <!-- Initial Loading Skeleton -->
      <BaseCard v-else-if="!hasLoaded" aria-busy="true">
        <p class="text-sm text-ink-secondary mb-3">
          {{ t('products.list.loading') }}
        </p>
        <LoadingSkeleton :rows="5" />
      </BaseCard>

      <!-- Empty State -->
      <BaseCard v-else-if="products.length === 0">
        <EmptyState :description="emptyStateMessage">
          <template #actions>
            <BaseButton
              v-if="hasSearchQuery"
              variant="secondary"
              @click="clearSearch"
            >
              {{ t('products.list.clearSearch') }}
            </BaseButton>

            <RouterLink
              v-else-if="statusFilter !== 'archived' && statusFilter !== 'inactive'"
              :to="{ name: 'products-create' }"
              class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
            >
              {{ t('products.list.createButton') }}
            </RouterLink>
          </template>
        </EmptyState>
      </BaseCard>

      <!-- Product List -->
      <BaseCard
        v-else
        padding="none"
        class="overflow-hidden transition-opacity"
        :class="{ 'opacity-60': isLoading }"
        :aria-busy="isLoading"
      >
        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-start border-collapse">
            <thead>
              <tr class="border-b border-line bg-surface-subtle text-xs font-medium text-ink-secondary">
                <th scope="col" class="px-4 py-3 text-start">{{ t('products.fields.name') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('products.fields.sku') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('products.fields.price') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('products.fields.status') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('products.fields.createdAt') }}</th>
                <th scope="col" class="px-4 py-3 text-end">{{ t('products.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line text-sm">
              <tr
                v-for="product in products"
                :key="product.id"
                class="hover:bg-surface-subtle/60 transition-colors"
              >
                <td class="px-4 py-3.5 font-medium text-ink-primary">
                  {{ product.name }}
                </td>
                <td class="px-4 py-3.5 text-ink-secondary whitespace-nowrap">
                  <span dir="ltr">{{ product.sku || '—' }}</span>
                </td>
                <td class="px-4 py-3.5 text-primary-700 font-semibold whitespace-nowrap">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </td>
                <td class="px-4 py-3.5">
                  <StatusBadge
                    :label="getStatusLabel(product)"
                    :variant="getStatusVariant(product)"
                  />
                </td>
                <td class="px-4 py-3.5 text-ink-secondary whitespace-nowrap">
                  {{ formatDate(product.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="{ name: 'products-show', params: { id: product.id } }"
                    class="inline-flex items-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                  >
                    {{ t('products.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <ul class="md:hidden divide-y divide-line">
          <li v-for="product in products" :key="product.id" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-sm font-semibold text-ink-primary break-words">
                  {{ product.name }}
                </div>
                <div v-if="product.sku" class="text-xs text-ink-secondary mt-0.5">
                  <span dir="ltr">{{ product.sku }}</span>
                </div>
              </div>

              <StatusBadge
                class="shrink-0"
                :label="getStatusLabel(product)"
                :variant="getStatusVariant(product)"
              />
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-line text-xs">
              <div class="flex items-center gap-3 min-w-0">
                <span class="font-semibold text-primary-700 whitespace-nowrap">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </span>
                <span class="text-ink-secondary whitespace-nowrap">
                  {{ formatDate(product.created_at) }}
                </span>
              </div>

              <RouterLink
                :to="{ name: 'products-show', params: { id: product.id } }"
                class="inline-flex items-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors shrink-0"
              >
                {{ t('products.list.viewAction') }}
              </RouterLink>
            </div>
          </li>
        </ul>

        <!-- Pagination Footer -->
        <div
          v-if="meta"
          class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-t border-line bg-surface-subtle px-4 py-3 text-xs text-ink-secondary"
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
