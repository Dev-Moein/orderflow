<script setup lang="ts">
import axios from 'axios'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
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
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-bold text-white">
            {{ t('products.create.title') }}
          </h1>
          <p class="mt-1 text-sm text-charcoal-400">
            {{ t('products.create.subtitle') }}
          </p>
        </div>

        <RouterLink
          :to="{ name: 'products' }"
          class="inline-flex items-center justify-center rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors shrink-0 self-start sm:self-auto"
        >
          {{ t('products.create.backToProducts') }}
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
          {{ t('products.create.formTitle') }}
        </h2>

        <div>
          <label for="product-name" class="block text-xs font-medium text-charcoal-200 mb-1.5">
            {{ t('products.fields.name') }}
            <span class="text-red-400" aria-hidden="true">*</span>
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
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
            :class="fieldErrors.name ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
            @input="clearFieldError('name')"
          />
          <p v-if="fieldErrors.name" id="product-name-error" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.name }}
          </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label for="product-price" class="block text-xs font-medium text-charcoal-200 mb-1.5">
              {{ t('products.create.priceLabel') }}
              <span class="text-red-400" aria-hidden="true">*</span>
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
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
              :class="fieldErrors.price ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('price')"
            />
            <p v-if="previewPrice && !fieldErrors.price" class="mt-1.5 text-xs text-accent-400">
              {{ previewPrice }}
            </p>
            <p v-if="fieldErrors.price" id="product-price-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.price }}
            </p>
          </div>

          <div>
            <label for="product-sku" class="block text-xs font-medium text-charcoal-200 mb-1.5">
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
              class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50 text-start"
              :class="fieldErrors.sku ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
              @input="clearFieldError('sku')"
            />
            <p v-if="fieldErrors.sku" id="product-sku-error" class="mt-1.5 text-xs text-red-400">
              {{ fieldErrors.sku }}
            </p>
            <p v-else class="mt-1.5 text-[11px] text-charcoal-400">
              {{ t('products.create.skuHint') }}
            </p>
          </div>
        </div>

        <div>
          <label for="product-description" class="block text-xs font-medium text-charcoal-200 mb-1.5">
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
            class="w-full rounded-lg border bg-charcoal-950 px-3.5 py-2.5 text-sm text-white placeholder-charcoal-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 disabled:opacity-50"
            :class="fieldErrors.description ? 'border-red-500/70' : 'border-charcoal-700 focus:border-accent-500'"
            @input="clearFieldError('description')"
          ></textarea>
          <p v-if="fieldErrors.description" id="product-description-error" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.description }}
          </p>
        </div>

        <div class="pt-1">
          <label class="inline-flex items-center gap-2.5 cursor-pointer select-none">
            <input
              v-model="form.is_active"
              type="checkbox"
              :disabled="isSubmitting"
              class="h-4 w-4 rounded border-charcoal-600 bg-charcoal-950 text-accent-600 focus:ring-accent-500 focus:ring-offset-charcoal-900 disabled:opacity-50"
              @change="clearFieldError('is_active')"
            />
            <span class="text-sm text-charcoal-200">
              {{ t('products.create.isActiveLabel') }}
            </span>
          </label>
          <p v-if="fieldErrors.is_active" class="mt-1.5 text-xs text-red-400">
            {{ fieldErrors.is_active }}
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-charcoal-800">
          <RouterLink
            :to="{ name: 'products' }"
            class="rounded-lg border border-charcoal-700 bg-charcoal-800 px-4 py-2.5 text-sm font-medium text-charcoal-200 hover:bg-charcoal-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 transition-colors"
          >
            {{ t('products.create.cancel') }}
          </RouterLink>

          <button
            type="submit"
            :disabled="isSubmitting"
            class="rounded-lg bg-accent-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-accent-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-400 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
          >
            {{ isSubmitting ? t('products.create.submitting') : t('products.create.submitButton') }}
          </button>
        </div>
      </form>
    </div>
  </DashboardLayout>
</template>
