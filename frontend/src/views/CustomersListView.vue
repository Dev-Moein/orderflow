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
      <PageHeader
        :title="t('customers.list.title')"
        :subtitle="t('customers.list.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'customers-create' }"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{ t('customers.list.createButton') }}
          </RouterLink>
        </template>
      </PageHeader>

      <!-- Success Banner -->
      <BaseAlert
        v-if="successMessage"
        variant="success"
        dismissible
        :dismiss-label="t('customers.list.dismissNotice')"
        @dismiss="successMessage = null"
      >
        {{ successMessage }}
      </BaseAlert>

      <!-- Search & Active/Archived Toggle -->
      <BaseCard padding="sm" class="space-y-4">
        <div>
          <label for="customers-search" class="sr-only">
            {{ t('customers.list.searchLabel') }}
          </label>
          <input
            id="customers-search"
            v-model="searchQuery"
            type="search"
            :placeholder="t('customers.list.searchPlaceholder')"
            class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
            @input="handleSearchInput"
          />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div
            class="inline-flex rounded-lg border border-line bg-surface-subtle p-1"
            role="group"
            :aria-label="t('customers.list.filterLabel')"
          >
            <button
              type="button"
              class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
              :class="
                !showArchived
                  ? 'bg-primary-600 text-white shadow-sm'
                  : 'text-ink-secondary hover:text-ink-primary'
              "
              :aria-pressed="!showArchived"
              @click="selectArchivedTab(false)"
            >
              {{ t('customers.list.activeTab') }}
            </button>

            <button
              type="button"
              class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
              :class="
                showArchived
                  ? 'bg-primary-600 text-white shadow-sm'
                  : 'text-ink-secondary hover:text-ink-primary'
              "
              :aria-pressed="showArchived"
              @click="selectArchivedTab(true)"
            >
              {{ t('customers.list.archivedTab') }}
            </button>
          </div>

          <span v-if="isLoading && hasLoaded" class="text-xs text-ink-secondary">
            {{ t('customers.list.updating') }}
          </span>
        </div>
      </BaseCard>

      <!-- Error State -->
      <BaseAlert v-if="errorMessage" variant="error">
        {{ errorMessage }}
        <template #actions>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isLoading"
            @click="fetchCustomers(currentPage)"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </template>
      </BaseAlert>

      <!-- Initial Loading Skeleton -->
      <LoadingSkeleton
        v-if="!hasLoaded || (isLoading && customers.length === 0)"
        :rows="5"
        :aria-label="t('customers.list.loading')"
      />

      <!-- Empty State -->
      <EmptyState
        v-else-if="customers.length === 0 && !errorMessage"
        :description="
          hasSearchQuery
            ? t('customers.list.emptySearch')
            : showArchived
              ? t('customers.list.emptyArchived')
              : t('customers.list.emptyActive')
        "
      >
        <template v-if="hasSearchQuery || !showArchived" #actions>
          <BaseButton
            v-if="hasSearchQuery"
            variant="secondary"
            @click="clearSearch"
          >
            {{ t('customers.list.clearSearch') }}
          </BaseButton>

          <RouterLink
            v-else-if="!showArchived"
            :to="{ name: 'customers-create' }"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
          >
            {{ t('customers.list.createButton') }}
          </RouterLink>
        </template>
      </EmptyState>

      <!-- Customer List -->
      <BaseCard
        v-else-if="customers.length > 0"
        padding="none"
        class="overflow-hidden transition-opacity"
        :class="{ 'opacity-60 pointer-events-none': isLoading }"
        :aria-busy="isLoading ? 'true' : undefined"
      >
        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-start border-collapse">
            <thead>
              <tr class="border-b border-line bg-surface-subtle text-xs font-medium text-ink-secondary">
                <th scope="col" class="px-4 py-3 text-start">{{ t('customers.fields.name') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('customers.fields.phone') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('customers.fields.email') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('customers.fields.status') }}</th>
                <th scope="col" class="px-4 py-3 text-start">{{ t('customers.fields.createdAt') }}</th>
                <th scope="col" class="px-4 py-3 text-end">{{ t('customers.list.actions') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line text-sm">
              <tr
                v-for="customer in customers"
                :key="customer.id"
                class="hover:bg-surface-subtle/60 transition-colors"
              >
                <td class="px-4 py-3.5 font-semibold text-ink-primary">
                  {{ customer.name }}
                </td>
                <td class="px-4 py-3.5 text-ink-primary whitespace-nowrap text-start">
                  <span dir="ltr">{{ customer.phone }}</span>
                </td>
                <td class="px-4 py-3.5 text-ink-secondary text-start">
                  <span dir="ltr">{{ customer.email || '—' }}</span>
                </td>
                <td class="px-4 py-3.5">
                  <StatusBadge
                    :variant="customer.deleted_at ? 'neutral' : 'success'"
                    :label="customer.deleted_at ? t('customers.status.archived') : t('customers.status.active')"
                  />
                </td>
                <td class="px-4 py-3.5 text-ink-muted whitespace-nowrap">
                  {{ formatDate(customer.created_at) }}
                </td>
                <td class="px-4 py-3.5 text-end whitespace-nowrap">
                  <RouterLink
                    :to="{ name: 'customers-show', params: { id: customer.id } }"
                    class="inline-flex items-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                  >
                    {{ t('customers.list.viewAction') }}
                  </RouterLink>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <ul class="md:hidden divide-y divide-line">
          <li v-for="customer in customers" :key="customer.id" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="text-sm font-semibold text-ink-primary break-words">
                  {{ customer.name }}
                </div>
                <div class="text-xs font-medium text-primary-600 mt-0.5 text-start">
                  <span dir="ltr">{{ customer.phone }}</span>
                </div>
              </div>

              <StatusBadge
                :variant="customer.deleted_at ? 'neutral' : 'success'"
                :label="customer.deleted_at ? t('customers.status.archived') : t('customers.status.active')"
                class="shrink-0"
              />
            </div>

            <div v-if="customer.email" class="text-xs text-ink-secondary truncate text-start">
              <span dir="ltr">{{ customer.email }}</span>
            </div>

            <div class="flex items-center justify-between pt-2 border-t border-line text-xs">
              <span class="text-ink-muted">
                {{ formatDate(customer.created_at) }}
              </span>

              <RouterLink
                :to="{ name: 'customers-show', params: { id: customer.id } }"
                class="inline-flex items-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
              >
                {{ t('customers.list.viewAction') }}
              </RouterLink>
            </div>
          </li>
        </ul>

        <!-- Pagination Footer -->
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
