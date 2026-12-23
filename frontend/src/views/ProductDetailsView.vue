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
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { archiveProduct, getProduct, restoreProduct } from '../services/products'
import { useAuthStore } from '../stores/auth'
import type { Product } from '../types/product'
import { extractApiErrors } from '../utils/authForm'
import { formatDateTime, formatInteger, formatToman } from '../utils/formatters'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const product = ref<Product | null>(null)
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

function parseProductId(param: unknown): number | null {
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

const parsedProductId = computed(() => parseProductId(route.params.id))
const isArchived = computed(() => Boolean(product.value?.deleted_at))

const statusLabel = computed(() => {
  if (!product.value) {
    return ''
  }
  if (product.value.deleted_at) {
    return t('products.status.archived')
  }
  return product.value.is_active
    ? t('products.status.active')
    : t('products.status.inactive')
})

const statusVariant = computed<'neutral' | 'success' | 'warning'>(() => {
  if (!product.value || product.value.deleted_at) {
    return 'neutral'
  }
  return product.value.is_active ? 'success' : 'warning'
})

function displayOptional(value: string | null | undefined): string {
  if (!value || value.trim() === '') {
    return t('products.details.notProvided')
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
    return t('products.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('products.errors.loadDetail')
}

function resetLifecycleDialog(): void {
  pendingAction.value = null
  mutationError.value = null
}

function openLifecycleDialog(action: 'archive' | 'restore'): void {
  if (!product.value || isLoading.value || isMutating.value) {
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

async function refreshProductSilently(targetId: number): Promise<void> {
  const requestId = ++activeRequestId

  try {
    const response = await getProduct(targetId)
    if (requestId !== activeRequestId || parsedProductId.value !== targetId) {
      return
    }
    if (response?.product) {
      product.value = response.product
    }
  } catch {
    // Preserve visible mutation error if silent refresh fails
  }
}

async function confirmLifecycleAction(): Promise<void> {
  if (!product.value || !pendingAction.value || isMutating.value) {
    return
  }

  const targetId = product.value.id
  const action = pendingAction.value

  mutationError.value = null
  isMutating.value = true

  try {
    if (action === 'archive') {
      await archiveProduct(targetId)

      const refreshRequestId = ++activeRequestId
      if (parsedProductId.value !== targetId) {
        return
      }

      successMessage.value = t('products.details.archivedSuccess')
      resetLifecycleDialog()

      try {
        const refreshed = await getProduct(targetId)

        if (refreshRequestId !== activeRequestId || parsedProductId.value !== targetId) {
          return
        }

        if (refreshed?.product) {
          product.value = refreshed.product
        } else {
          product.value = null
          errorMessage.value = t('products.errors.loadDetail')
        }
      } catch (refreshError) {
        if (parsedProductId.value !== targetId) {
          return
        }

        if (axios.isAxiosError(refreshError)) {
          const refreshStatus = refreshError.response?.status

          if (refreshStatus === 401) {
            return
          }

          if (refreshStatus === 404) {
            product.value = null
            isNotFound.value = true
            return
          }
        }

        product.value = null
        errorMessage.value = resolveDetailError(refreshError)
      }

      return
    }

    const response = await restoreProduct(targetId)

    activeRequestId++
    if (parsedProductId.value !== targetId) {
      return
    }

    if (response?.product) {
      product.value = response.product
    }
    successMessage.value = t('products.details.restoredSuccess')

    resetLifecycleDialog()
  } catch (error) {
    if (parsedProductId.value !== targetId) {
      return
    }

    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
        return
      }

      if (status === 404) {
        if (action === 'archive') {
          mutationError.value = t('products.errors.archiveFailed')
          void refreshProductSilently(targetId)
        } else {
          resetLifecycleDialog()
          product.value = null
          isNotFound.value = true
        }
        return
      }

      if (status === 403) {
        mutationError.value = t('products.errors.forbidden')
        void refreshProductSilently(targetId)
        return
      }

      if (status === 422) {
        const parsed = extractApiErrors(error, t)
        mutationError.value =
          action === 'restore' && parsed.fields.sku
            ? t('products.errors.restoreSkuConflict')
            : parsed.general ??
              (action === 'archive'
                ? t('products.errors.archiveFailed')
                : t('products.errors.restoreFailed'))
        return
      }

      if (status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t)
        mutationError.value =
          parsed.general ??
          (action === 'archive'
            ? t('products.errors.archiveFailed')
            : t('products.errors.restoreFailed'))
        return
      }
    }

    mutationError.value =
      action === 'archive'
        ? t('products.errors.archiveFailed')
        : t('products.errors.restoreFailed')
  } finally {
    if (parsedProductId.value === targetId) {
      isMutating.value = false
    }
  }
}

let activeAbortController: AbortController | null = null

async function loadProduct(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const productId = parsedProductId.value
  const requestId = ++activeRequestId

  product.value = null
  isNotFound.value = false
  errorMessage.value = null
  isMutating.value = false
  resetLifecycleDialog()

  if (productId === null) {
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getProduct(productId, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.product) {
      errorMessage.value = t('products.errors.loadDetail')
      hasLoaded.value = true
      return
    }

    product.value = response.product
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
      successMessage.value = t('products.details.updatedSuccess')
      const nextQuery = { ...route.query }
      delete nextQuery.updated
      void router.replace({
        name: 'products-show',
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
      void loadProduct()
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
      <PageHeader :title="t('products.details.title')">
        <template #actions>
          <RouterLink
            :to="{ name: 'products' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{ t('products.details.backToProducts') }}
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
          {{ t('products.details.loading') }}
        </p>
        <BaseCard>
          <LoadingSkeleton :rows="2" />
        </BaseCard>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <BaseCard><LoadingSkeleton :rows="4" /></BaseCard>
          <BaseCard><LoadingSkeleton :rows="4" /></BaseCard>
        </div>
      </section>

      <!-- Not Found State -->
      <BaseCard v-else-if="isNotFound">
        <EmptyState
          :title="t('products.details.notFoundTitle')"
          :description="t('products.details.notFoundDescription')"
        >
          <template #actions>
            <RouterLink
              :to="{ name: 'products' }"
              class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
            >
              {{ t('products.details.backToProducts') }}
            </RouterLink>
          </template>
        </EmptyState>
      </BaseCard>

      <!-- Error State -->
      <BaseAlert v-else-if="errorMessage" variant="error">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <span>{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="self-start sm:self-auto"
            @click="loadProduct"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </div>
      </BaseAlert>

      <!-- Product Content -->
      <template v-else-if="product">
        <!-- Success Banner -->
        <BaseAlert
          v-if="successMessage"
          variant="success"
          dismissible
          :dismiss-label="t('products.details.dismissNotice')"
          @dismiss="successMessage = null"
        >
          {{ successMessage }}
        </BaseAlert>

        <!-- Header Card -->
        <BaseCard>
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1.5 min-w-0">
              <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-xl font-bold text-ink-primary break-words">
                  {{ product.name }}
                </h2>
                <StatusBadge
                  :label="statusLabel"
                  :variant="statusVariant"
                />
              </div>
              <p class="text-base font-semibold text-primary-700">
                {{ formatToman(product.price, t('orders.currency')) }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
              <template v-if="!isArchived">
                <RouterLink
                  :to="{ name: 'products-edit', params: { id: product.id } }"
                  class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-3.5 py-2 text-xs font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
                >
                  {{ t('products.details.editAction') }}
                </RouterLink>

                <button
                  type="button"
                  :disabled="isMutating"
                  class="inline-flex items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-medium text-amber-800 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                  @click="openLifecycleDialog('archive')"
                >
                  {{ t('products.lifecycle.archiveAction') }}
                </button>
              </template>

              <button
                v-else
                type="button"
                :disabled="isMutating"
                class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-medium text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                @click="openLifecycleDialog('restore')"
              >
                {{ t('products.lifecycle.restoreAction') }}
              </button>
            </div>
          </div>
        </BaseCard>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Basic Information -->
          <BaseCard class="space-y-4">
            <h3 class="text-base font-semibold text-ink-primary">
              {{ t('products.details.basicInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.name') }}</dt>
                <dd class="min-w-0 font-medium text-ink-primary text-end break-words">
                  {{ product.name }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.sku') }}</dt>
                <dd
                  class="min-w-0 text-end break-all"
                  :class="product.sku ? 'text-ink-primary' : 'text-ink-muted'"
                >
                  <span :dir="product.sku ? 'ltr' : undefined">
                    {{ displayOptional(product.sku) }}
                  </span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.price') }}</dt>
                <dd class="font-semibold text-primary-700 text-end whitespace-nowrap">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.description') }}</dt>
                <dd
                  class="min-w-0 text-end leading-relaxed break-words whitespace-pre-line"
                  :class="product.description ? 'text-ink-primary' : 'text-ink-muted'"
                >
                  {{ displayOptional(product.description) }}
                </dd>
              </div>
            </dl>
          </BaseCard>

          <!-- Status & Timestamps -->
          <BaseCard class="space-y-4">
            <h3 class="text-base font-semibold text-ink-primary">
              {{ t('products.details.statusSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.details.productId') }}</dt>
                <dd class="font-medium text-ink-primary text-end">
                  {{ formatInteger(product.id) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.status') }}</dt>
                <dd class="text-end">
                  <StatusBadge
                    :label="statusLabel"
                    :variant="statusVariant"
                  />
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.createdAt') }}</dt>
                <dd class="text-ink-primary text-end">
                  {{ formatDateTime(product.created_at) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.fields.updatedAt') }}</dt>
                <dd class="text-ink-primary text-end">
                  {{ formatDateTime(product.updated_at) }}
                </dd>
              </div>

              <div v-if="isArchived && product.deleted_at" class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('products.details.archivedAt') }}</dt>
                <dd class="text-ink-primary text-end">
                  {{ formatDateTime(product.deleted_at) }}
                </dd>
              </div>
            </dl>
          </BaseCard>
        </div>
      </template>
    </div>

    <!-- Archive / Restore Confirmation Dialog -->
    <ConfirmDialog
      :open="Boolean(product && pendingAction !== null)"
      title-id="product-lifecycle-dialog-title"
      description-id="product-lifecycle-dialog-description"
      :title="
        pendingAction === 'archive'
          ? t('products.lifecycle.archiveDialogTitle')
          : t('products.lifecycle.restoreDialogTitle')
      "
      :description="
        product
          ? pendingAction === 'archive'
            ? t('products.lifecycle.archiveDialogDescription', { name: product.name })
            : t('products.lifecycle.restoreDialogDescription', { name: product.name })
          : ''
      "
      :confirm-label="
        isMutating
          ? pendingAction === 'archive'
            ? t('products.lifecycle.archiving')
            : t('products.lifecycle.restoring')
          : pendingAction === 'archive'
            ? t('products.lifecycle.archiveConfirm')
            : t('products.lifecycle.restoreConfirm')
      "
      :cancel-label="t('products.lifecycle.dialogClose')"
      :confirm-variant="pendingAction === 'archive' ? 'danger' : 'primary'"
      :busy="isMutating"
      :error="mutationError"
      @close="closeLifecycleDialog"
      @confirm="confirmLifecycleAction"
    >
      <template #body>
        <div
          v-if="pendingAction === 'archive'"
          class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800 leading-relaxed"
        >
          {{ t('products.lifecycle.archiveDialogNote') }}
        </div>
      </template>
    </ConfirmDialog>
  </DashboardLayout>
</template>
