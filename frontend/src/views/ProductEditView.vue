<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LoadingSkeleton from '../components/ui/LoadingSkeleton.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { getProduct, updateProduct } from '../services/products'
import { useAuthStore } from '../stores/auth'
import type { Product } from '../types/product'
import { extractApiErrors } from '../utils/authForm'
import { formatToman } from '../utils/formatters'
import {
  MAX_PRODUCT_PRICE,
  MIN_PRODUCT_PRICE,
  buildProductPayload,
  parseStrictPositiveInt,
  validateProductForm,
} from '../utils/productForm'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const product = ref<Product | null>(null)
const isLoading = ref(false)
const hasLoaded = ref(false)
const isNotFound = ref(false)
const loadError = ref<string | null>(null)

const form = reactive({
  name: '',
  sku: '',
  price: '',
  description: '',
  is_active: true,
})

const fieldErrors = reactive<Record<string, string>>({})
const generalError = ref<string | null>(null)
const isSubmitting = ref(false)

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

function clearFormErrors(): void {
  generalError.value = null
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

function clearFieldError(field: string): void {
  delete fieldErrors[field]
}

function populateForm(data: Product): void {
  form.name = data.name
  form.sku = data.sku ?? ''
  form.price = String(data.price)
  form.description = data.description ?? ''
  form.is_active = data.is_active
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
    return t('products.errors.forbidden')
  }
  if (status === 429) {
    return t('errors.rateLimit')
  }

  return t('products.errors.loadDetail')
}

async function loadProduct(): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  const productId = parsedProductId.value
  const requestId = ++activeRequestId

  product.value = null
  isNotFound.value = false
  loadError.value = null
  clearFormErrors()

  if (productId === null) {
    isNotFound.value = true
    isLoading.value = false
    hasLoaded.value = true
    return
  }

  isLoading.value = true

  try {
    const response = await getProduct(productId)

    if (requestId !== activeRequestId) {
      return
    }

    if (!response?.product) {
      loadError.value = t('products.errors.loadDetail')
      hasLoaded.value = true
      return
    }

    product.value = response.product
    populateForm(response.product)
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
  if (!product.value || isArchived.value || isSubmitting.value) {
    return
  }

  clearFormErrors()
  const validationErrors = validateProductForm(form, t)
  if (Object.keys(validationErrors).length > 0) {
    Object.assign(fieldErrors, validationErrors)
    return
  }

  const targetId = product.value.id
  isSubmitting.value = true

  try {
    const response = await updateProduct(targetId, buildProductPayload(form))

    if (parsedProductId.value !== targetId) {
      return
    }

    await router.replace({
      name: 'products-show',
      params: { id: response?.product?.id ?? targetId },
      query: { updated: '1' },
    })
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
        product.value = null
        isNotFound.value = true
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

    generalError.value = t('products.errors.updateFailed')
  } finally {
    isSubmitting.value = false
  }
}

