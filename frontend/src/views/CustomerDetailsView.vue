<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import ConfirmDialog from '../components/ui/ConfirmDialog.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { archiveCustomer, getCustomer, restoreCustomer } from '../services/customers'
import { useAuthStore } from '../stores/auth'
import type { Customer } from '../types/customer'
import { extractApiErrors } from '../utils/authForm'
import { formatDateTime, formatInteger } from '../utils/formatters'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const customer = ref<Customer | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const isNotFound = ref(false)
const errorMessage = ref<string | null>(null)
const successMessage = ref<string | null>(null)

// Lifecycle mutation state
const pendingAction = ref<'archive' | 'restore' | null>(null)
const isMutating = ref(false)
const mutationError = ref<string | null>(null)

let activeRequestId = 0

function parseCustomerId(param: unknown): number | null {
  if (typeof param !== 'string') {
    return null
  }
  const trimmed = param.trim()
  if (!/^[1-9]\d*$/.test(trimmed)) {
    return null
  }
  const parsed = Number(trimmed)
  return Number.isSafeInteger(parsed) ? parsed : null
}

const parsedCustomerId = computed(() => parseCustomerId(route.params.id))

const isArchived = computed(() => Boolean(customer.value?.deleted_at))

function displayOptional(value: string | null | undefined): string {
  if (!value || value.trim() === '') {
    return t('customers.detail.notProvided')
  }
  return value
}

function resolveDetailError(error: unknown): string {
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

  return t('customers.errors.loadDetail')
}

function resetLifecycleDialog(): void {
  pendingAction.value = null
  mutationError.value = null
}

function openLifecycleDialog(action: 'archive' | 'restore'): void {
  if (!customer.value || isLoading.value || isMutating.value) {
    return
  }

  if (action === 'archive' && isArchived.value) {
    return
  }
  if (action === 'restore' && !isArchived.value) {
    return
  }

  pendingAction.value = action
  mutationError.value = null
}

function closeLifecycleDialog(): void {
  if (isMutating.value) {
    return
  }

  resetLifecycleDialog()
}

async function refreshCustomerSilently(targetId: number): Promise<void> {
  const requestId = ++activeRequestId

  try {
    const response = await getCustomer(targetId)
    if (requestId !== activeRequestId || parsedCustomerId.value !== targetId) {
      return
    }
    if (response?.customer) {
      customer.value = response.customer
    }
  } catch {
    // Preserve visible mutation error if silent refresh fails
  }
}

async function confirmLifecycleAction(): Promise<void> {
  if (!customer.value || !pendingAction.value || isMutating.value) {
    return
  }

  const targetId = customer.value.id
  const action = pendingAction.value

  mutationError.value = null
  isMutating.value = true

  try {
    if (action === 'archive') {
      await archiveCustomer(targetId)

      const refreshRequestId = ++activeRequestId
      if (parsedCustomerId.value !== targetId) {
        return
      }

      successMessage.value = t('customers.detail.archivedSuccess')
      resetLifecycleDialog()

      try {
        const refreshed = await getCustomer(targetId)

        if (refreshRequestId !== activeRequestId || parsedCustomerId.value !== targetId) {
          return
        }

        if (refreshed?.customer) {
          customer.value = refreshed.customer
        } else {
          customer.value = null
          errorMessage.value = t('customers.errors.loadDetail')
        }
      } catch (refreshError) {
        if (parsedCustomerId.value !== targetId) {
          return
        }

        if (axios.isAxiosError(refreshError)) {
          const refreshStatus = refreshError.response?.status

          if (refreshStatus === 401) {
            return
          }

          if (refreshStatus === 404) {
            customer.value = null
            isNotFound.value = true
            return
          }
        }

        customer.value = null
        errorMessage.value = resolveDetailError(refreshError)
      }

      return
    }

    const response = await restoreCustomer(targetId)

    activeRequestId++
    if (parsedCustomerId.value !== targetId) {
      return
    }

    if (response?.customer) {
      customer.value = response.customer
    }
    successMessage.value = t('customers.detail.restoredSuccess')

    resetLifecycleDialog()
  } catch (error) {
    if (parsedCustomerId.value !== targetId) {
      return
    }

    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
        return
      }

      if (status === 404) {
        if (action === 'archive') {
          mutationError.value = t('customers.errors.archiveFailed')
          void refreshCustomerSilently(targetId)
        } else {
          resetLifecycleDialog()
          customer.value = null
          isNotFound.value = true
        }
        return
      }

      if (status === 403) {
        mutationError.value = t('customers.errors.forbidden')
        void refreshCustomerSilently(targetId)
        return
      }

      if (status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t)
        mutationError.value =
          parsed.general ??
          (action === 'archive'
            ? t('customers.errors.archiveFailed')
            : t('customers.errors.restoreFailed'))
        return
      }
    }

    mutationError.value =
      action === 'archive'
        ? t('customers.errors.archiveFailed')
        : t('customers.errors.restoreFailed')
  } finally {
    if (parsedCustomerId.value === targetId) {
      isMutating.value = false
    }
  }
}

