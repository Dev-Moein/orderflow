<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { getOrder, updateOrderStatus, updateOrderTracking } from '../services/orders'
import { useAuthStore } from '../stores/auth'
import type { Order, OrderStatus } from '../types/order'
import { extractApiErrors } from '../utils/authForm'
import { handleDialogTabKey } from '../utils/focusTrap'
import { formatDateTime, formatInteger, formatToman } from '../utils/formatters'
import {
  canTransitionOrderStatus,
  getAllowedNextStatuses,
  getOrderStatusLabelKey,
  isTerminalOrderStatus,
} from '../utils/orderStatus'

const MAX_STATUS_NOTE_LENGTH = 2000

const STATUS_ACTION_LABEL_KEYS: Record<Exclude<OrderStatus, 'pending'>, string> = {
  confirmed: 'orders.statusActions.actions.confirmed',
  processing: 'orders.statusActions.actions.processing',
  shipped: 'orders.statusActions.actions.shipped',
  delivered: 'orders.statusActions.actions.delivered',
  cancelled: 'orders.statusActions.actions.cancelled',
}

const { t } = useI18n()
const route = useRoute()
const authStore = useAuthStore()

const order = ref<Order | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const isNotFound = ref(false)
const errorMessage = ref<string | null>(null)

// Status update state
const pendingTargetStatus = ref<OrderStatus | null>(null)
const statusNote = ref('')
const statusError = ref<string | null>(null)
const statusNoteError = ref<string | null>(null)
const isUpdatingStatus = ref(false)
const statusSuccessMessage = ref<string | null>(null)

const dialogNoteRef = ref<HTMLTextAreaElement | null>(null)
const dialogPanelRef = ref<HTMLElement | null>(null)
let previouslyFocusedElement: HTMLElement | null = null
let activeRequestId = 0

// Tracking & public link state
const trackingCodeInput = ref('')
const isSavingTracking = ref(false)
const trackingSaveError = ref<string | null>(null)
const trackingSaveSuccess = ref<string | null>(null)
const linkCopied = ref(false)
let copyLinkTimer: number | null = null

function parseOrderId(param: unknown): number | null {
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

const parsedOrderId = computed(() => parseOrderId(route.params.id))

const orderItems = computed(() => order.value?.items ?? [])
const statusHistories = computed(() => order.value?.status_histories ?? [])
const hasNotes = computed(() => Boolean(order.value?.notes && order.value.notes.trim() !== ''))

const availableNextStatuses = computed<readonly OrderStatus[]>(() => {
  if (!order.value) {
    return []
  }
  return getAllowedNextStatuses(order.value.status)
})

const isTerminalStatus = computed(() =>
  Boolean(order.value && isTerminalOrderStatus(order.value.status)),
)

const isCancelTarget = computed(() => pendingTargetStatus.value === 'cancelled')
const trimmedNoteLength = computed(() => statusNote.value.trim().length)
const isNoteTooLong = computed(() => trimmedNoteLength.value > MAX_STATUS_NOTE_LENGTH)

const publicTrackingUrl = computed(() => {
  if (!order.value?.public_token || typeof window === 'undefined') {
    return ''
  }
  return `${window.location.origin}/track/${order.value.public_token}`
})

async function handleSaveTracking(): Promise<void> {
  if (!order.value || isSavingTracking.value) {
    return
  }

  const targetOrderId = order.value.id
  const trimmedCode = trackingCodeInput.value.trim()
  trackingSaveError.value = null
  trackingSaveSuccess.value = null
  isSavingTracking.value = true

  try {
    const response = await updateOrderTracking(targetOrderId, {
      tracking_code: trimmedCode !== '' ? trimmedCode : null,
    })

    if (parsedOrderId.value !== targetOrderId) {
      return
    }

    if (response?.order) {
      order.value = response.order
      trackingCodeInput.value = response.order.tracking_code ?? ''
    }
    trackingSaveSuccess.value = t('orders.tracking.savedSuccess')
  } catch (error) {
    if (parsedOrderId.value !== targetOrderId) {
      return
    }

    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      if (status === 403) {
        trackingSaveError.value = t('orders.errors.forbidden')
        return
      }
      const parsed = extractApiErrors(error, t, ['tracking_code'])
      trackingSaveError.value =
        parsed.fields.tracking_code ?? parsed.general ?? t('orders.tracking.saveFailed')
      return
    }

    trackingSaveError.value = t('orders.tracking.saveFailed')
  } finally {
    if (parsedOrderId.value === targetOrderId) {
      isSavingTracking.value = false
    }
  }
}

