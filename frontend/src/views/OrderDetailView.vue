<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { getOrder, updateOrderStatus } from '../services/orders'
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
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-5xl space-y-6">
      <!-- Top Bar -->
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('orders.detail.title') }}
          </h1>
        </div>

        <RouterLink
          :to="{ name: 'orders' }"
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors self-start sm:self-auto"
        >
          {{ t('orders.detail.backToOrders') }}
        </RouterLink>
      </div>

      <!-- Loading Skeleton -->
      <section
        v-if="isLoading || !hasLoaded"
        class="space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('orders.detail.loading') }}
        </p>
        <div class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 space-y-4">
          <div class="h-7 w-48 rounded-lg bg-charcoal-800/70 animate-pulse"></div>
          <div class="h-4 w-72 rounded bg-charcoal-800/50 animate-pulse"></div>
        </div>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="h-40 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"></div>
          <div class="h-40 rounded-xl border border-charcoal-800 bg-charcoal-900 animate-pulse"></div>
        </div>
      </section>

      <!-- Not Found State -->
      <section
        v-else-if="isNotFound"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 px-6 py-12 text-center space-y-4"
      >
        <h2 class="text-lg font-semibold text-white">
          {{ t('orders.detail.notFoundTitle') }}
        </h2>
        <p class="text-sm text-charcoal-400 max-w-md mx-auto">
          {{ t('orders.detail.notFoundDescription') }}
        </p>
        <div class="pt-2">
          <RouterLink
            :to="{ name: 'orders' }"
            class="inline-flex items-center rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('orders.detail.backToOrders') }}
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
          @click="loadOrder"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Order Content -->
      <template v-else-if="order">
        <!-- Status Update Success Banner -->
        <div
          v-if="statusSuccessMessage"
          role="status"
          class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 flex items-center justify-between gap-3 text-sm text-emerald-300"
        >
          <span>{{ statusSuccessMessage }}</span>
          <button
            type="button"
            class="rounded-lg border border-emerald-500/30 px-2.5 py-1 text-xs font-medium text-emerald-200 hover:bg-emerald-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
            @click="statusSuccessMessage = null"
          >
            {{ t('orders.statusActions.dismissNotice') }}
          </button>
        </div>

        <!-- Order Header Card -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 sm:p-6 space-y-5">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-3">
              <span class="text-xl font-bold text-white" dir="ltr">
                {{ order.order_number }}
              </span>
              <OrderStatusBadge :status="order.status" />
            </div>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-charcoal-400">
              <span>
                {{ t('orders.fields.createdAt') }}:
                <strong class="font-medium text-charcoal-200">
                  {{ formatDateTime(order.created_at) }}
                </strong>
              </span>
              <span v-if="order.updated_at">
                {{ t('orders.fields.updatedAt') }}:
                <strong class="font-medium text-charcoal-200">
                  {{ formatDateTime(order.updated_at) }}
                </strong>
              </span>
            </div>
          </div>

          <!-- Status Actions -->
          <div
            v-if="!isTerminalStatus && availableNextStatuses.length > 0"
            class="border-t border-charcoal-800 pt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <span class="text-xs font-medium text-charcoal-400">
              {{ t('orders.statusActions.sectionTitle') }}
            </span>

            <div class="flex flex-wrap items-center gap-2.5">
              <button
                v-for="nextStatus in availableNextStatuses"
                :key="nextStatus"
                type="button"
                :disabled="isUpdatingStatus"
                class="rounded-lg px-4 py-2 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 disabled:opacity-50 disabled:cursor-not-allowed"
                :class="
                  nextStatus === 'cancelled'
                    ? 'border border-red-500/40 bg-red-500/10 text-red-300 hover:bg-red-500/20 focus-visible:ring-red-400'
                    : 'bg-accent-600 text-white hover:bg-accent-500 focus-visible:ring-accent-400'
                "
                @click="openStatusDialog(nextStatus)"
              >
                {{ getActionLabel(nextStatus) }}
              </button>
            </div>
          </div>

          <p
            v-else-if="isTerminalStatus"
            class="border-t border-charcoal-800 pt-3 text-xs text-charcoal-400"
          >
            {{ t('orders.statusActions.terminalNotice') }}
          </p>
        </section>

        <!-- Customer & Financial Summary -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Customer Info -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-base font-semibold text-white">
                {{ t('orders.detail.customerSection') }}
              </h2>
              <span
                v-if="order.customer?.deleted_at"
                class="rounded-full border border-charcoal-700 bg-charcoal-800 px-2.5 py-0.5 text-[11px] font-medium text-charcoal-300"
              >
                {{ t('orders.detail.customerArchived') }}
              </span>
            </div>

            <p v-if="!order.customer" class="text-sm text-charcoal-400">
              {{ t('orders.detail.customerUnavailable') }}
            </p>

            <dl v-else class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('orders.fields.customer') }}</dt>
                <dd class="font-medium text-white text-end">{{ order.customer.name }}</dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('orders.detail.customerPhone') }}</dt>
                <dd class="text-charcoal-200 text-end" dir="ltr">
                  {{ order.customer.phone || t('orders.detail.notProvided') }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('orders.detail.customerEmail') }}</dt>
                <dd class="text-charcoal-200 text-end break-all" dir="ltr">
                  {{ order.customer.email || t('orders.detail.notProvided') }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('orders.detail.customerAddress') }}</dt>
                <dd class="text-charcoal-200 text-end leading-relaxed">
                  {{ order.customer.address || t('orders.detail.notProvided') }}
                </dd>
              </div>
            </dl>
          </section>

          <!-- Financial Summary -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <h2 class="text-base font-semibold text-white">
              {{ t('orders.detail.summarySection') }}
            </h2>

            <dl class="space-y-3 text-sm">
              <div class="flex items-center justify-between gap-4">
                <dt class="text-charcoal-400">{{ t('orders.fields.subtotal') }}</dt>
                <dd class="font-medium text-white">
                  {{ formatToman(order.subtotal, t('orders.currency')) }}
                </dd>
              </div>

              <div class="flex items-center justify-between gap-4">
                <dt class="text-charcoal-400">{{ t('orders.fields.discount') }}</dt>
                <dd class="font-medium text-charcoal-200">
                  {{ formatToman(order.discount, t('orders.currency')) }}
                </dd>
              </div>

              <div class="border-t border-charcoal-800 pt-3 flex items-center justify-between gap-4">
                <dt class="font-semibold text-charcoal-200">{{ t('orders.fields.total') }}</dt>
                <dd class="text-lg font-bold text-accent-400">
                  {{ formatToman(order.total, t('orders.currency')) }}
                </dd>
              </div>
            </dl>
          </section>
        </div>

        <!-- Order Items -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 overflow-hidden">
          <div class="px-5 py-4 border-b border-charcoal-800">
            <h2 class="text-base font-semibold text-white">
              {{ t('orders.detail.itemsSection') }}
            </h2>
          </div>

          <div v-if="orderItems.length === 0" class="px-5 py-8 text-center text-sm text-charcoal-400">
            {{ t('orders.detail.emptyItems') }}
          </div>

          <template v-else>
            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-start border-collapse">
                <thead>
                  <tr class="border-b border-charcoal-800 bg-charcoal-950/60 text-xs font-medium text-charcoal-400">
                    <th class="px-5 py-3 text-start">{{ t('orders.fields.product') }}</th>
                    <th class="px-4 py-3 text-start">{{ t('orders.fields.sku') }}</th>
                    <th class="px-4 py-3 text-start">{{ t('orders.fields.unitPrice') }}</th>
                    <th class="px-4 py-3 text-start">{{ t('orders.fields.quantity') }}</th>
                    <th class="px-5 py-3 text-end">{{ t('orders.fields.lineTotal') }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-charcoal-800 text-sm">
                  <tr v-for="item in orderItems" :key="item.id">
                    <td class="px-5 py-3.5 font-medium text-white">
                      {{ item.product_name }}
                    </td>
                    <td class="px-4 py-3.5 text-charcoal-400" dir="ltr">
                      {{ item.product_sku || '—' }}
                    </td>
                    <td class="px-4 py-3.5 text-charcoal-200 whitespace-nowrap">
                      {{ formatToman(item.unit_price, t('orders.currency')) }}
                    </td>
                    <td class="px-4 py-3.5 text-charcoal-200 whitespace-nowrap">
                      {{ formatInteger(item.quantity) }}
                    </td>
                    <td class="px-5 py-3.5 font-semibold text-white text-end whitespace-nowrap">
                      {{ formatToman(item.line_total, t('orders.currency')) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Mobile Card List -->
            <ul class="md:hidden divide-y divide-charcoal-800">
              <li v-for="item in orderItems" :key="item.id" class="p-4 space-y-2 text-sm">
                <div class="flex items-start justify-between gap-2">
                  <span class="font-medium text-white">{{ item.product_name }}</span>
                  <span
                    v-if="item.product_sku"
                    dir="ltr"
                    class="rounded bg-charcoal-800 px-1.5 py-0.5 text-[11px] text-charcoal-300 shrink-0"
                  >
                    {{ item.product_sku }}
                  </span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-charcoal-300">
                  <span>
                    {{ t('orders.fields.unitPrice') }}:
                    {{ formatToman(item.unit_price, t('orders.currency')) }}
                  </span>
                  <span>
                    {{ t('orders.fields.quantity') }}:
                    {{ formatInteger(item.quantity) }}
                  </span>
                </div>

                <div class="flex items-center justify-between pt-1 border-t border-charcoal-800/60 text-xs">
                  <span class="text-charcoal-400">{{ t('orders.fields.lineTotal') }}</span>
                  <span class="font-semibold text-white">
                    {{ formatToman(item.line_total, t('orders.currency')) }}
                  </span>
                </div>
              </li>
            </ul>
          </template>
        </section>

        <!-- Order Notes (only when non-empty) -->
        <section
          v-if="hasNotes"
          class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-2"
        >
          <h2 class="text-base font-semibold text-white">
            {{ t('orders.detail.notesSection') }}
          </h2>
          <p class="text-sm text-charcoal-200 leading-relaxed whitespace-pre-line">
            {{ order.notes }}
          </p>
        </section>

        <!-- Status History -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
          <h2 class="text-base font-semibold text-white">
            {{ t('orders.detail.historySection') }}
          </h2>

          <p v-if="statusHistories.length === 0" class="text-sm text-charcoal-400">
            {{ t('orders.detail.emptyHistory') }}
          </p>

          <ol v-else class="space-y-4">
            <li
              v-for="entry in statusHistories"
              :key="entry.id"
              class="relative ps-5 border-s border-charcoal-700 space-y-1.5"
            >
              <span
                class="absolute -start-1.5 top-1.5 h-2.5 w-2.5 rounded-full bg-accent-500 ring-4 ring-charcoal-900"
              ></span>

              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                  <template v-if="entry.old_status === null">
                    <span class="font-medium text-charcoal-300">
                      {{ t('orders.detail.initialStatus') }}
                    </span>
                    <OrderStatusBadge :status="entry.new_status" />
                  </template>

                  <template v-else>
                    <OrderStatusBadge :status="entry.old_status" />
                    <span class="text-charcoal-500" aria-hidden="true">←</span>
                    <OrderStatusBadge :status="entry.new_status" />
                  </template>
                </div>

                <span class="text-xs text-charcoal-400">
                  {{ formatDateTime(entry.created_at) }}
                </span>
              </div>

              <div class="text-xs text-charcoal-400">
                {{
                  t('orders.detail.changedBy', {
                    name: entry.changed_by?.name ?? t('orders.detail.unknownActor'),
                  })
                }}
              </div>

              <p
                v-if="entry.note && entry.note.trim() !== ''"
                class="rounded-lg border border-charcoal-800 bg-charcoal-950/60 px-3 py-2 text-xs text-charcoal-200 leading-relaxed whitespace-pre-line"
              >
                {{ entry.note }}
              </p>
            </li>
          </ol>
        </section>
      </template>
    </div>

    <!-- Status Confirmation Dialog -->
    <div
      v-if="order && pendingTargetStatus !== null"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 px-4 py-6"
      @click.self="handleBackdropClick"
    >
      <div
        ref="dialogPanelRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="status-dialog-title"
        class="w-full max-w-md rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 shadow-2xl space-y-4 text-start"
      >
        <div class="space-y-1.5">
          <h2 id="status-dialog-title" class="text-lg font-bold text-white">
            {{
              isCancelTarget
                ? t('orders.statusActions.dialog.cancelTitle')
                : t('orders.statusActions.dialog.title')
            }}
          </h2>
          <p class="text-sm text-charcoal-300">
            {{ t('orders.statusActions.dialog.description') }}
          </p>
        </div>

        <div
          v-if="isCancelTarget"
          role="alert"
          class="rounded-lg border border-red-500/30 bg-red-500/10 px-3.5 py-2.5 text-xs text-red-300 leading-relaxed"
        >
          {{ t('orders.statusActions.dialog.cancelWarning') }}
        </div>

        <div class="rounded-lg border border-charcoal-800 bg-charcoal-950/60 p-3.5 flex items-center justify-between gap-3 text-xs">
          <div class="space-y-1">
            <div class="text-charcoal-400">{{ t('orders.statusActions.dialog.currentStatus') }}</div>
            <OrderStatusBadge :status="order.status" />
          </div>

          <span class="text-charcoal-500 text-sm" aria-hidden="true">←</span>

          <div class="space-y-1 text-end">
            <div class="text-charcoal-400">{{ t('orders.statusActions.dialog.nextStatus') }}</div>
            <OrderStatusBadge :status="pendingTargetStatus" />
          </div>
        </div>

        <div
          v-if="statusError"
          role="alert"
          class="rounded-lg border border-red-500/30 bg-red-500/10 px-3.5 py-2.5 text-xs text-red-300"
        >
          {{ statusError }}
        </div>

        <div>
          <label for="status-change-note" class="block text-xs font-medium text-charcoal-200 mb-1.5">
            {{ t('orders.statusActions.dialog.noteLabel') }}
          </label>
          <textarea
            id="status-change-note"
            ref="dialogNoteRef"
            v-model="statusNote"
            rows="3"
            :disabled="isUpdatingStatus"
            :placeholder="t('orders.statusActions.dialog.notePlaceholder')"
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
            :class="
              statusNoteError || isNoteTooLong
                ? 'border-red-500/70'
                : 'border-charcoal-700 focus:border-accent-500'
            "
            @input="statusNoteError = null"
          ></textarea>
          <div class="mt-1 flex items-center justify-between gap-2 text-[11px]">
            <span v-if="statusNoteError" class="text-red-400">
              {{ statusNoteError }}
            </span>
            <span v-else-if="isNoteTooLong" class="text-red-400">
              {{ t('orders.validation.notesMax') }}
            </span>
            <span v-else></span>

            <span :class="isNoteTooLong ? 'text-red-400' : 'text-charcoal-400'">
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
          <button
            type="button"
            :disabled="isUpdatingStatus"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-xs font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 transition-colors"
            @click="closeStatusDialog"
          >
            {{ t('orders.statusActions.dialog.close') }}
          </button>

          <button
            type="button"
            :disabled="isUpdatingStatus"
            class="rounded-lg px-4 py-2 text-xs font-semibold text-white focus-visible:outline-none focus-visible:ring-2 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            :class="
              isCancelTarget
                ? 'bg-red-600 hover:bg-red-500 focus-visible:ring-red-400'
                : 'bg-accent-600 hover:bg-accent-500 focus-visible:ring-accent-400'
            "
            @click="confirmStatusChange"
          >
            {{
              isUpdatingStatus
                ? t('orders.statusActions.dialog.submitting')
                : isCancelTarget
                  ? t('orders.statusActions.dialog.confirmCancel')
                  : t('orders.statusActions.dialog.confirm')
            }}
          </button>
        </div>
      </div>
    </div>
  </DashboardLayout>
</template>
