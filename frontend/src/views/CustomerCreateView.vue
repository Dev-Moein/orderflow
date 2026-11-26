<script setup lang="ts">
import axios from 'axios'
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { createCustomer } from '../services/customers'
import type { CustomerPayload } from '../types/customer'
import { extractApiErrors, isValidEmail } from '../utils/authForm'

const MAX_NAME_LENGTH = 255
const MAX_PHONE_LENGTH = 30
const MAX_EMAIL_LENGTH = 255
const MAX_ADDRESS_LENGTH = 1000
const MAX_NOTES_LENGTH = 2000

const { t } = useI18n()
const router = useRouter()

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

  const trimmedName = form.name.trim()
  const trimmedPhone = form.phone.trim()
  const trimmedEmail = form.email.trim()
  const trimmedAddress = form.address.trim()
  const trimmedNotes = form.notes.trim()

  if (!trimmedName) {
    fieldErrors.name = t('validation.required')
  } else if (trimmedName.length > MAX_NAME_LENGTH) {
    fieldErrors.name = t('customers.validation.nameMax')
  }

  if (!trimmedPhone) {
    fieldErrors.phone = t('validation.required')
  } else if (trimmedPhone.length > MAX_PHONE_LENGTH) {
    fieldErrors.phone = t('customers.validation.phoneMax')
  }

  if (trimmedEmail) {
    if (trimmedEmail.length > MAX_EMAIL_LENGTH) {
      fieldErrors.email = t('customers.validation.emailMax')
    } else if (!isValidEmail(trimmedEmail)) {
      fieldErrors.email = t('validation.email')
    }
  }

  if (trimmedAddress.length > MAX_ADDRESS_LENGTH) {
    fieldErrors.address = t('customers.validation.addressMax')
  }

  if (trimmedNotes.length > MAX_NOTES_LENGTH) {
    fieldErrors.notes = t('customers.validation.notesMax')
  }

  return Object.keys(fieldErrors).length === 0
}

function buildPayload(): CustomerPayload {
  const trimmedEmail = form.email.trim()
  const trimmedAddress = form.address.trim()
  const trimmedNotes = form.notes.trim()

  return {
    name: form.name.trim(),
    phone: form.phone.trim(),
    email: trimmedEmail !== '' ? trimmedEmail.toLowerCase() : null,
    address: trimmedAddress !== '' ? trimmedAddress : null,
    notes: trimmedNotes !== '' ? trimmedNotes : null,
  }
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || !validateForm()) {
    return
  }

  isSubmitting.value = true
  clearErrors()

  try {
    const response = await createCustomer(buildPayload())

    await router.replace({
      name: 'customers',
      query: {
        created: '1',
        name: response.customer.name,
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
        const parsed = extractApiErrors(error, t)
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
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('customers.create.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('customers.create.subtitle') }}
          </p>
        </div>

        <RouterLink
          :to="{ name: 'customers' }"
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors shrink-0 self-start sm:self-auto"
        >
          {{ t('customers.create.backToCustomers') }}
        </RouterLink>
      </div>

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
            <label for="customer-name" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('customers.fields.name') }}
              <span class="text-red-400" aria-hidden="true">*</span>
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
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
              :class="fieldErrors.name ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('name')"
            />
            <p v-if="fieldErrors.name" id="customer-name-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.name }}
            </p>
          </div>

          <div>
            <label for="customer-phone" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('customers.fields.phone') }}
              <span class="text-red-400" aria-hidden="true">*</span>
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
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
              :class="fieldErrors.phone ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('phone')"
            />
            <p v-if="fieldErrors.phone" id="customer-phone-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.phone }}
            </p>
          </div>
        </div>

        <div>
          <label for="customer-email" class="block text-xs font-medium text-charcoal-200 mb-1.5">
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
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
            :class="fieldErrors.email ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
            @input="clearFieldError('email')"
          />
          <p v-if="fieldErrors.email" id="customer-email-error" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.email }}
          </p>
        </div>

        <div>
          <label for="customer-address" class="block text-xs font-medium text-charcoal-200 mb-1.5">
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
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
            :class="fieldErrors.address ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
            @input="clearFieldError('address')"
          ></textarea>
          <p v-if="fieldErrors.address" id="customer-address-error" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.address }}
          </p>
        </div>

        <div>
          <label for="customer-notes" class="block text-xs font-medium text-charcoal-200 mb-1.5">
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
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
            :class="fieldErrors.notes ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
            @input="clearFieldError('notes')"
          ></textarea>
          <p v-if="fieldErrors.notes" id="customer-notes-error" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.notes }}
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-charcoal-800">
          <RouterLink
            :to="{ name: 'customers' }"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2.5 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
          >
            {{ t('customers.create.cancel') }}
          </RouterLink>

          <button
            type="submit"
            :disabled="isSubmitting"
            class="rounded-lg bg-accent-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
          >
            {{ isSubmitting ? t('customers.create.submitting') : t('customers.create.submitButton') }}
          </button>
        </div>
      </form>
    </div>
  </DashboardLayout>
</template>
