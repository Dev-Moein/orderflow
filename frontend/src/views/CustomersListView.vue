<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { listCustomers } from '../services/customers'
import { useAuthStore } from '../stores/auth'
import type { Customer, CustomerListQuery } from '../types/customer'
import type { PaginationMeta } from '../types/pagination'
import { formatDate, formatInteger } from '../utils/formatters'

const SEARCH_DEBOUNCE_MS = 350

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const customers = ref<Customer[]>([])
const meta = ref<PaginationMeta | null>(null)
const searchQuery = ref('')
const showArchived = ref(false)
const currentPage = ref(1)
const successMessage = ref<string | null>(null)

const isLoading = ref(false)
const hasLoaded = ref(false)
const errorMessage = ref<string | null>(null)

let searchTimer: number | null = null
let activeRequestId = 0
let lastFetchedSearch = ''
let lastFetchedArchived = false

const hasSearchQuery = computed(() => searchQuery.value.trim() !== '')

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

function resolveCustomersError(error: unknown): string {
  if (!axios.isAxiosError(error)) {
    return t('errors.generic')
  }

  if (!error.response) {
    return t('errors.network')
  }

  const status = error.response.status
  if (status === 403) {
    return t('customers.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('customers.errors.loadList')
}

let activeAbortController: AbortController | null = null

async function fetchCustomers(page = currentPage.value): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const requestId = ++activeRequestId
  const trimmedSearch = searchQuery.value.trim()
  const archivedFlag = showArchived.value

  const query: CustomerListQuery = {
    page,
    archived: archivedFlag ? 1 : 0,
  }

  if (trimmedSearch !== '') {
    query.search = trimmedSearch
  }

  isLoading.value = true
  errorMessage.value = null

  try {
    const response = await listCustomers(query, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    customers.value = response.data
    meta.value = response.meta
    currentPage.value = response.meta.current_page
    lastFetchedSearch = trimmedSearch
    lastFetchedArchived = archivedFlag
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }

    errorMessage.value = resolveCustomersError(error)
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
      showArchived.value === lastFetchedArchived &&
      hasLoaded.value
    ) {
      return
    }
    currentPage.value = 1
    void fetchCustomers(1)
  }, SEARCH_DEBOUNCE_MS)
}

function selectArchivedTab(archived: boolean): void {
  clearSearchTimer()

  if (
    archived === lastFetchedArchived &&
    searchQuery.value.trim() === lastFetchedSearch &&
    hasLoaded.value
  ) {
    return
  }

  showArchived.value = archived
  currentPage.value = 1
  void fetchCustomers(1)
}

function clearSearch(): void {
  clearSearchTimer()
  searchQuery.value = ''
  currentPage.value = 1
  void fetchCustomers(1)
}

function goToPage(page: number): void {
  if (isLoading.value || !meta.value) {
    return
  }

  if (page < 1 || page > meta.value.last_page || page === meta.value.current_page) {
    return
  }

  currentPage.value = page
  void fetchCustomers(page)
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !hasLoaded.value) {
      void fetchCustomers(1)
    }
  },
  { immediate: true },
)