watch(
  [() => authStore.isAuthenticated, () => route.params.id],
  ([isAuthenticated]) => {
    if (isAuthenticated) {
      void loadProduct()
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
      <PageHeader
        :title="t('products.edit.title')"
        :subtitle="t('products.edit.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="
              parsedProductId
                ? { name: 'products-show', params: { id: parsedProductId } }
                : { name: 'products' }
            "
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors shrink-0"
          >
            {{
              parsedProductId
                ? t('products.edit.backToDetail')
                : t('products.details.backToProducts')
            }}
          </RouterLink>
        </template>
      </PageHeader>

      <!-- Loading Skeleton -->
      <BaseCard v-if="isLoading || !hasLoaded" aria-busy="true">
        <p class="text-sm text-ink-secondary mb-3">
          {{ t('products.details.loading') }}
        </p>
        <LoadingSkeleton :rows="3" />
      </BaseCard>

      <!-- Not Found -->
      <BaseCard v-else-if="isNotFound">
        <EmptyState
          :title="t('products.details.notFoundTitle')"
          :description="t('products.details.notFoundDescription')"
        >
          <template #actions>
            <RouterLink
              :to="{ name: 'products' }"
              class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
            >
              {{ t('products.details.backToProducts') }}
            </RouterLink>
          </template>
        </EmptyState>
      </BaseCard>

      <!-- Load Error -->
      <BaseAlert v-else-if="loadError" variant="error">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <span>{{ loadError }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="self-start sm:self-auto"
            @click="loadProduct"
          >
            {{ t('dashboard.retry') }}
          </BaseButton>
        </div>
      </BaseAlert>

      <!-- Archived Product Blocked -->
      <BaseCard
        v-else-if="product && isArchived"
        class="border-amber-200 bg-amber-50 space-y-4"
      >
        <h2 class="text-base font-semibold text-amber-900">
          {{ t('products.edit.archivedBlockedTitle') }}
        </h2>
        <p class="text-sm text-amber-800 leading-relaxed">
          {{ t('products.edit.archivedBlockedDescription') }}
        </p>
        <div class="flex flex-wrap items-center gap-3 pt-1">
          <RouterLink
            :to="{ name: 'products-show', params: { id: product.id } }"
            class="inline-flex items-center justify-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
          >
            {{ t('products.edit.backToDetail') }}
          </RouterLink>
          <RouterLink
            :to="{ name: 'products' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
          >
            {{ t('products.details.backToProducts') }}
          </RouterLink>
        </div>
      </BaseCard>

      <!-- Edit Form -->
      <template v-else-if="product">
        <BaseAlert v-if="generalError" variant="error">
          {{ generalError }}
        </BaseAlert>

        <BaseCard>
          <form class="space-y-5" novalidate @submit.prevent="handleSubmit">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('products.create.formTitle') }}
            </h2>

            <div>
              <label for="edit-product-name" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('products.fields.name') }}
                <span class="text-red-600" aria-hidden="true">*</span>
              </label>
              <input
                id="edit-product-name"
                v-model="form.name"
                type="text"
                required
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.name)"
                :aria-describedby="fieldErrors.name ? 'edit-product-name-error' : undefined"
                :placeholder="t('products.create.namePlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
                :class="fieldErrors.name ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('name')"
              />
              <p v-if="fieldErrors.name" id="edit-product-name-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.name }}
              </p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label for="edit-product-price" class="block text-xs font-medium text-ink-secondary mb-1.5">
                  {{ t('products.create.priceLabel') }}
                  <span class="text-red-600" aria-hidden="true">*</span>
                </label>
                <input
                  id="edit-product-price"
                  v-model="form.price"
                  type="text"
                  inputmode="numeric"
                  dir="ltr"
                  required
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.price)"
                  :aria-describedby="fieldErrors.price ? 'edit-product-price-error' : undefined"
                  :placeholder="t('products.create.pricePlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 text-start transition-colors"
                  :class="fieldErrors.price ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearFieldError('price')"
                />
                <p v-if="previewPrice && !fieldErrors.price" class="mt-1.5 text-xs font-medium text-primary-700">
                  {{ previewPrice }}
                </p>
                <p v-if="fieldErrors.price" id="edit-product-price-error" class="mt-1.5 text-xs text-red-600">
                  {{ fieldErrors.price }}
                </p>
              </div>

              <div>
                <label for="edit-product-sku" class="block text-xs font-medium text-ink-secondary mb-1.5">
                  {{ t('products.create.skuLabel') }}
                </label>
                <input
                  id="edit-product-sku"
                  v-model="form.sku"
                  type="text"
                  dir="ltr"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.sku)"
                  :aria-describedby="fieldErrors.sku ? 'edit-product-sku-error' : undefined"
                  :placeholder="t('products.create.skuPlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 text-start transition-colors"
                  :class="fieldErrors.sku ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearFieldError('sku')"
                />
                <p v-if="fieldErrors.sku" id="edit-product-sku-error" class="mt-1.5 text-xs text-red-600">
                  {{ fieldErrors.sku }}
                </p>
                <p v-else class="mt-1.5 text-xs text-ink-muted">
                  {{ t('products.create.skuHint') }}
                </p>
              </div>
            </div>

            <div>
              <label for="edit-product-description" class="block text-xs font-medium text-ink-secondary mb-1.5">
                {{ t('products.create.descriptionLabel') }}
              </label>
              <textarea
                id="edit-product-description"
                v-model="form.description"
                rows="3"
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.description)"
                :aria-describedby="fieldErrors.description ? 'edit-product-description-error' : undefined"
                :placeholder="t('products.create.descriptionPlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 transition-colors"
                :class="fieldErrors.description ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                @input="clearFieldError('description')"
              ></textarea>
              <p v-if="fieldErrors.description" id="edit-product-description-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.description }}
              </p>
            </div>

            <div class="pt-1">
              <label for="edit-product-is-active" class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                <input
                  id="edit-product-is-active"
                  v-model="form.is_active"
                  type="checkbox"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.is_active)"
                  :aria-describedby="fieldErrors.is_active ? 'edit-product-is-active-error' : undefined"
                  class="h-4 w-4 shrink-0 cursor-pointer accent-primary-600 rounded border border-line-strong bg-surface-card focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-50"
                  @change="clearFieldError('is_active')"
                />
                <span class="text-sm text-ink-primary">
                  {{ t('products.create.isActiveLabel') }}
                </span>
              </label>
              <p v-if="fieldErrors.is_active" id="edit-product-is-active-error" class="mt-1.5 text-xs text-red-600">
                {{ fieldErrors.is_active }}
              </p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-line">
              <RouterLink
                :to="{ name: 'products-show', params: { id: product.id } }"
                class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white transition-colors"
              >
                {{ t('products.edit.cancel') }}
              </RouterLink>

              <BaseButton type="submit" :disabled="isSubmitting">
                {{ isSubmitting ? t('products.edit.submitting') : t('products.edit.submitButton') }}
              </BaseButton>
            </div>
          </form>
        </BaseCard>
      </template>
    </div>
  </DashboardLayout>
</template>
