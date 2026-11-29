<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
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

function getStatusBadgeClass(product: Product): string {
  if (product.deleted_at) {
    return 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
  }
  return product.is_active
    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
    : 'border-amber-500/30 bg-amber-500/10 text-amber-300'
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
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('products.list.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('products.list.subtitle') }}
          </p>
        </div>

        <RouterLink
          :to="{ name: 'products-create' }"
          class="inline-flex items-center justify-center rounded-lg bg-accent-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors shrink-0"
        >
          {{ t('products.list.createButton') }}
        </RouterLink>
      </div>

      <!-- Success Banner -->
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
          {{ t('products.list.dismissNotice') }}
        </button>
      </div>

      <!-- Search & Filters -->
      <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-4 space-y-4">
        <div>
          <label for="products-search" class="sr-only">
            {{ t('products.list.searchLabel') }}
          </label>
          <input
            id="products-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('products.list.searchPlaceholder')"
            class="w-full rounded-lg border border-charcoal-700 bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:border-accent-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
            @input="handleSearchInput"
          />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div
            class="flex flex-wrap items-center gap-2"
            role="group"
            :aria-label="t('products.list.filterLabel')"
          >
            <button
              v-for="option in FILTER_OPTIONS"
              :key="option.value"
              type="button"
              class="rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
              :class="
                statusFilter === option.value
                  ? 'border-accent-500/30 bg-accent-500/15 text-accent-400'
                  : 'border-charcoal-700 bg-charcoal-800/70 text-charcoal-300 hover:bg-charcoal-800 hover:text-white'
              "
              :aria-pressed="statusFilter === option.value"
              @click="selectFilter(option.value)"
            >
              {{ t(option.labelKey) }}
            </button>
          </div>

          <span v-if="isLoading && hasLoaded" class="text-xs text-charcoal-400">
            {{ t('products.list.updating') }}
          </span>
        </div>
      </section>

      <!-- Error State -->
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
          @click="fetchProducts(currentPage)"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Initial Loading Skeleton -->
      <section
        v-else-if="!hasLoaded"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('products.list.loading') }}
        </p>
        <div class="space-y-3">
          <div
            v-for="row in 5"
            :key="row"
            class="h-11 rounded-lg bg-charcoal-800/60 animate-pulse"
          ></div>
        </div>
      </section>

      <!-- Empty State -->
      <section
        v-else-if="products.length === 0"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 px-6 py-12 text-center space-y-4"
      >
        <p class="text-sm text-charcoal-300">
          {{ emptyStateMessage }}
        </p>

        <div v-if="hasSearchQuery" class="flex justify-center">
          <button
            type="button"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
            @click="clearSearch"
          >
            {{ t('products.list.clearSearch') }}
          </button>
        </div>

        <div v-else-if="statusFilter !== 'archived' && statusFilter !== 'inactive'" class="flex justify-center">
          <RouterLink
            :to="{ name: 'products-create' }"
            class="rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('products.list.createButton') }}
          </RouterLink>
        </div>
      </section>

      <!-- Product List -->
      <section
        v-else
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 overflow-hidden transition-opacity"
        :class="{ 'opacity-60': isLoading }"
      >
        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-start border-collapse">
            <thead>
              <tr class="border-b border-charcoal-800 bg-charcoal-950/60 text-xs font-medium text-charcoal-400">
                <th class="px-4 py-3 text-start">{{ t('products.fields.name') }}</th>
                <th class="px-4 py-3 text-start">{{ t('products.fields.sku') }}</th>
                <th class="px-4 py-3 text-start">{{ t('products.fields.price') }}</th>
                <th class="px-4 py-3 text-start">{{ t('products.fields.status') }}</th>
                <th class="px-4 py-3 text-start">{{ t('products.fields.createdAt') }}</th>
                <th class="px-4 py-3 text-end">{{ t('products.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-charcoal-800 text-sm">
              <tr
                v-for="product in products"
                :key="product.id"
                class="hover:bg-charcoal-800/40 transition-colors"
              >
                <td class="px-4 py-3.5 font-medium text-white">
                  {{ product.name }}
                </td>
                <td class="px-4 py-3.5 text-charcoal-300 whitespace-nowrap" dir="ltr">
                  {{ product.sku || '—' }}
                </td>
                <td class="px-4 py-3.5 text-accent-400 font-medium whitespace-nowrap">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </td>
                <td class="px-4 py-3.5">
                  <span
                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                    :class="getStatusBadgeClass(product)"
                  >
                    {{ getStatusLabel(product) }}
                  </span>
                </td>
                <td class="px-4 py-3.5 text-charcoal-400 whitespace-nowrap">
                  {{ formatDate(product.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="{ name: 'products-show', params: { id: product.id } }"
                    class="inline-flex items-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
                  >
                    {{ t('products.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <ul class="md:hidden divide-y divide-charcoal-800">
          <li v-for="product in products" :key="product.id" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-sm font-semibold text-white break-words">
                  {{ product.name }}
                </div>
                <div v-if="product.sku" class="text-xs text-charcoal-400 mt-0.5" dir="ltr">
                  {{ product.sku }}
                </div>
              </div>

              <span
                class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium"
                :class="getStatusBadgeClass(product)"
              >
                {{ getStatusLabel(product) }}
              </span>
            </div>

            <div class="flex items-center justify-between pt-1 border-t border-charcoal-800/60 text-xs">
              <div class="flex items-center gap-3">
                <span class="font-semibold text-accent-400">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </span>
                <span class="text-charcoal-400">
                  {{ formatDate(product.created_at) }}
                </span>
              </div>

              <RouterLink
                :to="{ name: 'products-show', params: { id: product.id } }"
                class="inline-flex items-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white"
              >
                {{ t('products.list.viewAction') }}
              </RouterLink>
            </div>
          </li>
        </ul>

        <!-- Pagination Footer -->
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
