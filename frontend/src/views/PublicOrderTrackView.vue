<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import OrderStatusBadge from '../components/OrderStatusBadge.vue'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import ShopLogo from '../components/ui/ShopLogo.vue'
import { getPublicOrder } from '../services/orders'
import type { OrderStatus, PublicOrder } from '../types/order'
import { formatDateTime, formatInteger, formatToman } from '../utils/formatters'
import { getOrderStatusLabelKey } from '../utils/orderStatus'

const PROGRESS_STEPS: readonly Exclude<OrderStatus, 'cancelled'>[] = [
  'pending',
  'confirmed',
  'processing',
  'shipped',
  'delivered',
]

const { t } = useI18n()
const route = useRoute()

const order = ref<PublicOrder | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const isNotFound = ref(false)
const errorMessage = ref<string | null>(null)
const trackingCopied = ref(false)

let activeRequestId = 0
let activeAbortController: AbortController | null = null
let copyResetTimer: number | null = null

const publicToken = computed(() => {
  const raw = route.params.token
  return typeof raw === 'string' ? raw.trim() : ''
})

const currentStepIndex = computed(() => {
  if (!order.value || order.value.status === 'cancelled') {
    return -1
  }
  return PROGRESS_STEPS.indexOf(order.value.status)
})

const displayDate = computed(() => {
  if (!order.value) {
    return '—'
  }
  return order.value.jalali_date || formatDateTime(order.value.created_at)
})

async function loadPublicOrder(): Promise<void> {
  const token = publicToken.value
  const requestId = ++activeRequestId

  activeAbortController?.abort()
  const controller = new AbortController()
  activeAbortController = controller

  order.value = null
  isNotFound.value = false
  errorMessage.value = null

  if (!token || !/^[A-Za-z0-9_-]{16,64}$/.test(token)) {
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getPublicOrder(token, { signal: controller.signal })
    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.order) {
      errorMessage.value = t('orders.publicTrack.loadError')
      hasLoaded.value = true
      return
    }

    order.value = response.order
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId || axios.isCancel(error)) {
      return
    }

    if (axios.isAxiosError(error) && error.response?.status === 404) {
      isNotFound.value = true
      hasLoaded.value = true
      return
    }

    errorMessage.value =
      axios.isAxiosError(error) && !error.response
        ? t('errors.network')
        : t('orders.publicTrack.loadError')
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

async function copyTrackingCode(): Promise<void> {
  const code = order.value?.tracking_code
  if (!code || !navigator.clipboard?.writeText) {
    return
  }

  try {
    await navigator.clipboard.writeText(code)
    trackingCopied.value = true
    if (copyResetTimer !== null) {
      window.clearTimeout(copyResetTimer)
    }
    copyResetTimer = window.setTimeout(() => {
      trackingCopied.value = false
      copyResetTimer = null
    }, 2500)
  } catch {
    // Ignore clipboard permission denials
  }
}

function printInvoice(): void {
  window.print()
}

watch(
  publicToken,
  () => {
    void loadPublicOrder()
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  activeRequestId++
  activeAbortController?.abort()
  activeAbortController = null
  if (copyResetTimer !== null) {
    window.clearTimeout(copyResetTimer)
    copyResetTimer = null
  }
})
</script>

