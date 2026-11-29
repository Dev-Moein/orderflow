<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { archiveCustomer, getCustomer, restoreCustomer } from '../services/customers'
import { useAuthStore } from '../stores/auth'
import type { Customer } from '../types/customer'
import { extractApiErrors } from '../utils/authForm'
import { handleDialogTabKey } from '../utils/focusTrap'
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
const dialogCancelRef = ref<HTMLButtonElement | null>(null)
const dialogPanelRef = ref<HTMLElement | null>(null)
let previouslyFocusedElement: HTMLElement | null = null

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

async function openLifecycleDialog(action: 'archive' | 'restore'): Promise<void> {
  if (!customer.value || isLoading.value || isMutating.value) {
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
      previouslyFocusedElement?.focus()
      previouslyFocusedElement = null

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
    previouslyFocusedElement?.focus()
    previouslyFocusedElement = null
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
            {{ t('customers.detail.title') }}
          </h1>
        </div>

        <RouterLink
          :to="{ name: 'customers' }"
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors self-start sm:self-auto"
        >
          {{ t('customers.detail.backToCustomers') }}
        </RouterLink>
      </div>

      <!-- Loading Skeleton -->
      <section
        v-if="isLoading || !hasLoaded"
        class="space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('customers.detail.loading') }}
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
          {{ t('customers.detail.notFoundTitle') }}
        </h2>
        <p class="text-sm text-charcoal-400 max-w-md mx-auto">
          {{ t('customers.detail.notFoundDescription') }}
        </p>
        <div class="pt-2">
          <RouterLink
            :to="{ name: 'customers' }"
            class="inline-flex items-center rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('customers.detail.backToCustomers') }}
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
          @click="loadCustomer"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Customer Content -->
      <template v-else-if="customer">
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
            {{ t('customers.detail.dismissNotice') }}
          </button>
        </div>

        <!-- Header Card -->
        <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 sm:p-6">
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-xl font-bold text-white break-words">
                  {{ customer.name }}
                </h2>
                <span
                  class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                  :class="
                    isArchived
                      ? 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
                      : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                  "
                >
                  {{ isArchived ? t('customers.status.archived') : t('customers.status.active') }}
                </span>
              </div>
              <p class="text-sm text-accent-400" dir="ltr">
                {{ customer.phone }}
              </p>
            </div>

            <!-- Lifecycle Actions -->
            <div class="flex flex-wrap items-center gap-2.5">
              <template v-if="!isArchived">
                <RouterLink
                  :to="{ name: 'customers-edit', params: { id: customer.id } }"
                  class="rounded-lg bg-accent-600 px-4 py-2 text-xs font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
                >
                  {{ t('customers.lifecycle.editAction') }}
                </RouterLink>

                <button
                  type="button"
                  :disabled="isMutating"
                  class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-2 text-xs font-semibold text-amber-300 hover:bg-amber-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                  @click="openLifecycleDialog('archive')"
                >
                  {{ t('customers.lifecycle.archiveAction') }}
                </button>
              </template>

              <button
                v-else
                type="button"
                :disabled="isMutating"
                class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                @click="openLifecycleDialog('restore')"
              >
                {{ t('customers.lifecycle.restoreAction') }}
              </button>
            </div>
          </div>
        </section>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <!-- Basic Information -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <h3 class="text-base font-semibold text-white">
              {{ t('customers.detail.basicInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.fields.name') }}</dt>
                <dd class="font-medium text-white text-end break-words">
                  {{ customer.name }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.fields.phone') }}</dt>
                <dd class="text-charcoal-200 text-end break-all" dir="ltr">
                  {{ customer.phone }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.fields.email') }}</dt>
                <dd
                  class="text-end break-all"
                  :class="customer.email ? 'text-charcoal-200' : 'text-charcoal-500'"
                  :dir="customer.email ? 'ltr' : undefined"
                >
                  {{ displayOptional(customer.email) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.detail.address') }}</dt>
                <dd
                  class="text-end leading-relaxed break-words whitespace-pre-line"
                  :class="customer.address ? 'text-charcoal-200' : 'text-charcoal-500'"
                >
                  {{ displayOptional(customer.address) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.detail.notes') }}</dt>
                <dd
                  class="text-end leading-relaxed break-words whitespace-pre-line"
                  :class="customer.notes ? 'text-charcoal-200' : 'text-charcoal-500'"
                >
                  {{ displayOptional(customer.notes) }}
                </dd>
              </div>
            </dl>
          </section>

          <!-- Account Information -->
          <section class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 space-y-4">
            <h3 class="text-base font-semibold text-white">
              {{ t('customers.detail.accountInfoSection') }}
            </h3>

            <dl class="space-y-3 text-sm">
              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.detail.customerId') }}</dt>
                <dd class="font-medium text-white text-end">
                  {{ formatInteger(customer.id) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.fields.status') }}</dt>
                <dd class="text-end">
                  <span
                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap"
                    :class="
                      isArchived
                        ? 'border-charcoal-700 bg-charcoal-800 text-charcoal-300'
                        : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300'
                    "
                  >
                    {{ isArchived ? t('customers.status.archived') : t('customers.status.active') }}
                  </span>
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.fields.createdAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(customer.created_at) }}
                </dd>
              </div>

              <div class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.detail.updatedAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(customer.updated_at) }}
                </dd>
              </div>

              <div v-if="customer.deleted_at" class="flex items-start justify-between gap-4">
                <dt class="text-charcoal-400 shrink-0">{{ t('customers.detail.archivedAt') }}</dt>
                <dd class="text-charcoal-200 text-end">
                  {{ formatDateTime(customer.deleted_at) }}
                </dd>
              </div>
            </dl>
          </section>
        </div>
      </template>
    </div>

    <!-- Archive / Restore Confirmation Dialog -->
    <div
      v-if="customer && pendingAction !== null"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 px-4 py-6"
      @click.self="handleBackdropClick"
    >
      <div
        ref="dialogPanelRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="customer-lifecycle-dialog-title"
        class="w-full max-w-md rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 shadow-2xl space-y-4 text-start"
      >
        <div class="space-y-2">
          <h2 id="customer-lifecycle-dialog-title" class="text-lg font-bold text-white">
            {{
              pendingAction === 'archive'
                ? t('customers.lifecycle.archiveDialogTitle')
                : t('customers.lifecycle.restoreDialogTitle')
            }}
          </h2>
          <p class="text-sm text-charcoal-300 leading-relaxed">
            {{
              pendingAction === 'archive'
                ? t('customers.lifecycle.archiveDialogDescription', { name: customer.name })
                : t('customers.lifecycle.restoreDialogDescription', { name: customer.name })
            }}
          </p>
        </div>

        <div
          v-if="pendingAction === 'archive'"
          class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-200 leading-relaxed"
        >
          {{ t('customers.lifecycle.archiveDialogNote') }}
        </div>

        <div
          v-if="mutationError"
          role="alert"
          class="rounded-lg border border-red-500/30 bg-red-500/10 px-3.5 py-2.5 text-xs text-red-300"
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
            {{ t('customers.lifecycle.dialogClose') }}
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
                  ? t('customers.lifecycle.archiving')
                  : t('customers.lifecycle.restoring')
                : pendingAction === 'archive'
                  ? t('customers.lifecycle.archiveConfirm')
                  : t('customers.lifecycle.restoreConfirm')
            }}
          </button>
        </div>
      </div>
    </div>
  </DashboardLayout>
</template>
