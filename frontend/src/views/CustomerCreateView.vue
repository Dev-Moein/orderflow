<script setup lang="ts">
import axios from 'axios'
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { createCustomer } from '../services/customers'
import { extractApiErrors } from '../utils/authForm'
import {
  buildCustomerPayload,
  validateCustomerForm,
  type CustomerFormState,
} from '../utils/customerForm'

const { t } = useI18n()
const router = useRouter()

const form = reactive<CustomerFormState>({
  name: '',
  phone: '',
  email: '',
  address: '',
  notes: '',
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

function clearErrors(): void {
  generalError.value = null
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

function clearFieldError(field: string): void {
  delete fieldErrors[field]
}

function validateForm(): boolean {
  clearErrors()
  const errors = validateCustomerForm(form, t)
  Object.assign(fieldErrors, errors)
  return Object.keys(fieldErrors).length === 0
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || !validateForm()) {
    return
  }

  isSubmitting.value = true
  clearErrors()

  try {
    const response = await createCustomer(buildCustomerPayload(form))

    await router.replace({
      name: 'customers',
      query: {
        created: '1',
        ...(response?.customer?.name ? { name: response.customer.name } : {}),
      },
    })
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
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

    generalError.value = t('customers.errors.createFailed')
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <DashboardLayout>
    <div class="max-w-2xl space-y-6">
      <PageHeader
        :title="t('customers.create.title')"
        :subtitle="t('customers.create.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'customers' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors shrink-0"
          >
            {{ t('customers.create.backToCustomers') }}
          </RouterLink>
        </template>
      </PageHeader>

      <BaseAlert v-if="generalError" variant="error">
        {{ generalError }}
      </BaseAlert>

      <BaseCard padding="lg">
        <form
          class="space-y-5"
          novalidate
          @submit.prevent="handleSubmit"
        >
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('customers.create.formTitle') }}
          </h2>

          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label for="customer-name" class="block text-xs font-medium text-ink-primary mb-1.5">
                {{ t('customers.fields.name') }}
                <span class="text-red-600" aria-hidden="true">*</span>
              </label>
              <input
                id="customer-name"
                v-model="form.name"
                type="text"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.name)"
                :aria-describedby="fieldErrors.name ? 'customer-name-error' : undefined"
                :placeholder="t('customers.create.namePlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                :class="fieldErrors.name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('name')"
              />
              <p v-if="fieldErrors.name" id="customer-name-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.name }}
              </p>
            </div>

            <div>
              <label for="customer-phone" class="block text-xs font-medium text-ink-primary mb-1.5">
                {{ t('customers.fields.phone') }}
                <span class="text-red-600" aria-hidden="true">*</span>
              </label>
              <input
                id="customer-phone"
                v-model="form.phone"
                type="text"
                dir="ltr"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.phone)"
                :aria-describedby="fieldErrors.phone ? 'customer-phone-error' : undefined"
                :placeholder="t('customers.create.phonePlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                :class="fieldErrors.phone ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('phone')"
              />
              <p v-if="fieldErrors.phone" id="customer-phone-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.phone }}
              </p>
            </div>
          </div>

          <div>
            <label for="customer-email" class="block text-xs font-medium text-ink-primary mb-1.5">
              {{ t('customers.create.emailLabel') }}
            </label>
            <input
              id="customer-email"
              v-model="form.email"
              type="email"
              dir="ltr"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.email)"
              :aria-describedby="fieldErrors.email ? 'customer-email-error' : undefined"
              :placeholder="t('customers.create.emailPlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
              :class="fieldErrors.email ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearFieldError('email')"
            />
            <p v-if="fieldErrors.email" id="customer-email-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.email }}
            </p>
          </div>

          <div>
            <label for="customer-address" class="block text-xs font-medium text-ink-primary mb-1.5">
              {{ t('customers.create.addressLabel') }}
            </label>
            <textarea
              id="customer-address"
              v-model="form.address"
              rows="2"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.address)"
              :aria-describedby="fieldErrors.address ? 'customer-address-error' : undefined"
              :placeholder="t('customers.create.addressPlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
              :class="fieldErrors.address ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearFieldError('address')"
            ></textarea>
            <p v-if="fieldErrors.address" id="customer-address-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.address }}
            </p>
          </div>

          <div>
            <label for="customer-notes" class="block text-xs font-medium text-ink-primary mb-1.5">
              {{ t('customers.create.notesLabel') }}
            </label>
            <textarea
              id="customer-notes"
              v-model="form.notes"
              rows="3"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.notes)"
              :aria-describedby="fieldErrors.notes ? 'customer-notes-error' : undefined"
              :placeholder="t('customers.create.notesPlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
              :class="fieldErrors.notes ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearFieldError('notes')"
            ></textarea>
            <p v-if="fieldErrors.notes" id="customer-notes-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.notes }}
            </p>
          </div>

          <div class="flex flex-wrap items-center justify-end gap-3 pt-3 border-t border-line">
            <RouterLink
              :to="{ name: 'customers' }"
              class="rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
            >
              {{ t('customers.create.cancel') }}
            </RouterLink>

            <BaseButton type="submit" :disabled="isSubmitting">
              {{ isSubmitting ? t('customers.create.submitting') : t('customers.create.submitButton') }}
            </BaseButton>
          </div>
        </form>
      </BaseCard>
    </div>
  </DashboardLayout>
</template>