<template>
  <div dir="rtl" class="min-h-screen bg-surface-canvas text-ink-primary py-6 px-4 sm:py-10 sm:px-6 print:bg-white print:p-0">
    <div class="mx-auto max-w-3xl space-y-6">
      <!-- Top Brand Header -->
      <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-3 min-w-0">
          <ShopLogo
            :logo-url="order?.logo_url"
            :shop-name="order?.shop_name"
            size="md"
          />
          <div class="min-w-0">
            <p class="text-xs font-medium text-primary-700">
              {{ t('orders.publicTrack.pageTitle') }}
            </p>
            <h1 class="mt-0.5 text-xl sm:text-2xl font-bold text-ink-primary break-words">
              {{ order?.shop_name || 'OrderFlow' }}
            </h1>
          </div>
        </div>

        <BaseButton
          v-if="order"
          variant="secondary"
          size="sm"
          class="self-start sm:self-auto print:hidden"
          @click="printInvoice"
        >
          {{ t('orders.publicTrack.printPdf') }}
        </BaseButton>
      </header>

      <!-- Loading -->
      <BaseCard v-if="isLoading || !hasLoaded" aria-busy="true" class="space-y-4">
        <p class="text-sm text-ink-secondary">
          {{ t('orders.publicTrack.loading') }}
        </p>
        <LoadingSkeleton :rows="4" />
      </BaseCard>

      <!-- Not Found -->
      <BaseCard v-else-if="isNotFound">
        <EmptyState
          :title="t('orders.publicTrack.notFoundTitle')"
          :description="t('orders.publicTrack.notFoundDescription')"
        />
      </BaseCard>

      <!-- Error -->
      <BaseAlert v-else-if="errorMessage" variant="error">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <span>{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="self-start sm:self-auto"
            @click="loadPublicOrder"
          >
            {{ t('orders.publicTrack.retry') }}
          </BaseButton>
        </div>
      </BaseAlert>

      <!-- Public Invoice & Tracking Content -->
      <template v-else-if="order">
        <!-- Summary Card -->
        <BaseCard padding="md" class="space-y-5">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-3">
              <span class="text-lg sm:text-xl font-bold text-ink-primary" dir="ltr">
                {{ order.order_number }}
              </span>
              <OrderStatusBadge :status="order.status" />
            </div>

            <div class="text-xs text-ink-secondary">
              {{ t('orders.publicTrack.orderDate') }}:
              <strong class="font-semibold text-ink-primary">{{ displayDate }}</strong>
            </div>
          </div>

          <!-- Progress Stepper or Cancelled Notice -->
          <div v-if="order.status === 'cancelled'" class="pt-2 border-t border-line">
            <BaseAlert variant="error">
              <div class="space-y-1">
                <p class="text-sm font-semibold">
                  {{ t('orders.publicTrack.cancelledTitle') }}
                </p>
                <p class="text-xs">
                  {{ t('orders.publicTrack.cancelledDescription') }}
                </p>
              </div>
            </BaseAlert>
          </div>

          <div v-else class="pt-3 border-t border-line space-y-3">
            <h2 class="text-xs font-semibold text-ink-secondary">
              {{ t('orders.publicTrack.progressTitle') }}
            </h2>

            <ol class="grid grid-cols-1 gap-2.5 sm:grid-cols-5">
              <li
                v-for="(step, idx) in PROGRESS_STEPS"
                :key="step"
                class="flex items-center gap-2.5 sm:flex-col sm:items-start sm:gap-2 rounded-xl border p-2.5 transition-colors"
                :class="
                  idx <= currentStepIndex
                    ? 'border-primary-200 bg-primary-50/70'
                    : 'border-line bg-surface-subtle/40'
                "
              >
                <span
                  class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                  :class="
                    idx < currentStepIndex
                      ? 'bg-primary-600 text-white'
                      : idx === currentStepIndex
                        ? 'bg-primary-600 text-white ring-4 ring-primary-100'
                        : 'bg-surface-card border border-line-strong text-ink-muted'
                  "
                >
                  {{ formatInteger(idx + 1) }}
                </span>
                <span
                  class="text-xs font-medium leading-snug"
                  :class="idx <= currentStepIndex ? 'text-primary-800' : 'text-ink-muted'"
                >
                  {{ t(getOrderStatusLabelKey(step)) }}
                </span>
              </li>
            </ol>
          </div>

          <!-- Tracking Code Box -->
          <div class="pt-3 border-t border-line flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0 space-y-1">
              <div class="text-xs font-medium text-ink-secondary">
                {{ t('orders.publicTrack.trackingCodeTitle') }}
              </div>
              <div
                v-if="order.tracking_code"
                class="text-sm font-bold text-ink-primary break-all"
                dir="ltr"
              >
                {{ order.tracking_code }}
              </div>
              <div v-else class="text-xs text-ink-muted">
                {{ t('orders.publicTrack.trackingPending') }}
              </div>
            </div>

            <BaseButton
              v-if="order.tracking_code"
              variant="secondary"
              size="sm"
              class="self-start sm:self-auto shrink-0 print:hidden"
              @click="copyTrackingCode"
            >
              {{
                trackingCopied
                  ? t('orders.publicTrack.copiedTrackingCode')
                  : t('orders.publicTrack.copyTrackingCode')
              }}
            </BaseButton>
          </div>
        </BaseCard>

        <!-- Invoice Card -->
        <BaseCard padding="none" class="overflow-hidden">
          <div class="px-5 py-4 border-b border-line">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.publicTrack.invoiceTitle') }}
            </h2>
          </div>

          <!-- Desktop Table -->
          <div class="hidden sm:block overflow-x-auto">
            <table class="w-full text-start border-collapse">
              <thead>
                <tr class="border-b border-line bg-surface-subtle text-xs font-medium text-ink-secondary">
                  <th scope="col" class="px-5 py-3 text-start">{{ t('orders.fields.product') }}</th>
                  <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.unitPrice') }}</th>
                  <th scope="col" class="px-4 py-3 text-start">{{ t('orders.fields.quantity') }}</th>
                  <th scope="col" class="px-5 py-3 text-end">{{ t('orders.fields.lineTotal') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line text-sm">
                <tr v-for="(item, idx) in order.items" :key="`${item.product_name}-${idx}`">
                  <td class="px-5 py-3.5">
                    <div class="font-medium text-ink-primary">{{ item.product_name }}</div>
                    <div v-if="item.product_sku" class="text-xs text-ink-muted mt-0.5">
                      <span dir="ltr">{{ item.product_sku }}</span>
                    </div>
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

          <!-- Mobile Items List -->
          <ul class="sm:hidden divide-y divide-line">
            <li
              v-for="(item, idx) in order.items"
              :key="`${item.product_name}-m-${idx}`"
              class="p-4 space-y-2 text-sm"
            >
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
              <div class="flex items-center justify-between text-xs text-ink-secondary">
                <span>
                  {{ formatToman(item.unit_price, t('orders.currency')) }} × {{ formatInteger(item.quantity) }}
                </span>
                <span class="font-semibold text-ink-primary">
                  {{ formatToman(item.line_total, t('orders.currency')) }}
                </span>
              </div>
            </li>
          </ul>

          <!-- Financial Totals -->
          <div class="border-t border-line bg-surface-subtle/50 px-5 py-4 space-y-2 text-sm">
            <div class="flex items-center justify-between gap-4">
              <span class="text-ink-secondary">{{ t('orders.fields.subtotal') }}</span>
              <span class="font-medium text-ink-primary">
                {{ formatToman(order.subtotal, t('orders.currency')) }}
              </span>
            </div>
            <div class="flex items-center justify-between gap-4">
              <span class="text-ink-secondary">{{ t('orders.fields.discount') }}</span>
              <span class="font-medium text-ink-primary">
                {{ formatToman(order.discount, t('orders.currency')) }}
              </span>
            </div>
            <div class="border-t border-line pt-2.5 flex items-center justify-between gap-4">
              <span class="font-semibold text-ink-primary">{{ t('orders.fields.total') }}</span>
              <span class="text-lg font-bold text-primary-600">
                {{ formatToman(order.total, t('orders.currency')) }}
              </span>
            </div>
          </div>
        </BaseCard>

        <footer class="text-center text-xs text-ink-muted pb-4">
          {{ t('orders.publicTrack.poweredBy') }}
        </footer>
      </template>
    </div>
  </div>
</template>
