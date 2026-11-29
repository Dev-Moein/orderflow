<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { archiveProduct, getProduct, restoreProduct } from '../services/products'
import { useAuthStore } from '../stores/auth'
import type { Product } from '../types/product'
import { extractApiErrors } from '../utils/authForm'
import { handleDialogTabKey } from '../utils/focusTrap'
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
const dialogCancelRef = ref<HTMLButtonElement | null>(null)
const dialogPanelRef = ref<HTMLElement | null>(null)
let previouslyFocusedElement: HTMLElement | null = null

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

const statusBadgeClass = computed(() => {
  if (!product.value) {
    return ''
  }
  if (product.value.deleted_at) {
    return 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
  }
  return product.value.is_active
    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
    : 'border-amber-500/30 bg-amber-500/10 text-amber-300'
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

async function openLifecycleDialog(action: 'archive' | 'restore'): Promise<void> {
  if (!product.value || isLoading.value || isMutating.value) {
    return
  }

  if (action === 'archive' && isArchived.value) {
    return
  }
  if (action === 'restore' && !isArchived.value) {
    return
  }

  previouslyFocusedElement =
    document.activeElement instanceof HTMLElement ? document.activeElement : null
  pendingAction.value = action
  mutationError.value = null

  await nextTick()
  dialogCancelRef.value?.focus()
}

function closeLifecycleDialog(): void {
  if (isMutating.value) {
    return
  }

  resetLifecycleDialog()
  previouslyFocusedElement?.focus()
  previouslyFocusedElement = null
}

function handleBackdropClick(): void {
  if (!isMutating.value) {
    closeLifecycleDialog()
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (pendingAction.value === null) {
    return
  }

  if (event.key === 'Escape' && !isMutating.value) {
    closeLifecycleDialog()
    return
  }

  handleDialogTabKey(event, dialogPanelRef.value)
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
      previouslyFocusedElement?.focus()
      previouslyFocusedElement = null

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
    previouslyFocusedElement?.focus()
    previouslyFocusedElement = null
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

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
  activeRequestId++
  activeAbortController?.abort()
  activeAbortController = null
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-4xl space-y-6">
      <!-- Top Bar -->
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('products.details.title') }}
          </h1>
        </div>

        <RouterLink
          :to="{ name: 'products' }"
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors self-start sm:self-auto"
        >
          {{ t('products.details.backToProducts') }}
        </RouterLink>
      </div>

      <!-- Loading Skeleton -->
      <section
        v-if="isLoading || !hasLoaded"
        class="space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('products.details.loading') }}
        </p>
        <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 space-y-3">
          <div class="h-7 w-48 rounded-lg bg-charcoal-800/70 animate-pulse"></div>
          <div class="h-4 w-36 rounded bg-charcoal-800/50 animate-pulse"></div>
        </div>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="h-44 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"></div>
          <div class="h-44 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"></div>
        </div>
      </section>

      <!-- Not Found State -->
      <section
        v-else-if="isNotFound"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 px-6 py-12 text-center space-y-4"
      >
        <h2 class="text-lg font-semibold text-white">
          {{ t('products.details.notFoundTitle') }}
        </h2>
        <p class="text-sm text-charcoal-400 max-w-md mx-auto">
          {{ t('products.details.notFoundDescription') }}
        </p>
        <div class="pt-2">
          <RouterLink
            :to="{ name: 'products' }"
            class="inline-flex items-center rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('products.details.backToProducts') }}
          </RouterLink>
        </div>
      </section>

      <!-- Error State -->
      <div
        v-else-if="errorMessage"
        role="alert"
        class="rounded-xl border border-red-500/30 bg-red-500/10 p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-sm text-red-300">
          {{ errorMessage }}
        </p>
        <button
          type="button"
          class="self-start sm:self-auto rounded-lg border border-red-500/30 bg-red-500/15 px-3.5 py-1.5 text-xs font-medium text-red-200 hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400 transition-colors"
          @click="loadProduct"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Product Content -->
      <template v-else-if="product">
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
            {{ t('products.details.dismissNotice') }}
          </button>
        </div>

        <!-- Header Card -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 sm:p-6">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1.5">
              <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-xl font-bold text-white break-words">
                  {{ product.name }}
                </h2>
                <span
                  class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                  :class="statusBadgeClass"
                >
                  {{ statusLabel }}
                </span>
              </div>
              <p class="text-base font-semibold text-accent-400">
                {{ formatToman(product.price, t('orders.currency')) }}
              </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
              <template v-if="!isArchived">
                <RouterLink
                  :to="{ name: 'products-edit', params: { id: product.id } }"
                  class="rounded-lg bg-accent-600 px-4 py-2 text-xs font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
                >
                  {{ t('products.details.editAction') }}
                </RouterLink>

                <button
                  type="button"
                  :disabled="isMutating"
                  class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-2 text-xs font-semibold text-amber-300 hover:bg-amber-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                  @click="openLifecycleDialog('archive')"
                >
                  {{ t('products.lifecycle.archiveAction') }}
                </button>
              </template>

              <button
                v-else
                type="button"
                :disabled="isMutating"
                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                @click="openLifecycleDialog('restore')"
              >
                {{ t('products.lifecycle.restoreAction') }}
              </button>
            </div>
          </div>
        </section>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Basic Information -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <h3 class="text-base font-semibold text-white">
              {{ t('products.details.basicInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.name') }}</dt>
                <dd class="font-medium text-white text-end break-words">
                  {{ product.name }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.sku') }}</dt>
                <dd
                  class="text-end break-all"
                  :class="product.sku ? 'text-charcoal-200' : 'text-charcoal-500'"
                  :dir="product.sku ? 'ltr' : undefined"
                >
                  {{ displayOptional(product.sku) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.price') }}</dt>
                <dd class="font-semibold text-accent-400 text-end whitespace-nowrap">
                  {{ formatToman(product.price, t('orders.currency')) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.description') }}</dt>
                <dd
                  class="text-end leading-relaxed break-words whitespace-pre-line"
                  :class="product.description ? 'text-charcoal-200' : 'text-charcoal-500'"
                >
                  {{ displayOptional(product.description) }}
                </dd>
              </div>
            </dl>
          </section>

          <!-- Status & Timestamps -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <h3 class="text-base font-semibold text-white">
              {{ t('products.details.statusSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.details.productId') }}</dt>
                <dd class="font-medium text-white text-end">
                  {{ formatInteger(product.id) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.status') }}</dt>
                <dd class="text-end">
                  <span
                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                    :class="statusBadgeClass"
                  >
                    {{ statusLabel }}
                  </span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.createdAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(product.created_at) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.fields.updatedAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(product.updated_at) }}
                </dd>
              </div>

              <div v-if="isArchived && product.deleted_at" class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('products.details.archivedAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(product.deleted_at) }}
                </dd>
              </div>
            </dl>
          </section>
        </div>
      </template>
    </div>

    <!-- Archive / Restore Confirmation Dialog -->
    <div
      v-if="product && pendingAction !== null"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 px-4 py-6"
      @click.self="handleBackdropClick"
    >
      <div
        ref="dialogPanelRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="product-lifecycle-dialog-title"
        class="w-full max-w-md rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 shadow-2xl space-y-4 text-start"
      >
        <div class="space-y-2">
          <h2 id="product-lifecycle-dialog-title" class="text-lg font-bold text-white">
            {{
              pendingAction === 'archive'
                ? t('products.lifecycle.archiveDialogTitle')
                : t('products.lifecycle.restoreDialogTitle')
            }}
          </h2>
          <p class="text-sm text-charcoal-300 leading-relaxed">
            {{
              pendingAction === 'archive'
                ? t('products.lifecycle.archiveDialogDescription', { name: product.name })
                : t('products.lifecycle.restoreDialogDescription', { name: product.name })
            }}
          </p>
        </div>

        <div
          v-if="pendingAction === 'archive'"
          class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-200 leading-relaxed"
        >
          {{ t('products.lifecycle.archiveDialogNote') }}
        </div>

        <div
          v-if="mutationError"
          role="alert"
          class="rounded-lg border border-red-500/30 bg-red-500/10 px-3.5 py-2.5 text-xs text-red-300 leading-relaxed"
        >
          {{ mutationError }}
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
          <button
            ref="dialogCancelRef"
            type="button"
            :disabled="isMutating"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 transition-colors"
            @click="closeLifecycleDialog"
          >
            {{ t('products.lifecycle.dialogClose') }}
          </button>

          <button
            type="button"
            :disabled="isMutating"
            class="rounded-lg px-4 py-2 text-xs font-semibold text-white focus-visible:outline-none focus-visible:ring-2 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            :class="
              pendingAction === 'archive'
                ? 'bg-amber-600 hover:bg-amber-500 focus-visible:ring-amber-400'
                : 'bg-emerald-600 hover:bg-emerald-500 focus-visible:ring-emerald-400'
            "
            @click="confirmLifecycleAction"
          >
            {{
              isMutating
                ? pendingAction === 'archive'
                  ? t('products.lifecycle.archiving')
                  : t('products.lifecycle.restoring')
                : pendingAction === 'archive'
                  ? t('products.lifecycle.archiveConfirm')
                  : t('products.lifecycle.restoreConfirm')
            }}
          </button>
        </div>
      </div>
    </div>
  </DashboardLayout>
</template>