let activeAbortController: AbortController | null = null

async function loadCustomer(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const customerId = parsedCustomerId.value
  const requestId = ++activeRequestId

  customer.value = null
  isNotFound.value = false
  errorMessage.value = null
  isMutating.value = false
  resetLifecycleDialog()

  if (customerId === null) {
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getCustomer(customerId, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.customer) {
      errorMessage.value = t('customers.errors.loadDetail')
      hasLoaded.value = true
      return
    }

    customer.value = response.customer
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
        return
      }

      if (status === 404) {
        isNotFound.value = true
        hasLoaded.value = true
        return
      }
    }

    errorMessage.value = resolveDetailError(error)
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

watch(
  () => route.query.updated,
  (updated) => {
    if (updated === '1') {
      successMessage.value = t('customers.detail.updatedSuccess')
      const nextQuery = { ...route.query }
      delete nextQuery.updated
      void router.replace({
        name: 'customers-show',
        params: route.params,
        query: nextQuery,
      })
    }
  },
  { immediate: true },
)

watch(
  [() => authStore.isAuthenticated, () => route.params.id],
  ([isAuthenticated]) => {
    if (isAuthenticated) {
      void loadCustomer()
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
    <div class="max-w-4xl space-y-6">
      <!-- Top Bar -->
      <PageHeader :title="t('customers.detail.title')">
        <template #actions>
          <RouterLink
            :to="{ name: 'customers' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
          >
            {{ t('customers.detail.backToCustomers') }}
          </RouterLink>
        </template>
      </PageHeader>

      <!-- Loading Skeleton -->
      <section
        v-if="isLoading || !hasLoaded"
        class="space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-ink-secondary">
          {{ t('customers.detail.loading') }}
        </p>
        <BaseCard padding="md" class="space-y-3">
          <div class="h-7 w-48 rounded-lg bg-surface-subtle animate-pulse"></div>
          <div class="h-4 w-36 rounded bg-surface-subtle animate-pulse"></div>
        </BaseCard>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="h-44 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"></div>
          <div class="h-44 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"></div>
        </div>
      </section>

      <!-- Not Found State -->
      <EmptyState
        v-else-if="isNotFound"
        :title="t('customers.detail.notFoundTitle')"
        :description="t('customers.detail.notFoundDescription')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'customers' }"
            class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
          >
            {{ t('customers.detail.backToCustomers') }}
          </RouterLink>
        </template>
      </EmptyState>

      <!-- Error State -->
      <BaseAlert v-else-if="errorMessage" variant="error">
        {{ errorMessage }}
        <template #actions>
          <BaseButton variant="secondary" size="sm" @click="loadCustomer">
            {{ t('dashboard.retry') }}
          </BaseButton>
        </template>
      </BaseAlert>

      <!-- Customer Content -->
      <template v-else-if="customer">
        <!-- Success Banner -->
        <BaseAlert
          v-if="successMessage"
          variant="success"
          dismissible
          :dismiss-label="t('customers.detail.dismissNotice')"
          @dismiss="successMessage = null"
        >
          {{ successMessage }}
        </BaseAlert>

        <!-- Header Card -->
        <BaseCard padding="md">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1 min-w-0">
              <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-xl font-bold text-ink-primary break-words">
                  {{ customer.name }}
                </h2>
                <StatusBadge
                  :variant="isArchived ? 'neutral' : 'success'"
                  :label="isArchived ? t('customers.status.archived') : t('customers.status.active')"
                />
              </div>
              <p class="text-sm font-medium text-primary-600 text-start">
                <span dir="ltr">{{ customer.phone }}</span>
              </p>
            </div>

            <!-- Lifecycle Actions -->
            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
              <template v-if="!isArchived">
                <RouterLink
                  :to="{ name: 'customers-edit', params: { id: customer.id } }"
                  class="rounded-lg bg-primary-600 px-4 py-2 text-xs font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
                >
                  {{ t('customers.lifecycle.editAction') }}
                </RouterLink>

                <BaseButton
                  variant="secondary"
                  size="sm"
                  :disabled="isMutating"
                  class="border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100"
                  @click="openLifecycleDialog('archive')"
                >
                  {{ t('customers.lifecycle.archiveAction') }}
                </BaseButton>
              </template>

              <BaseButton
                v-else
                variant="primary"
                size="sm"
                :disabled="isMutating"
                @click="openLifecycleDialog('restore')"
              >
                {{ t('customers.lifecycle.restoreAction') }}
              </BaseButton>
            </div>
          </div>
        </BaseCard>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Basic Information -->
          <BaseCard padding="md" class="space-y-4">
            <h3 class="text-base font-semibold text-ink-primary">
              {{ t('customers.detail.basicInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.fields.name') }}</dt>
                <dd class="font-medium text-ink-primary text-end break-words min-w-0">
                  {{ customer.name }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.fields.phone') }}</dt>
                <dd class="text-ink-primary text-end break-all min-w-0">
                  <span dir="ltr">{{ customer.phone }}</span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.fields.email') }}</dt>
                <dd
                  class="text-end break-all min-w-0"
                  :class="customer.email ? 'text-ink-primary' : 'text-ink-muted'"
                >
                  <span v-if="customer.email" dir="ltr">{{ customer.email }}</span>
                  <span v-else>{{ displayOptional(customer.email) }}</span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.detail.address') }}</dt>
                <dd
                  class="text-end leading-relaxed break-words whitespace-pre-line min-w-0"
                  :class="customer.address ? 'text-ink-primary' : 'text-ink-muted'"
                >
                  {{ displayOptional(customer.address) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.detail.notes') }}</dt>
                <dd
                  class="text-end leading-relaxed break-words whitespace-pre-line min-w-0"
                  :class="customer.notes ? 'text-ink-primary' : 'text-ink-muted'"
                >
                  {{ displayOptional(customer.notes) }}
                </dd>
              </div>
            </dl>
          </BaseCard>

          <!-- Account Information -->
          <BaseCard padding="md" class="space-y-4">
            <h3 class="text-base font-semibold text-ink-primary">
              {{ t('customers.detail.accountInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.detail.customerId') }}</dt>
                <dd class="font-medium text-ink-primary text-end min-w-0">
                  {{ formatInteger(customer.id) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.fields.status') }}</dt>
                <dd class="text-end">
                  <StatusBadge
                    :variant="isArchived ? 'neutral' : 'success'"
                    :label="isArchived ? t('customers.status.archived') : t('customers.status.active')"
                  />
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.fields.createdAt') }}</dt>
                <dd class="text-ink-primary text-end min-w-0">
                  {{ formatDateTime(customer.created_at) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.detail.updatedAt') }}</dt>
                <dd class="text-ink-primary text-end min-w-0">
                  {{ formatDateTime(customer.updated_at) }}
                </dd>
              </div>

              <div v-if="customer.deleted_at" class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('customers.detail.archivedAt') }}</dt>
                <dd class="text-ink-primary text-end min-w-0">
                  {{ formatDateTime(customer.deleted_at) }}
                </dd>
              </div>
            </dl>
          </BaseCard>
        </div>
      </template>
    </div>

    <ConfirmDialog
      :open="Boolean(customer && pendingAction !== null)"
      title-id="customer-lifecycle-dialog-title"
      description-id="customer-lifecycle-dialog-description"
      :title="
        pendingAction === 'archive'
          ? t('customers.lifecycle.archiveDialogTitle')
          : t('customers.lifecycle.restoreDialogTitle')
      "
      :description="
        customer
          ? pendingAction === 'archive'
            ? t('customers.lifecycle.archiveDialogDescription', { name: customer.name })
            : t('customers.lifecycle.restoreDialogDescription', { name: customer.name })
          : undefined
      "
      :busy="isMutating"
      :error="mutationError"
      :cancel-label="t('customers.lifecycle.dialogClose')"
      :confirm-label="
        isMutating
          ? pendingAction === 'archive'
            ? t('customers.lifecycle.archiving')
            : t('customers.lifecycle.restoring')
          : pendingAction === 'archive'
            ? t('customers.lifecycle.archiveConfirm')
            : t('customers.lifecycle.restoreConfirm')
      "
      :confirm-variant="pendingAction === 'archive' ? 'danger' : 'primary'"
      @close="closeLifecycleDialog"
      @confirm="confirmLifecycleAction"
    >
      <template v-if="pendingAction === 'archive'" #body>
        <BaseAlert variant="warning">
          <span class="text-xs">{{ t('customers.lifecycle.archiveDialogNote') }}</span>
        </BaseAlert>
      </template>
    </ConfirmDialog>
  </DashboardLayout>
</template>
