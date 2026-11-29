<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { getCustomer, updateCustomer } from '../services/customers'
import { useAuthStore } from '../stores/auth'
import type { Customer } from '../types/customer'
import { extractApiErrors } from '../utils/authForm'
import {
  buildCustomerPayload,
  validateCustomerForm,
} from '../utils/customerForm'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const customer = ref<Customer | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const isNotFound = ref(false)
const loadError = ref<string | null>(null)

const form = reactive({
  name: '',
  phone: '',
  email: '',
  address: '',
  notes: '',
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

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

function clearFormErrors(): void {
  generalError.value = null
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

function clearFieldError(field: string): void {
  delete fieldErrors[field]
}

function populateForm(data: Customer): void {
  form.name = data.name
  form.phone = data.phone
  form.email = data.email ?? ''
  form.address = data.address ?? ''
  form.notes = data.notes ?? ''
}

function resolveLoadError(error: unknown): string {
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

async function loadCustomer(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  const customerId = parsedCustomerId.value
  const requestId = ++activeRequestId

  customer.value = null
  isNotFound.value = false
  loadError.value = null
  clearFormErrors()

  if (customerId === null) {
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getCustomer(customerId)

    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.customer) {
      loadError.value = t('customers.errors.loadDetail')
      hasLoaded.value = true
      return
    }

    customer.value = response.customer
    populateForm(response.customer)
    hasLoaded.value = true
  } catch (error) {
    if (requestId !== activeRequestId) {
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

    loadError.value = resolveLoadError(error)
    hasLoaded.value = true
  } finally {
    if (requestId === activeRequestId) {
      isLoading.value = false
    }
  }
}

async function handleSubmit(): Promise<void> {
  if (!customer.value || isArchived.value || isSubmitting.value) {
    return
  }

  clearFormErrors()
  const validationErrors = validateCustomerForm(form, t)
  if (Object.keys(validationErrors).length > 0) {
    Object.assign(fieldErrors, validationErrors)
    return
  }

  const targetId = customer.value.id
  isSubmitting.value = true

  try {
    const response = await updateCustomer(targetId, buildCustomerPayload(form))

    if (parsedCustomerId.value !== targetId) {
      return
    }

    await router.replace({
      name: 'customers-show',
      params: { id: response?.customer?.id ?? targetId },
      query: { updated: '1' },
    })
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
        customer.value = null
        isNotFound.value = true
        return
      }

      if (status === 403) {
        generalError.value = t('customers.errors.forbidden')
        return
      }

      if (status === 422 || status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t, ['name', 'phone', 'email', 'address', 'notes'])
        generalError.value = parsed.general
        Object.assign(fieldErrors, parsed.fields)
        return
      }
    }

    generalError.value = t('customers.errors.updateFailed')
  } finally {
    isSubmitting.value = false
  }
}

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
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-2xl space-y-6">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('customers.edit.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('customers.edit.subtitle') }}
          </p>
        </div>

        <RouterLink
          :to="
            parsedCustomerId
              ? { name: 'customers-show', params: { id: parsedCustomerId } }
              : { name: 'customers' }
          "
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors shrink-0 self-start sm:self-auto"
        >
          {{
            parsedCustomerId
              ? t('customers.edit.backToDetail')
              : t('customers.detail.backToCustomers')
          }}
        </RouterLink>
      </div>

      <!-- Loading Skeleton -->
      <section
        v-if="isLoading || !hasLoaded"
        class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-6 space-y-4"
        aria-busy="true"
      >
        <p class="text-sm text-charcoal-400">
          {{ t('customers.detail.loading') }}
        </p>
        <div class="space-y-3">
          <div class="h-10 rounded-lg bg-charcoal-800/70 animate-pulse"></div>
          <div class="h-10 rounded-lg bg-charcoal-800/60 animate-pulse"></div>
          <div class="h-20 rounded-lg bg-charcoal-800/50 animate-pulse"></div>
        </div>
      </section>

      <!-- Not Found -->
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

      <!-- Load Error -->
      <div
        v-else-if="loadError"
        role="alert"
        class="rounded-xl border border-red-500/30 bg-red-500/10 p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-sm text-red-300">
          {{ loadError }}
        </p>
        <button
          type="button"
          class="self-start sm:self-auto rounded-lg border border-red-500/30 bg-red-500/15 px-3.5 py-1.5 text-xs font-medium text-red-200 hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400 transition-colors"
          @click="loadCustomer"
        >
          {{ t('dashboard.retry') }}
        </button>
      </div>

      <!-- Archived Customer Blocked -->
      <section
        v-else-if="customer && isArchived"
        class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-6 space-y-4"
      >
        <h2 class="text-base font-semibold text-amber-200">
          {{ t('customers.edit.archivedBlockedTitle') }}
        </h2>
        <p class="text-sm text-amber-100/80 leading-relaxed">
          {{ t('customers.edit.archivedBlockedDescription') }}
        </p>
        <div class="flex flex-wrap items-center gap-3 pt-1">
          <RouterLink
            :to="{ name: 'customers-show', params: { id: customer.id } }"
            class="rounded-lg bg-accent-600 px-4 py-2 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 transition-colors"
          >
            {{ t('customers.edit.backToDetail') }}
          </RouterLink>
          <RouterLink
            :to="{ name: 'customers' }"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white transition-colors"
          >
            {{ t('customers.detail.backToCustomers') }}
          </RouterLink>
        </div>
      </section>

      <!-- Edit Form -->
      <template v-else-if="customer">
        <div
          v-if="generalError"
          role="alert"
          class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300"
        >
          {{ generalError }}
        </div>

        <form
          class="rounded-xl border border-charcoal-800 bg-charcoal-900 p-5 sm:p-6 space-y-5"
          novalidate
          @submit.prevent="handleSubmit"
        >
          <h2 class="text-base font-semibold text-white">
            {{ t('customers.create.formTitle') }}
          </h2>

          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label for="edit-customer-name" class="block text-xs font-medium text-charcoal-200 mb-1.5">
                {{ t('customers.fields.name') }}
                <span class="text-red-400" aria-hidden="true">*</span>
              </label>
              <input
                id="edit-customer-name"
                v-model="form.name"
                type="text"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.name)"
                :aria-describedby="fieldErrors.name ? 'edit-customer-name-error' : undefined"
                :placeholder="t('customers.create.namePlaceholder')"
                class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
                :class="fieldErrors.name ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
                @input="clearFieldError('name')"
              />
              <p v-if="fieldErrors.name" id="edit-customer-name-error" class="mt-1.5 text-xs text-red-400">
                {{ fieldErrors.name }}
              </p>
            </div>

            <div>
              <label for="edit-customer-phone" class="block text-xs font-medium text-charcoal-200 mb-1.5">
                {{ t('customers.fields.phone') }}
                <span class="text-red-400" aria-hidden="true">*</span>
              </label>
              <input
                id="edit-customer-phone"
                v-model="form.phone"
                type="text"
                dir="ltr"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.phone)"
                :aria-describedby="fieldErrors.phone ? 'edit-customer-phone-error' : undefined"
                :placeholder="t('customers.create.phonePlaceholder')"
                class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
                :class="fieldErrors.phone ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
                @input="clearFieldError('phone')"
              />
              <p v-if="fieldErrors.phone" id="edit-customer-phone-error" class="mt-1.5 text-xs text-red-400">
                {{ fieldErrors.phone }}
              </p>
            </div>
          </div>

          <div>
            <label for="edit-customer-email" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('customers.create.emailLabel') }}
            </label>
            <input
              id="edit-customer-email"
              v-model="form.email"
              type="email"
              dir="ltr"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.email)"
              :aria-describedby="fieldErrors.email ? 'edit-customer-email-error' : undefined"
              :placeholder="t('customers.create.emailPlaceholder')"
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
              :class="fieldErrors.email ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('email')"
            />
            <p v-if="fieldErrors.email" id="edit-customer-email-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.email }}
            </p>
          </div>

          <div>
            <label for="edit-customer-address" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('customers.create.addressLabel') }}
            </label>
            <textarea
              id="edit-customer-address"
              v-model="form.address"
              rows="2"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.address)"
              :aria-describedby="fieldErrors.address ? 'edit-customer-address-error' : undefined"
              :placeholder="t('customers.create.addressPlaceholder')"
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
              :class="fieldErrors.address ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('address')"
            ></textarea>
            <p v-if="fieldErrors.address" id="edit-customer-address-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.address }}
            </p>
          </div>

          <div>
            <label for="edit-customer-notes" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('customers.create.notesLabel') }}
            </label>
            <textarea
              id="edit-customer-notes"
              v-model="form.notes"
              rows="3"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.notes)"
              :aria-describedby="fieldErrors.notes ? 'edit-customer-notes-error' : undefined"
              :placeholder="t('customers.create.notesPlaceholder')"
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
              :class="fieldErrors.notes ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('notes')"
            ></textarea>
            <p v-if="fieldErrors.notes" id="edit-customer-notes-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.notes }}
            </p>
          </div>

          <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-charcoal-800">
            <RouterLink
              :to="{ name: 'customers-show', params: { id: customer.id } }"
              class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2.5 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
            >
              {{ t('customers.edit.cancel') }}
            </RouterLink>

            <button
              type="submit"
              :disabled="isSubmitting"
              class="rounded-lg bg-accent-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
              {{ isSubmitting ? t('customers.edit.submitting') : t('customers.edit.submitButton') }}
            </button>
          </div>
        </form>
      </template>
    </div>
  </DashboardLayout>
</template>