watch(
  () => route.query.created,
  (created) => {
    if (created === '1') {
      const customerName =
        typeof route.query.name === 'string' && route.query.name.trim() !== ''
          ? route.query.name
          : null

      successMessage.value = customerName
        ? t('customers.list.createdSuccess', { name: customerName })
        : t('customers.list.createdSuccessGeneric')

      const nextQuery = { ...route.query }
      delete nextQuery.created
      delete nextQuery.name
      void router.replace({ name: 'customers', query: nextQuery })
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
            {{ t('customers.list.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('customers.list.subtitle') }}
          </p>
        </div>

        <RouterLink
          to="/customers/new"
          class="inline-flex items-center justify-center rounded-lg bg-accent-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors shrink-0"
        >
          {{ t('customers.list.createButton') }}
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
          {{ t('customers.list.dismissNotice') }}
        </button>
      </div>

      <!-- Search & Active/Archived Toggle -->
      <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-4 space-y-4">
        <div>
          <label for="customers-search" class="sr-only">
            {{ t('customers.list.searchLabel') }}
          </label>
          <input
            id="customers-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('customers.list.searchPlaceholder')"
            class="w-full rounded-lg border border-charcoal-700 bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:border-accent-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
            @input="handleSearchInput"
          />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div
            class="inline-flex rounded-lg border border-charcoal-700 bg-charcoal-950 p-1"
            role="group"
            :aria-label="t('customers.list.filterLabel')"
          >
            <button
              type="button"
              class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
              :class="
                !showArchived
                  ? 'bg-accent-600 text-white'
                  : 'text-charcoal-300 hover:text-white'
              "
              :aria-pressed="!showArchived"
              @click="selectArchivedTab(false)"
            >
              {{ t('customers.list.activeTab') }}
            </button>

            <button
              type="button"
              class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
              :class="
                showArchived
                  ? 'bg-accent-600 text-white'
                  : 'text-charcoal-300 hover:text-white'
              "
              :aria-pressed="showArchived"
              @click="selectArchivedTab(true)"
            >
              {{ t('customers.list.archivedTab') }}
            </button>
          </div>

          <span v-if="isLoading && hasLoaded" class="text-xs text-charcoal-400">
            {{ t('customers.list.updating') }}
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
          @click="fetchCustomers(currentPage)"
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
          {{ t('customers.list.loading') }}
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
        v-else-if="customers.length === 0"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 px-6 py-12 text-center space-y-4"
      >
        <p class="text-sm text-charcoal-300">
          {{
            hasSearchQuery
              ? t('customers.list.emptySearch')
              : showArchived
                ? t('customers.list.emptyArchived')
                : t('customers.list.emptyActive')
          }}
        </p>

        <div v-if="hasSearchQuery" class="flex justify-center">
          <button
            type="button"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
            @click="clearSearch"
          >
            {{ t('customers.list.clearSearch') }}
          </button>
        </div>

        <div v-else-if="!showArchived" class="flex justify-center">
          <RouterLink
            to="/customers/new"
            class="rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('customers.list.createButton') }}
          </RouterLink>
        </div>
      </section>

      <!-- Customer List -->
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
                <th class="px-4 py-3 text-start">{{ t('customers.fields.name') }}</th>
                <th class="px-4 py-3 text-start">{{ t('customers.fields.phone') }}</th>
                <th class="px-4 py-3 text-start">{{ t('customers.fields.email') }}</th>
                <th class="px-4 py-3 text-start">{{ t('customers.fields.status') }}</th>
                <th class="px-4 py-3 text-start">{{ t('customers.fields.createdAt') }}</th>
                <th class="px-4 py-3 text-end">{{ t('customers.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-charcoal-800 text-sm">
              <tr
                v-for="customer in customers"
                :key="customer.id"
                class="hover:bg-charcoal-800/40 transition-colors"
              >
                <td class="px-4 py-3.5 font-medium text-white">
                  {{ customer.name }}
                </td>
                <td class="px-4 py-3.5 text-charcoal-200 whitespace-nowrap" dir="ltr">
                  {{ customer.phone }}
                </td>
                <td class="px-4 py-3.5 text-charcoal-400" dir="ltr">
                  {{ customer.email || '—' }}
                </td>
                <td class="px-4 py-3.5">
                  <span
                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                    :class="
                      customer.deleted_at
                        ? 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
                        : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                    "
                  >
                    {{ customer.deleted_at ? t('customers.status.archived') : t('customers.status.active') }}
                  </span>
                </td>
                <td class="px-4 py-3.5 text-charcoal-400 whitespace-nowrap">
                  {{ formatDate(customer.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="`/customers/${customer.id}`"
                    class="inline-flex items-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1.5 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
                  >
                    {{ t('customers.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <ul class="md:hidden divide-y divide-charcoal-800">
          <li v-for="customer in customers" :key="customer.id" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-sm font-semibold text-white truncate">
                  {{ customer.name }}
                </div>
                <div class="text-xs text-accent-400 mt-0.5" dir="ltr">
                  {{ customer.phone }}
                </div>
              </div>

              <span
                class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium"
                :class="
                  customer.deleted_at
                    ? 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
                    : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                "
              >
                {{ customer.deleted_at ? t('customers.status.archived') : t('customers.status.active') }}
              </span>
            </div>

            <div v-if="customer.email" class="text-xs text-charcoal-400 truncate" dir="ltr">
              {{ customer.email }}
            </div>

            <div class="flex items-center justify-between pt-1 border-t border-charcoal-800/60 text-xs">
              <span class="text-charcoal-400">
                {{ formatDate(customer.created_at) }}
              </span>

              <RouterLink
                :to="`/customers/${customer.id}`"
                class="inline-flex items-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-3 py-1 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white"
              >
                {{ t('customers.list.viewAction') }}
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
