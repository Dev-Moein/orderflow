<script setup lang="ts">
import axios from 'axios'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { createProduct } from '../services/products'
import { extractApiErrors } from '../utils/authForm'
import { formatToman } from '../utils/formatters'
import {
  MAX_PRODUCT_PRICE,
  MIN_PRODUCT_PRICE,
  buildProductPayload,
  parseStrictPositiveInt,
  validateProductForm,
  type ProductFormState,
} from '../utils/productForm'

const { t } = useI18n()
const router = useRouter()

const form = reactive<ProductFormState>({
  name: '',
  sku: '',
  price: '',
  description: '',
  is_active: true,
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

const previewPrice = computed(() => {
  const parsed = parseStrictPositiveInt(form.price)
  if (
    parsed === null ||
    Number.isNaN(parsed) ||
    parsed < MIN_PRODUCT_PRICE ||
    parsed > MAX_PRODUCT_PRICE
  ) {
    return null
  }
  return formatToman(parsed, t('orders.currency'))
})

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
  const errors = validateProductForm(form, t)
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
    const response = await createProduct(buildProductPayload(form))

    await router.replace({
      name: 'products',
      query: {
        created: '1',
        ...(response?.product?.name ? { name: response.product.name } : {}),
      },
    })
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
        return
      }

      if (status === 403) {
        generalError.value = t('products.errors.forbidden')
        return
      }

      if (status === 422 || status === 429 || !error.response) {
        const parsed = extractApiErrors(error, t, [
          'name',
          'sku',
          'price',
          'description',
          'is_active',
        ])
        generalError.value = parsed.general
        Object.assign(fieldErrors, parsed.fields)
        return
      }
    }

    generalError.value = t('products.errors.createFailed')
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <DashboardLayout>
    <div class="max-w-2xl space-y-6">
      <PageHeader
        :title="t('products.create.title')"
        :subtitle="t('products.create.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'products' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{ t('products.create.backToProducts') }}
          </RouterLink>
        </template>
      </PageHeader>

      <BaseAlert v-if="generalError" variant="error">
        {{ generalError }}
      </BaseAlert>

      <BaseCard>
        <form class="space-y-5" novalidate @submit.prevent="handleSubmit">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('products.create.formTitle') }}
          </h2>

          <div>
            <label for="product-name" class="block text-xs font-medium text-ink-secondary mb-1.5">
              {{ t('products.fields.name') }}
              <span class="text-red-600" aria-hidden="true">*</span>
            </label>
            <input
              id="product-name"
              v-model="form.name"
              type="text"
              required
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.name)"
              :aria-describedby="fieldErrors.name ? 'product-name-error' : undefined"
              :placeholder="t('products.create.namePlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
              :class="fieldErrors.name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearFieldError('name')"
            />
            <p v-if="fieldErrors.name" id="product-name-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.name }}
            </p>
          </div>

          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label for="product-price" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('products.create.priceLabel') }}
                <span class="text-red-600" aria-hidden="true">*</span>
              </label>
              <input
                id="product-price"
                v-model="form.price"
                type="text"
                inputmode="numeric"
                dir="ltr"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.price)"
                :aria-describedby="fieldErrors.price ? 'product-price-error' : undefined"
                :placeholder="t('products.create.pricePlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 text-start transition-colors"
                :class="fieldErrors.price ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('price')"
              />
              <p v-if="previewPrice && !fieldErrors.price" class="mt-1.5 text-xs font-medium text-primary-700">
                {{ previewPrice }}
              </p>
              <p v-if="fieldErrors.price" id="product-price-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.price }}
              </p>
            </div>

            <div>
              <label for="product-sku" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('products.create.skuLabel') }}
              </label>
              <input
                id="product-sku"
                v-model="form.sku"
                type="text"
                dir="ltr"
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.sku)"
                :aria-describedby="fieldErrors.sku ? 'product-sku-error' : undefined"
                :placeholder="t('products.create.skuPlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 text-start transition-colors"
                :class="fieldErrors.sku ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('sku')"
              />
              <p v-if="fieldErrors.sku" id="product-sku-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.sku }}
              </p>
              <p v-else class="mt-1.5 text-xs text-ink-muted">
                {{ t('products.create.skuHint') }}
              </p>
            </div>
          </div>

          <div>
            <label for="product-description" class="block text-xs font-medium text-ink-secondary mb-1.5">
              {{ t('products.create.descriptionLabel') }}
            </label>
            <textarea
              id="product-description"
              v-model="form.description"
              rows="3"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.description)"
              :aria-describedby="fieldErrors.description ? 'product-description-error' : undefined"
              :placeholder="t('products.create.descriptionPlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
              :class="fieldErrors.description ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearFieldError('description')"
            ></textarea>
            <p v-if="fieldErrors.description" id="product-description-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.description }}
            </p>
          </div>

          <div class="pt-1">
            <label for="product-is-active" class="inline-flex items-center gap-2.5 cursor-pointer select-none">
              <input
                id="product-is-active"
                v-model="form.is_active"
                type="checkbox"
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.is_active)"
                :aria-describedby="fieldErrors.is_active ? 'product-is-active-error' : undefined"
                class="h-4 w-4 shrink-0 cursor-pointer accent-primary-600 rounded border border-line-strong bg-surface-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-50"
                @change="clearFieldError('is_active')"
              />
              <span class="text-sm text-ink-primary">
                {{ t('products.create.isActiveLabel') }}
              </span>
            </label>
            <p v-if="fieldErrors.is_active" id="product-is-active-error" class="mt-1.5 text-xs text-red-600">
              {{ fieldErrors.is_active }}
            </p>
          </div>

          <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-line">
            <RouterLink
              :to="{ name: 'products' }"
              class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
            >
              {{ t('products.create.cancel') }}
            </RouterLink>

            <BaseButton type="submit" :disabled="isSubmitting">
              {{ isSubmitting ? t('products.create.submitting') : t('products.create.submitButton') }}
            </BaseButton>
          </div>
        </form>
      </BaseCard>
    </div>
  </DashboardLayout>
</template>