async function copyTrackingLink(): Promise<void> {
  const url = publicTrackingUrl.value
  if (!url || !navigator.clipboard?.writeText) {
    return
  }

  try {
    await navigator.clipboard.writeText(url)
    linkCopied.value = true
    if (copyLinkTimer !== null) {
      window.clearTimeout(copyLinkTimer)
    }
    copyLinkTimer = window.setTimeout(() => {
      linkCopied.value = false
      copyLinkTimer = null
    }, 2500)
  } catch {
    // Ignore clipboard permission errors
  }
}

function getActionLabel(status: OrderStatus): string {
  if (status === 'pending') {
    return t(getOrderStatusLabelKey(status))
  }
  return t(STATUS_ACTION_LABEL_KEYS[status])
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
    return t('orders.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('orders.errors.loadDetail')
}

function resetStatusDialogState(): void {
  pendingTargetStatus.value = null
  statusNote.value = ''
  statusError.value = null
  statusNoteError.value = null
}

async function openStatusDialog(targetStatus: OrderStatus): Promise<void> {
  if (!order.value || isLoading.value || isUpdatingStatus.value) {
    return
  }

  if (!canTransitionOrderStatus(order.value.status, targetStatus)) {
    return
  }

  previouslyFocusedElement =
    document.activeElement instanceof HTMLElement ? document.activeElement : null
  pendingTargetStatus.value = targetStatus
  statusNote.value = ''
  statusError.value = null
  statusNoteError.value = null

  await nextTick()
  dialogNoteRef.value?.focus()
}

function closeStatusDialog(): void {
  if (isUpdatingStatus.value) {
    return
  }

  resetStatusDialogState()
  previouslyFocusedElement?.focus()
  previouslyFocusedElement = null
}

function handleBackdropClick(): void {
  if (!isUpdatingStatus.value) {
    closeStatusDialog()
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (pendingTargetStatus.value === null) {
    return
  }

  if (event.key === 'Escape' && !isUpdatingStatus.value) {
    closeStatusDialog()
    return
  }

  handleDialogTabKey(event, dialogPanelRef.value)
}

async function refreshOrderSilently(orderId: number): Promise<void> {
  const requestId = ++activeRequestId

  try {
    const response = await getOrder(orderId)
    if (requestId !== activeRequestId || parsedOrderId.value !== orderId) {
      return
    }
    if (response?.order) {
      order.value = response.order
    }
  } catch {
    // Keep the existing UI error message visible if silent refresh fails
  }
}

async function confirmStatusChange(): Promise<void> {
  if (!order.value || !pendingTargetStatus.value || isUpdatingStatus.value) {
    return
  }

  const targetOrderId = order.value.id
  const currentStatus = order.value.status
  const targetStatus = pendingTargetStatus.value

  statusError.value = null
  statusNoteError.value = null

  if (!canTransitionOrderStatus(currentStatus, targetStatus)) {
    statusError.value = t('orders.validation.invalidStatusTransition')
    return
  }

  const trimmedNote = statusNote.value.trim()
  if (trimmedNote.length > MAX_STATUS_NOTE_LENGTH) {
    statusNoteError.value = t('orders.validation.notesMax')
    return
  }

  isUpdatingStatus.value = true

  try {
    const response = await updateOrderStatus(targetOrderId, {
      status: targetStatus,
      note: trimmedNote !== '' ? trimmedNote : null,
    })

    // Prevent stale or cross-route mutation from updating a different order view
    activeRequestId++
    if (parsedOrderId.value !== targetOrderId) {
      return
    }

    if (response?.order) {
      order.value = response.order
      statusSuccessMessage.value = t('orders.statusActions.updatedSuccess', {
        status: t(getOrderStatusLabelKey(response.order.status)),
      })
    }

    resetStatusDialogState()
    previouslyFocusedElement?.focus()
    previouslyFocusedElement = null
  } catch (error) {
    if (parsedOrderId.value !== targetOrderId) {
      return
    }

    if (axios.isAxiosError(error)) {
      const httpStatus = error.response?.status

      if (httpStatus === 401) {
        return
      }

      if (httpStatus === 404) {
        resetStatusDialogState()
        order.value = null
        isNotFound.value = true
        return
      }

      if (httpStatus === 403) {
        statusError.value = t('orders.errors.forbidden')
        return
      }

      if (httpStatus === 422) {
        const parsed = extractApiErrors(error, t)
        statusNoteError.value = parsed.fields.note ?? null
        statusError.value =
          parsed.fields.status ??
          parsed.general ??
          (!parsed.fields.note ? t('orders.errors.updateStatusFailed') : null)

        if (parsed.fields.status) {
          void refreshOrderSilently(targetOrderId)
        }
        return
      }

      if (httpStatus === 429 || !error.response) {
        const parsed = extractApiErrors(error, t)
        statusError.value = parsed.general ?? t('orders.errors.updateStatusFailed')
        return
      }
    }

    statusError.value = t('orders.errors.updateStatusFailed')
  } finally {
    if (parsedOrderId.value === targetOrderId) {
      isUpdatingStatus.value = false
    }
  }
}

let activeAbortController: AbortController | null = null

async function loadOrder(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  const orderId = parsedOrderId.value
  const requestId = ++activeRequestId

  isNotFound.value = false
  errorMessage.value = null
  statusSuccessMessage.value = null
  isUpdatingStatus.value = false
  resetStatusDialogState()

  if (orderId === null) {
    order.value = null
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getOrder(orderId, { signal: controller.signal })

    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.order) {
      order.value = null
      errorMessage.value = t('orders.errors.loadDetail')
      hasLoaded.value = true
      return
    }

    order.value = response.order
    trackingCodeInput.value = response.order.tracking_code ?? ''
    trackingSaveError.value = null
    trackingSaveSuccess.value = null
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
        order.value = null
        isNotFound.value = true
        hasLoaded.value = true
        return
      }
    }

    order.value = null
    errorMessage.value = resolveDetailError(error)
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

watch(
  [() => authStore.isAuthenticated, () => route.params.id],
  ([isAuthenticated]) => {
    if (isAuthenticated) {
      void loadOrder()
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
  if (copyLinkTimer !== null) {
    window.clearTimeout(copyLinkTimer)
    copyLinkTimer = null
  }
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-6xl space-y-6">
      <!-- Top Bar -->
      <PageHeader :title="t('orders.detail.title')">
        <template #actions>
          <RouterLink
            :to="{ name: 'orders' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
          >
            {{ t('orders.detail.backToOrders') }}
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
          {{ t('orders.detail.loading') }}
        </p>
        <BaseCard padding="md" class="space-y-4">
          <div class="h-7 w-48 rounded-lg bg-surface-subtle animate-pulse"></div>
          <div class="h-4 w-72 rounded bg-surface-subtle animate-pulse"></div>
        </BaseCard>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="h-40 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"></div>
          <div class="h-40 rounded-xl border border-line bg-surface-card shadow-sm animate-pulse"></div>
        </div>
      </section>

      <!-- Not Found State -->
      <EmptyState
        v-else-if="isNotFound"
        :title="t('orders.detail.notFoundTitle')"
        :description="t('orders.detail.notFoundDescription')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'orders' }"
            class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
          >
            {{ t('orders.detail.backToOrders') }}
          </RouterLink>
        </template>
      </EmptyState>

      <!-- Error State -->
      <BaseAlert v-else-if="errorMessage" variant="error">
        {{ errorMessage }}
        <template #actions>
          <BaseButton variant="secondary" size="sm" @click="loadOrder">
            {{ t('dashboard.retry') }}
          </BaseButton>
        </template>
      </BaseAlert>

      <!-- Order Content -->
      <template v-else-if="order">
        <!-- Status Update Success Banner -->
        <BaseAlert
          v-if="statusSuccessMessage"
          variant="success"
          dismissible
          :dismiss-label="t('orders.statusActions.dismissNotice')"
          @dismiss="statusSuccessMessage = null"
        >
          {{ statusSuccessMessage }}
        </BaseAlert>

        <!-- Order Header Card -->
        <BaseCard padding="md" class="space-y-5">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-3">
              <span class="text-xl font-bold text-ink-primary" dir="ltr">
                {{ order.order_number }}
              </span>
              <OrderStatusBadge :status="order.status" />
            </div>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-ink-secondary">
              <span>
                {{ t('orders.fields.createdAt') }}:
                <strong class="font-medium text-ink-primary">
                  {{ formatDateTime(order.created_at) }}
                </strong>
              </span>
              <span v-if="order.updated_at">
                {{ t('orders.fields.updatedAt') }}:
                <strong class="font-medium text-ink-primary">
                  {{ formatDateTime(order.updated_at) }}
                </strong>
              </span>
            </div>
          </div>

          <!-- Status Actions -->
          <div
            v-if="!isTerminalStatus && availableNextStatuses.length > 0"
            class="border-t border-line pt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <span class="text-xs font-medium text-ink-secondary">
              {{ t('orders.statusActions.sectionTitle') }}
            </span>

            <div class="flex flex-wrap items-center gap-2.5">
              <BaseButton
                v-for="nextStatus in availableNextStatuses"
                :key="nextStatus"
                :variant="nextStatus === 'cancelled' ? 'danger' : 'primary'"
                size="sm"
                :disabled="isUpdatingStatus"
                @click="openStatusDialog(nextStatus)"
              >
                {{ getActionLabel(nextStatus) }}
              </BaseButton>
            </div>
          </div>

          <p
            v-else-if="isTerminalStatus"
            class="border-t border-line pt-3 text-xs text-ink-muted"
          >
            {{ t('orders.statusActions.terminalNotice') }}
          </p>
        </BaseCard>

        <!-- Tracking Code & Public Customer Link -->
        <BaseCard padding="md" class="space-y-4">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('orders.tracking.sectionTitle') }}
          </h2>

          <BaseAlert
            v-if="trackingSaveSuccess"
            variant="success"
            dismissible
            :dismiss-label="t('orders.statusActions.dismissNotice')"
            @dismiss="trackingSaveSuccess = null"
          >
            {{ trackingSaveSuccess }}
          </BaseAlert>

          <BaseAlert v-if="trackingSaveError" variant="error">
            {{ trackingSaveError }}
          </BaseAlert>

          <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <!-- Tracking code edit form -->
            <form class="space-y-2.5" @submit.prevent="handleSaveTracking">
              <label for="order-tracking-code" class="block text-xs font-medium text-ink-secondary">
                {{ t('orders.tracking.trackingCodeLabel') }}
              </label>
              <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <input
                  id="order-tracking-code"
                  v-model="trackingCodeInput"
                  type="text"
                  dir="ltr"
                  maxlength="100"
                  :disabled="isSavingTracking"
                  :placeholder="t('orders.tracking.trackingCodePlaceholder')"
                  class="flex-1 rounded-lg border border-line-strong bg-surface-card px-3.5 py-2 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                  @input="trackingSaveError = null"
                />
                <BaseButton
                  type="submit"
                  variant="primary"
                  size="sm"
                  class="shrink-0"
                  :disabled="isSavingTracking"
                >
                  {{
                    isSavingTracking
                      ? t('orders.tracking.saving')
                      : t('orders.tracking.saveButton')
                  }}
                </BaseButton>
              </div>
            </form>

            <!-- Public tracking link box -->
            <div class="space-y-2.5 min-w-0">
              <div class="text-xs font-medium text-ink-secondary">
                {{ t('orders.tracking.publicLinkLabel') }}
              </div>
              <div class="rounded-lg border border-line bg-surface-subtle/60 px-3 py-2 text-xs text-ink-secondary truncate" dir="ltr">
                {{ publicTrackingUrl }}
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <BaseButton
                  type="button"
                  variant="secondary"
                  size="sm"
                  @click="copyTrackingLink"
                >
                  {{
                    linkCopied
                      ? t('orders.tracking.copiedLink')
                      : t('orders.tracking.copyLink')
                  }}
                </BaseButton>

                <RouterLink
                  :to="{ name: 'public-order-track', params: { token: order.public_token } }"
                  target="_blank"
                  class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                >
                  {{ t('orders.tracking.openPublicPage') }}
                </RouterLink>
              </div>
            </div>
          </div>

          <div
            v-if="order.shipping_address && order.shipping_address.trim() !== ''"
            class="border-t border-line pt-3.5 flex flex-col gap-1 text-sm"
          >
            <span class="text-xs font-medium text-ink-secondary">
              {{ t('orders.tracking.shippingAddressLabel') }}
            </span>
            <p class="text-sm text-ink-primary leading-relaxed">
              {{ order.shipping_address }}
            </p>
          </div>
        </BaseCard>

        <!-- Customer & Financial Summary -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Customer Info -->
          <BaseCard padding="md" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-ink-primary">
                {{ t('orders.detail.customerSection') }}
              </h2>
              <StatusBadge
                v-if="order.customer?.deleted_at"
                variant="neutral"
                :label="t('orders.detail.customerArchived')"
              />
            </div>

            <p v-if="!order.customer" class="text-sm text-ink-secondary">
              {{ t('orders.detail.customerUnavailable') }}
            </p>

            <dl v-else class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('orders.fields.customer') }}</dt>
                <dd class="font-medium text-ink-primary text-end min-w-0">{{ order.customer.name }}</dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('orders.detail.customerPhone') }}</dt>
                <dd class="text-ink-primary text-end min-w-0">
                  <span dir="ltr">{{ order.customer.phone || t('orders.detail.notProvided') }}</span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('orders.detail.customerEmail') }}</dt>
                <dd class="text-ink-primary text-end break-all min-w-0">
                  <span dir="ltr">{{ order.customer.email || t('orders.detail.notProvided') }}</span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-ink-secondary shrink-0">{{ t('orders.detail.customerAddress') }}</dt>
                <dd class="text-ink-primary text-end leading-relaxed min-w-0">
                  {{ order.customer.address || t('orders.detail.notProvided') }}
                </dd>
              </div>
            </dl>
          </BaseCard>

          <!-- Financial Summary -->
          <BaseCard padding="md" class="space-y-4">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.detail.summarySection') }}
            </h2>

            <dl class="space-y-3 text-sm">
              <div class="flex items-center justify-between gap-4">
                <dt class="text-ink-secondary">{{ t('orders.fields.subtotal') }}</dt>
                <dd class="font-medium text-ink-primary">
                  {{ formatToman(order.subtotal, t('orders.currency')) }}
                </dd>
              </div>

              <div class="flex items-center justify-between gap-4">
                <dt class="text-ink-secondary">{{ t('orders.fields.discount') }}</dt>
                <dd class="font-medium text-ink-primary">
                  {{ formatToman(order.discount, t('orders.currency')) }}
                </dd>
              </div>

              <div class="border-t border-line pt-3 flex items-center justify-between gap-4">
                <dt class="font-semibold text-ink-primary">{{ t('orders.fields.total') }}</dt>
                <dd class="text-lg font-bold text-primary-600">
                  {{ formatToman(order.total, t('orders.currency')) }}
                </dd>
              </div>
            </dl>
          </BaseCard>
        </div>

        <!-- Order Items -->
        <BaseCard padding="none" class="overflow-hidden">
          <div class="px-5 py-4 border-b border-line">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.detail.itemsSection') }}
            </h2>
          </div>

          <div v-if="orderItems.length === 0" class="px-5 py-8 text-center text-sm text-ink-secondary">
            {{ t('orders.detail.emptyItems') }}
          </div>

          <template v-else>
            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-start border-collapse">
                <thead>
                  <tr class="border-b border-line bg-surface-subtle text-xs font-medium text-ink-secondary">
                    <th scope="col" class="px-5 py-3 text-start">{{ t('orders.fields.product') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.sku') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.unitPrice') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.quantity') }}</th>
                    <th scope="col" class="px-5 py-3 text-end">{{ t('orders.fields.lineTotal') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-line text-sm">
                  <tr v-for="item in orderItems" :key="item.id">
                    <td class="px-5 py-3.5 font-medium text-ink-primary">
                      {{ item.product_name }}
                    </td>
                    <td class="px-4 py-3.5 text-ink-secondary text-start">
                      <span dir="ltr">{{ item.product_sku || '—' }}</span>
                    </td>
                    <td class="px-4 py-3.5 text-ink-primary whitespace-nowrap">
                      {{ formatToman(item.unit_price, t('orders.currency')) }}
                    </td>
                    <td class="px-4 py-3.5 text-ink-primary whitespace-nowrap">
                      {{ formatInteger(item.quantity) }}
                    </td>
                    <td class="px-5 py-3.5 font-semibold text-ink-primary text-end whitespace-nowrap">
                      {{ formatToman(item.line_total, t('orders.currency')) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile Card List -->
            <ul class="md:hidden divide-y divide-line">
              <li v-for="item in orderItems" :key="item.id" class="p-4 space-y-2 text-sm">
                <div class="flex items-start justify-between gap-2">
                  <span class="font-medium text-ink-primary">{{ item.product_name }}</span>
                  <span
                    v-if="item.product_sku"
                    dir="ltr"
                    class="rounded bg-surface-subtle px-1.5 py-0.5 text-xs text-ink-secondary shrink-0"
                  >
                    {{ item.product_sku }}
                  </span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-secondary">
                  <span>
                    {{ t('orders.fields.unitPrice') }}:
                    {{ formatToman(item.unit_price, t('orders.currency')) }}
                  </span>
                  <span>
                    {{ t('orders.fields.quantity') }}:
                    {{ formatInteger(item.quantity) }}
                  </span>
                </div>

                <div class="flex items-center justify-between pt-1 border-t border-line text-xs">
                  <span class="text-ink-secondary">{{ t('orders.fields.lineTotal') }}</span>
                  <span class="font-semibold text-ink-primary">
                    {{ formatToman(item.line_total, t('orders.currency')) }}
                  </span>
                </div>
              </li>
            </ul>
          </template>
        </BaseCard>

        <!-- Order Notes (only when non-empty) -->
        <BaseCard v-if="hasNotes" padding="md" class="space-y-2">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('orders.detail.notesSection') }}
          </h2>
          <p class="text-sm text-ink-secondary leading-relaxed whitespace-pre-line">
            {{ order.notes }}
          </p>
        </BaseCard>

        <!-- Status History -->
        <BaseCard padding="md" class="space-y-4">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('orders.detail.historySection') }}
          </h2>

          <p v-if="statusHistories.length === 0" class="text-sm text-ink-secondary">
            {{ t('orders.detail.emptyHistory') }}
          </p>

          <ol v-else class="space-y-4">
            <li
              v-for="entry in statusHistories"
              :key="entry.id"
              class="relative ps-5 border-s border-line-strong space-y-1.5"
            >
              <span
                class="absolute -start-1.5 top-1.5 h-2.5 w-2.5 rounded-full bg-primary-600 ring-4 ring-white"
              ></span>

              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                  <template v-if="entry.old_status === null">
                    <span class="font-medium text-ink-secondary">
                      {{ t('orders.detail.initialStatus') }}
                    </span>
                    <OrderStatusBadge :status="entry.new_status" />
                  </template>

                  <template v-else>
                    <OrderStatusBadge :status="entry.old_status" />
                    <span class="text-ink-muted" aria-hidden="true">←</span>
                    <OrderStatusBadge :status="entry.new_status" />
                  </template>
                </div>

                <span class="text-xs text-ink-muted">
                  {{ formatDateTime(entry.created_at) }}
                </span>
              </div>

              <div class="text-xs text-ink-secondary">
                {{
                  t('orders.detail.changedBy', {
                    name: entry.changed_by?.name ?? t('orders.detail.unknownActor'),
                  })
                }}
              </div>

              <p
                v-if="entry.note && entry.note.trim() !== ''"
                class="rounded-lg border border-line bg-surface-subtle/60 px-3 py-2 text-xs text-ink-primary leading-relaxed whitespace-pre-line"
              >
                {{ entry.note }}
              </p>
            </li>
          </ol>
        </BaseCard>
      </template>
    </div>

    <!-- Status Confirmation Dialog -->
    <div
      v-if="order && pendingTargetStatus !== null"
      class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center bg-slate-900/50 backdrop-blur-[1px] px-4 py-6"
      @click.self="handleBackdropClick"
    >
      <div
        ref="dialogPanelRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="status-dialog-title"
        aria-describedby="status-dialog-description"
        class="w-full max-w-md rounded-2xl border border-line bg-surface-card p-6 shadow-xl space-y-4 text-start"
      >
        <div class="space-y-1.5">
          <h2 id="status-dialog-title" class="text-lg font-bold text-ink-primary">
            {{
              isCancelTarget
                ? t('orders.statusActions.dialog.cancelTitle')
                : t('orders.statusActions.dialog.title')
            }}
          </h2>
          <p id="status-dialog-description" class="text-sm text-ink-secondary">
            {{ t('orders.statusActions.dialog.description') }}
          </p>
        </div>

        <BaseAlert v-if="isCancelTarget" variant="error">
          <span class="text-xs">{{ t('orders.statusActions.dialog.cancelWarning') }}</span>
        </BaseAlert>

        <div class="rounded-lg border border-line bg-surface-subtle/60 p-3.5 flex items-center justify-between gap-3 text-xs">
          <div class="space-y-1">
            <div class="text-ink-secondary">{{ t('orders.statusActions.dialog.currentStatus') }}</div>
            <OrderStatusBadge :status="order.status" />
          </div>

          <span class="text-ink-muted text-sm" aria-hidden="true">←</span>

          <div class="space-y-1 text-end">
            <div class="text-ink-secondary">{{ t('orders.statusActions.dialog.nextStatus') }}</div>
            <OrderStatusBadge :status="pendingTargetStatus" />
          </div>
        </div>

        <BaseAlert v-if="statusError" variant="error">
          <span class="text-xs">{{ statusError }}</span>
        </BaseAlert>

        <div>
          <label for="status-change-note" class="block text-xs font-medium text-ink-primary mb-1.5">
            {{ t('orders.statusActions.dialog.noteLabel') }}
          </label>
          <textarea
            id="status-change-note"
            ref="dialogNoteRef"
            v-model="statusNote"
            rows="3"
            :disabled="isUpdatingStatus"
            :aria-invalid="Boolean(statusNoteError || isNoteTooLong)"
            :aria-describedby="
              statusNoteError || isNoteTooLong ? 'status-change-note-error' : undefined
            "
            :placeholder="t('orders.statusActions.dialog.notePlaceholder')"
            class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
            :class="
              statusNoteError || isNoteTooLong
                ? 'border-red-500'
                : 'border-line-strong focus:border-primary-600'
            "
            @input="statusNoteError = null"
          ></textarea>
          <div class="mt-1 flex items-center justify-between gap-2 text-xs">
            <span v-if="statusNoteError" id="status-change-note-error" class="text-red-600">
              {{ statusNoteError }}
            </span>
            <span v-else-if="isNoteTooLong" id="status-change-note-error" class="text-red-600">
              {{ t('orders.validation.notesMax') }}
            </span>
            <span v-else></span>

            <span :class="isNoteTooLong ? 'text-red-600' : 'text-ink-muted'">
              {{
                t('orders.statusActions.dialog.charCount', {
                  count: formatInteger(trimmedNoteLength),
                  max: formatInteger(MAX_STATUS_NOTE_LENGTH),
                })
              }}
            </span>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="isUpdatingStatus"
            @click="closeStatusDialog"
          >
            {{ t('orders.statusActions.dialog.close') }}
          </BaseButton>

          <BaseButton
            :variant="isCancelTarget ? 'danger' : 'primary'"
            size="sm"
            :disabled="isUpdatingStatus"
            @click="confirmStatusChange"
          >
            {{
              isUpdatingStatus
                ? t('orders.statusActions.dialog.submitting')
                : isCancelTarget
                  ? t('orders.statusActions.dialog.confirmCancel')
                  : t('orders.statusActions.dialog.confirm')
            }}
          </BaseButton>
        </div>
      </div>
    </div>
  </DashboardLayout>
</template>
