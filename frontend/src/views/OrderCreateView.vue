<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import BaseAlert from '../components/ui/BaseAlert.vue'
import BaseButton from '../components/ui/BaseButton.vue'
import BaseCard from '../components/ui/BaseCard.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import DashboardLayout from '../layouts/DashboardLayout.vue'
import { searchCustomers } from '../services/customers'
import { createOrder, parseOrderText } from '../services/orders'
import { searchActiveProducts, type ProductLookupItem } from '../services/products'
import { useAuthStore } from '../stores/auth'
import type {
  OrderCreateItemPayload,
  OrderCreatePayload,
  OrderCustomer,
} from '../types/order'
import { extractApiErrors, isValidEmail } from '../utils/authForm'
import { MAX_CUSTOMER_EMAIL_LENGTH } from '../utils/customerForm'
import { formatInteger, formatToman, normalizeDigits } from '../utils/formatters'

interface OrderDraftItem {
  product_id: number
  product_name: string
  product_sku: string | null
  default_price: number
  quantity_input: string
  unit_price_input: string
}

const SEARCH_DEBOUNCE_MS = 350
const MAX_QUANTITY = 10000
const MAX_UNIT_PRICE = 10000000000
const MAX_DISCOUNT = 1000000000000

const { t } = useI18n()
const router = useRouter()
const authStore = useAuthStore()

// Customer state
const customerMode = ref<'existing' | 'new'>('existing')
const customerSearch = ref('')
const customerResults = ref<OrderCustomer[]>([])
const selectedCustomer = ref<OrderCustomer | null>(null)
const isSearchingCustomers = ref(false)
const hasLoadedCustomers = ref(false)
const customerLookupError = ref<string | null>(null)

const newCustomer = reactive({
  name: '',
  phone: '',
  email: '',
  address: '',
  notes: '',
})

// Product lookup state
const productSearch = ref('')
const productResults = ref<ProductLookupItem[]>([])
const isSearchingProducts = ref(false)
const hasLoadedProducts = ref(false)
const productLookupError = ref<string | null>(null)

// Order draft state
const orderItems = ref<OrderDraftItem[]>([])
const discountInput = ref('')
const orderNotes = ref('')

// AI Paste-to-Order state
const aiRawText = ref('')
const isParsingAiText = ref(false)
const aiParseError = ref<string | null>(null)
const aiParseSuccess = ref<string | null>(null)
const aiEmptyWarning = ref<string | null>(null)
const aiUnmatchedItems = ref<string[]>([])

// Submission & error state
const isSubmitting = ref(false)
const generalError = ref<string | null>(null)
const fieldErrors = reactive<Record<string, string>>({})

let customerSearchTimer: number | null = null
let productSearchTimer: number | null = null
let customerRequestId = 0
let productRequestId = 0
let lastCustomerQuery = ''
let lastProductQuery = ''

let customerAbortController: AbortController | null = null
let productAbortController: AbortController | null = null

function parseNonNegativeInt(raw: string): number | null {
  const trimmed = normalizeDigits(raw.trim())
  if (trimmed === '') {
    return null
  }
  if (!/^\d+$/.test(trimmed)) {
    return Number.NaN
  }
  const parsed = Number(trimmed)
  return Number.isSafeInteger(parsed) ? parsed : Number.NaN
}

function getEffectiveQuantity(item: OrderDraftItem): number {
  const parsed = parseNonNegativeInt(item.quantity_input)
  if (parsed === null || Number.isNaN(parsed) || parsed < 1) {
    return 0
  }
  return parsed
}

function getEffectiveUnitPrice(item: OrderDraftItem): number {
  const parsed = parseNonNegativeInt(item.unit_price_input)
  if (parsed === null) {
    return item.default_price
  }
  if (Number.isNaN(parsed) || parsed < 0) {
    return item.default_price
  }
  return parsed
}

function isPriceOverridden(item: OrderDraftItem): boolean {
  return item.unit_price_input.trim() !== ''
}

function getLineTotal(item: OrderDraftItem): number {
  return getEffectiveUnitPrice(item) * getEffectiveQuantity(item)
}

const addedProductIds = computed(
  () => new Set(orderItems.value.map((item) => item.product_id)),
)

const subtotal = computed(() =>
  orderItems.value.reduce((sum, item) => sum + getLineTotal(item), 0),
)

const parsedDiscountValue = computed(() => {
  const parsed = parseNonNegativeInt(discountInput.value)
  if (parsed === null || Number.isNaN(parsed)) {
    return 0
  }
  return parsed
})

const discountExceedsSubtotal = computed(
  () => parsedDiscountValue.value > subtotal.value,
)

const finalTotal = computed(() =>
  Math.max(0, subtotal.value - parsedDiscountValue.value),
)

function clearCustomerTimer(): void {
  if (customerSearchTimer !== null) {
    window.clearTimeout(customerSearchTimer)
    customerSearchTimer = null
  }
}

function clearProductTimer(): void {
  if (productSearchTimer !== null) {
    window.clearTimeout(productSearchTimer)
    productSearchTimer = null
  }
}

function clearFieldErrors(): void {
  generalError.value = null
  for (const key of Object.keys(fieldErrors)) {
    delete fieldErrors[key]
  }
}

function clearErrorKey(key: string): void {
  delete fieldErrors[key]
}

async function fetchCustomerLookup(queryText = customerSearch.value.trim()): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  customerAbortController?.abort()
  const controller = new AbortController()
  customerAbortController = controller

  const reqId = ++customerRequestId
  isSearchingCustomers.value = true
  customerLookupError.value = null

  try {
    const response = await searchCustomers(
      {
        search: queryText || undefined,
        per_page: 10,
      },
      { signal: controller.signal },
    )

    if (reqId !== customerRequestId) {
      return
    }

    customerResults.value = response.data
    lastCustomerQuery = queryText
    hasLoadedCustomers.value = true
  } catch (error) {
    if (reqId !== customerRequestId || axios.isCancel(error)) {
      return
    }
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }
    customerLookupError.value =
      axios.isAxiosError(error) && !error.response
        ? t('errors.network')
        : t('orders.errors.customerLookupFailed')
    hasLoadedCustomers.value = true
  } finally {
    if (reqId === customerRequestId) {
      isSearchingCustomers.value = false
    }
  }
}

async function fetchProductLookup(queryText = productSearch.value.trim()): Promise<void> {
  if (!authStore.isAuthenticated) {
    return
  }

  productAbortController?.abort()
  const controller = new AbortController()
  productAbortController = controller

  const reqId = ++productRequestId
  isSearchingProducts.value = true
  productLookupError.value = null

  try {
    const response = await searchActiveProducts(
      {
        search: queryText || undefined,
        per_page: 10,
      },
      { signal: controller.signal },
    )

    if (reqId !== productRequestId) {
      return
    }

    productResults.value = response.data.filter((product) => product.is_active)
    lastProductQuery = queryText
    hasLoadedProducts.value = true
  } catch (error) {
    if (reqId !== productRequestId || axios.isCancel(error)) {
      return
    }
    if (axios.isAxiosError(error) && error.response?.status === 401) {
      return
    }
    productLookupError.value =
      axios.isAxiosError(error) && !error.response
        ? t('errors.network')
        : t('orders.errors.productLookupFailed')
    hasLoadedProducts.value = true
  } finally {
    if (reqId === productRequestId) {
      isSearchingProducts.value = false
    }
  }
}

function handleCustomerSearchInput(): void {
  clearCustomerTimer()
  customerSearchTimer = window.setTimeout(() => {
    customerSearchTimer = null
    const trimmed = customerSearch.value.trim()
    if (trimmed === lastCustomerQuery && hasLoadedCustomers.value) {
      return
    }
    void fetchCustomerLookup(trimmed)
  }, SEARCH_DEBOUNCE_MS)
}

function handleProductSearchInput(): void {
  clearProductTimer()
  productSearchTimer = window.setTimeout(() => {
    productSearchTimer = null
    const trimmed = productSearch.value.trim()
    if (trimmed === lastProductQuery && hasLoadedProducts.value) {
      return
    }
    void fetchProductLookup(trimmed)
  }, SEARCH_DEBOUNCE_MS)
}

function switchCustomerMode(mode: 'existing' | 'new'): void {
  customerMode.value = mode
  clearErrorKey('customer_id')
  clearErrorKey('new_customer.name')
  clearErrorKey('new_customer.phone')
  clearErrorKey('new_customer.email')
  clearErrorKey('new_customer.address')
  clearErrorKey('new_customer.notes')
}

function selectCustomer(customer: OrderCustomer): void {
  selectedCustomer.value = customer
  clearErrorKey('customer_id')
}

function clearSelectedCustomer(): void {
  selectedCustomer.value = null
}

function addProductToOrder(product: ProductLookupItem): void {
  if (!product.is_active || addedProductIds.value.has(product.id)) {
    return
  }

  orderItems.value.push({
    product_id: product.id,
    product_name: product.name,
    product_sku: product.sku,
    default_price: product.price,
    quantity_input: '1',
    unit_price_input: '',
  })

  clearErrorKey('items')
}

function removeOrderItem(index: number): void {
  orderItems.value.splice(index, 1)

  const nextItemErrors: Record<string, string> = {}
  for (const [key, message] of Object.entries(fieldErrors)) {
    const match = key.match(/^items\.(\d+)\.(.+)$/)
    if (!match) {
      continue
    }

    delete fieldErrors[key]
    const rowIdx = Number(match[1])
    const fieldName = match[2]

    if (rowIdx < index) {
      nextItemErrors[key] = message
    } else if (rowIdx > index) {
      nextItemErrors[`items.${rowIdx - 1}.${fieldName}`] = message
    }
  }

  Object.assign(fieldErrors, nextItemErrors)
}

function stepQuantity(index: number, delta: number): void {
  const item = orderItems.value[index]
  if (!item) {
    return
  }

  const current = parseNonNegativeInt(item.quantity_input)
  const base = current === null || Number.isNaN(current) ? 1 : current
  const next = Math.min(MAX_QUANTITY, Math.max(1, base + delta))
  item.quantity_input = String(next)
  clearErrorKey(`items.${index}.quantity`)
}

function revertItemPrice(index: number): void {
  const item = orderItems.value[index]
  if (!item) {
    return
  }

  item.unit_price_input = ''
  clearErrorKey(`items.${index}.unit_price`)
}

function validateForm(): boolean {
  clearFieldErrors()

  if (customerMode.value === 'existing') {
    if (!selectedCustomer.value) {
      fieldErrors.customer_id = t('orders.validation.customerRequired')
    }
  } else {
    const trimmedName = newCustomer.name.trim()
    const trimmedPhone = newCustomer.phone.trim()
    const trimmedEmail = newCustomer.email.trim()
    const trimmedAddress = newCustomer.address.trim()
    const trimmedCustNotes = newCustomer.notes.trim()

    if (!trimmedName) {
      fieldErrors['new_customer.name'] = t('validation.required')
    } else if (trimmedName.length > 255) {
      fieldErrors['new_customer.name'] = t('orders.validation.nameMax')
    }

    if (!trimmedPhone) {
      fieldErrors['new_customer.phone'] = t('validation.required')
    } else if (trimmedPhone.length > 30) {
      fieldErrors['new_customer.phone'] = t('orders.validation.phoneMax')
    }

    if (trimmedEmail) {
      if (trimmedEmail.length > MAX_CUSTOMER_EMAIL_LENGTH) {
        fieldErrors['new_customer.email'] = t('customers.validation.emailMax')
      } else if (!isValidEmail(trimmedEmail)) {
        fieldErrors['new_customer.email'] = t('validation.email')
      }
    }

    if (trimmedAddress.length > 1000) {
      fieldErrors['new_customer.address'] = t('orders.validation.addressMax')
    }

    if (trimmedCustNotes.length > 2000) {
      fieldErrors['new_customer.notes'] = t('orders.validation.notesMax')
    }
  }

  if (orderItems.value.length === 0) {
    fieldErrors.items = t('orders.validation.itemsRequired')
  }

  const seenProductIds = new Set<number>()
  let computedSubtotal = 0

  orderItems.value.forEach((item, index) => {
    if (seenProductIds.has(item.product_id)) {
      fieldErrors[`items.${index}.product_id`] = t('orders.validation.duplicateProduct')
    } else {
      seenProductIds.add(item.product_id)
    }

    const qty = parseNonNegativeInt(item.quantity_input)
    if (qty === null || Number.isNaN(qty) || qty < 1) {
      fieldErrors[`items.${index}.quantity`] = t('orders.validation.quantityMin')
    } else if (qty > MAX_QUANTITY) {
      fieldErrors[`items.${index}.quantity`] = t('orders.validation.quantityMax')
    }

    const overridePrice = parseNonNegativeInt(item.unit_price_input)
    if (overridePrice !== null && (Number.isNaN(overridePrice) || overridePrice < 0 || overridePrice > MAX_UNIT_PRICE)) {
      fieldErrors[`items.${index}.unit_price`] = t('orders.validation.unitPriceInvalid')
    }

    const validQty = qty !== null && !Number.isNaN(qty) && qty >= 1 ? qty : 0
    const validPrice =
      overridePrice === null
        ? item.default_price
        : !Number.isNaN(overridePrice) && overridePrice >= 0
          ? overridePrice
          : item.default_price
    computedSubtotal += validPrice * validQty
  })

  const discount = parseNonNegativeInt(discountInput.value)
  if (discount !== null && (Number.isNaN(discount) || discount < 0 || discount > MAX_DISCOUNT)) {
    fieldErrors.discount = t('orders.validation.discountInvalid')
  } else if (discount !== null && discount > computedSubtotal) {
    fieldErrors.discount = t('orders.validation.discountExceedsSubtotal')
  }

  if (orderNotes.value.trim().length > 2000) {
    fieldErrors.notes = t('orders.validation.notesMax')
  }

  return Object.keys(fieldErrors).length === 0
}

function buildPayload(): OrderCreatePayload {
  const items: OrderCreateItemPayload[] = orderItems.value.map((item) => {
    const quantity = parseNonNegativeInt(item.quantity_input) ?? 0
    const overridePrice = parseNonNegativeInt(item.unit_price_input)

    if (overridePrice !== null) {
      return {
        product_id: item.product_id,
        quantity,
        unit_price: overridePrice,
      }
    }

    return {
      product_id: item.product_id,
      quantity,
    }
  })

  const discount = parseNonNegativeInt(discountInput.value)
  const trimmedNotes = orderNotes.value.trim()

  const shippingAddress =
    customerMode.value === 'existing'
      ? (selectedCustomer.value?.address?.trim() || null)
      : (newCustomer.address.trim() || null)

  const base = {
    items,
    discount: discount ?? 0,
    notes: trimmedNotes !== '' ? trimmedNotes : null,
    shipping_address: shippingAddress,
  }

  if (customerMode.value === 'existing' && selectedCustomer.value) {
    return {
      ...base,
      customer_id: selectedCustomer.value.id,
    }
  }

  return {
    ...base,
    new_customer: {
      name: newCustomer.name.trim(),
      phone: newCustomer.phone.trim(),
      email: newCustomer.email.trim() !== '' ? newCustomer.email.trim().toLowerCase() : null,
      address: newCustomer.address.trim() !== '' ? newCustomer.address.trim() : null,
      notes: newCustomer.notes.trim() !== '' ? newCustomer.notes.trim() : null,
    },
  }
}

function normalizeComparablePhone(raw: string | null | undefined): string {
  if (!raw) {
    return ''
  }
  return normalizeDigits(raw).replace(/[^\d+]/g, '')
}

async function findExistingCustomerByPhone(rawPhone: string): Promise<OrderCustomer | null> {
  const targetPhone = normalizeComparablePhone(rawPhone)
  if (!targetPhone) {
    return null
  }

  const localMatch = customerResults.value.find(
    (customer) => normalizeComparablePhone(customer.phone) === targetPhone,
  )
  if (localMatch) {
    return localMatch
  }

  try {
    const response = await searchCustomers({
      search: targetPhone,
      per_page: 10,
    })
    return (
      response.data.find(
        (customer) => normalizeComparablePhone(customer.phone) === targetPhone,
      ) ?? null
    )
  } catch {
    return null
  }
}

async function handleParseOrderText(): Promise<void> {
  if (isParsingAiText.value || isSubmitting.value) {
    return
  }

  aiParseError.value = null
  aiParseSuccess.value = null
  aiEmptyWarning.value = null
  aiUnmatchedItems.value = []

  const trimmed = aiRawText.value.trim()
  if (trimmed === '') {
    aiParseError.value = t('orders.create.aiBox.emptyError')
    return
  }

  isParsingAiText.value = true

  try {
    const response = await parseOrderText(trimmed)
    const parsed = response.parsed

    const hasAnyData = Boolean(
      parsed.customer_name ||
        parsed.customer_phone ||
        parsed.shipping_address ||
        parsed.notes ||
        (parsed.items && parsed.items.length > 0),
    )

    if (!hasAnyData) {
      aiEmptyWarning.value = t('orders.create.aiBox.emptyResultWarning')
      return
    }

    let matchedExistingCustomer: OrderCustomer | null = null
    if (parsed.customer_phone) {
      matchedExistingCustomer = await findExistingCustomerByPhone(parsed.customer_phone)
    }

    if (matchedExistingCustomer) {
      switchCustomerMode('existing')
      selectCustomer(matchedExistingCustomer)
    } else if (parsed.customer_name || parsed.customer_phone || parsed.shipping_address) {
      switchCustomerMode('new')
      if (parsed.customer_name) {
        newCustomer.name = parsed.customer_name
        clearErrorKey('new_customer.name')
      }
      if (parsed.customer_phone) {
        newCustomer.phone = parsed.customer_phone
        clearErrorKey('new_customer.phone')
      }
      if (parsed.shipping_address) {
        newCustomer.address = parsed.shipping_address
        clearErrorKey('new_customer.address')
      }
    }

    if (parsed.notes) {
      orderNotes.value = parsed.notes
      clearErrorKey('notes')
    }

    const matchedItems: OrderDraftItem[] = []
    const unmatchedNames: string[] = []

    for (const item of parsed.items ?? []) {
      if (item.matched && item.product_id !== null && item.unit_price !== null) {
        matchedItems.push({
          product_id: item.product_id,
          product_name: item.product_name,
          product_sku: item.product_sku,
          default_price: item.unit_price,
          quantity_input: String(Math.max(1, item.quantity)),
          unit_price_input: '',
        })
      } else if (item.product_name) {
        unmatchedNames.push(`${item.product_name} (${formatInteger(item.quantity)})`)
      }
    }

    if (matchedItems.length > 0) {
      orderItems.value = matchedItems
      clearErrorKey('items')
    }

    aiUnmatchedItems.value = unmatchedNames
    aiParseSuccess.value = t('orders.create.aiBox.extractSuccess')
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status
      if (status === 401) {
        return
      }
      const backendMessage = error.response?.data?.message
      if (typeof backendMessage === 'string' && backendMessage.trim() !== '') {
        aiParseError.value = backendMessage
        return
      }
      if (!error.response) {
        aiParseError.value = t('errors.network')
        return
      }
    }
    aiParseError.value = t('orders.create.aiBox.extractFailed')
  } finally {
    isParsingAiText.value = false
  }
}

async function handleSubmit(): Promise<void> {
  if (isSubmitting.value || !validateForm()) {
    return
  }

  isSubmitting.value = true
  clearFieldErrors()

  try {
    const payload = buildPayload()
    const response = await createOrder(payload)

    await router.replace({
      name: 'orders',
      query: {
        created: '1',
        ...(response?.order?.order_number ? { order_number: response.order.order_number } : {}),
      },
    })
  } catch (error) {
    if (axios.isAxiosError(error)) {
      const status = error.response?.status

      if (status === 401) {
        return
      }

      if (status === 403) {
        generalError.value = t('orders.errors.forbidden')
        return
      }

      if (status === 422 || status === 429 || !error.response) {
        const knownFields: string[] = [
          'items',
          'discount',
          'notes',
          ...(customerMode.value === 'existing'
            ? ['customer_id']
            : [
                'new_customer.name',
                'new_customer.phone',
                'new_customer.email',
                'new_customer.address',
                'new_customer.notes',
              ]),
          ...orderItems.value.flatMap((_, idx) => [
            `items.${idx}.product_id`,
            `items.${idx}.quantity`,
            `items.${idx}.unit_price`,
          ]),
        ]
        const parsed = extractApiErrors(error, t, knownFields)
        generalError.value = parsed.general
        Object.assign(fieldErrors, parsed.fields)
        return
      }
    }

    generalError.value = t('orders.errors.createFailed')
  } finally {
    isSubmitting.value = false
  }
}

watch(
  () => authStore.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated) {
      if (!hasLoadedCustomers.value) {
        void fetchCustomerLookup('')
      }
      if (!hasLoadedProducts.value) {
        void fetchProductLookup('')
      }
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  clearCustomerTimer()
  clearProductTimer()
  customerRequestId++
  productRequestId++
  customerAbortController?.abort()
  productAbortController?.abort()
  customerAbortController = null
  productAbortController = null
})
</script>

<template>
  <DashboardLayout>
    <div class="max-w-6xl space-y-6">
      <PageHeader
        :title="t('orders.create.title')"
        :subtitle="t('orders.create.subtitle')"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'orders' }"
            class="inline-flex items-center justify-center rounded-lg border border-line-strong bg-surface-card px-4 py-2 text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors shrink-0"
          >
            {{ t('orders.create.backToOrders') }}
          </RouterLink>
        </template>
      </PageHeader>

      <BaseAlert v-if="generalError" variant="error">
        {{ generalError }}
      </BaseAlert>

      <!-- AI Paste-to-Order Box -->
      <BaseCard padding="md" class="border-primary-200 bg-primary-50/40 space-y-4">
        <div class="flex flex-col gap-1">
          <h2 class="text-base font-semibold text-ink-primary">
            {{ t('orders.create.aiBox.title') }}
          </h2>
          <p class="text-xs text-ink-secondary leading-relaxed">
            {{ t('orders.create.aiBox.subtitle') }}
          </p>
        </div>

        <BaseAlert v-if="aiParseError" variant="error">
          {{ aiParseError }}
        </BaseAlert>

        <BaseAlert
          v-if="aiParseSuccess"
          variant="success"
          dismissible
          :dismiss-label="t('products.list.dismissNotice')"
          @dismiss="aiParseSuccess = null"
        >
          {{ aiParseSuccess }}
        </BaseAlert>

        <BaseAlert
          v-if="aiEmptyWarning"
          variant="warning"
          dismissible
          :dismiss-label="t('products.list.dismissNotice')"
          @dismiss="aiEmptyWarning = null"
        >
          {{ aiEmptyWarning }}
        </BaseAlert>

        <BaseAlert v-if="aiUnmatchedItems.length > 0" variant="warning">
          {{ t('orders.create.aiBox.unmatchedWarning', { items: aiUnmatchedItems.join('، ') }) }}
        </BaseAlert>

        <div class="space-y-3">
          <div>
            <label for="ai-order-raw-text" class="sr-only">
              {{ t('orders.create.aiBox.label') }}
            </label>
            <textarea
              id="ai-order-raw-text"
              v-model="aiRawText"
              rows="3"
              :disabled="isParsingAiText || isSubmitting"
              :placeholder="t('orders.create.aiBox.placeholder')"
              class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
              @input="aiParseError = null"
            ></textarea>
          </div>

          <div class="flex justify-end">
            <BaseButton
              type="button"
              variant="primary"
              size="sm"
              :disabled="isParsingAiText || isSubmitting"
              @click="handleParseOrderText"
            >
              {{
                isParsingAiText
                  ? t('orders.create.aiBox.extracting')
                  : t('orders.create.aiBox.extractButton')
              }}
            </BaseButton>
          </div>
        </div>
      </BaseCard>

      <form class="grid grid-cols-1 gap-6 lg:grid-cols-3" novalidate @submit.prevent="handleSubmit">
        <div class="space-y-6 lg:col-span-2">
          <!-- Customer Selection -->
          <BaseCard padding="md" class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <h2 class="text-base font-semibold text-ink-primary">
                {{ t('orders.create.customerSection') }}
              </h2>

              <div
                role="group"
                :aria-label="t('orders.create.customerSection')"
                class="inline-flex rounded-lg border border-line bg-surface-subtle p-1"
              >
                <button
                  type="button"
                  :aria-pressed="customerMode === 'existing'"
                  class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                  :class="
                    customerMode === 'existing'
                      ? 'bg-primary-600 text-white shadow-sm'
                      : 'text-ink-secondary hover:text-ink-primary'
                  "
                  :disabled="isSubmitting"
                  @click="switchCustomerMode('existing')"
                >
                  {{ t('orders.create.existingCustomerTab') }}
                </button>
                <button
                  type="button"
                  :aria-pressed="customerMode === 'new'"
                  class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                  :class="
                    customerMode === 'new'
                      ? 'bg-primary-600 text-white shadow-sm'
                      : 'text-ink-secondary hover:text-ink-primary'
                  "
                  :disabled="isSubmitting"
                  @click="switchCustomerMode('new')"
                >
                  {{ t('orders.create.newCustomerTab') }}
                </button>
              </div>
            </div>

            <!-- Mode A: Existing Customer -->
            <div v-if="customerMode === 'existing'" class="space-y-3">
              <div
                v-if="selectedCustomer"
                class="rounded-lg border border-primary-200 bg-primary-50 p-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
              >
                <div class="space-y-1">
                  <div class="text-xs font-medium text-primary-700">
                    {{ t('orders.create.selectedCustomerLabel') }}
                  </div>
                  <div class="text-sm font-semibold text-ink-primary">
                    {{ selectedCustomer.name }}
                  </div>
                  <div class="flex flex-wrap items-center gap-3 text-xs text-ink-secondary">
                    <span dir="ltr">{{ selectedCustomer.phone }}</span>
                    <span v-if="selectedCustomer.email" dir="ltr">{{ selectedCustomer.email }}</span>
                  </div>
                </div>

                <BaseButton
                  variant="secondary"
                  size="sm"
                  class="self-start sm:self-auto"
                  :disabled="isSubmitting"
                  @click="clearSelectedCustomer"
                >
                  {{ t('orders.create.changeCustomer') }}
                </BaseButton>
              </div>

              <div v-else class="space-y-3">
                <div>
                  <label for="customer-lookup-search" class="sr-only">
                    {{ t('orders.create.customerSearchLabel') }}
                  </label>
                  <input
                    id="customer-lookup-search"
                    v-model="customerSearch"
                    type="search"
                    :disabled="isSubmitting"
                    :aria-invalid="Boolean(fieldErrors.customer_id)"
                    :aria-describedby="fieldErrors.customer_id ? 'order-customer-error' : undefined"
                    :placeholder="t('orders.create.customerSearchPlaceholder')"
                    class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                    @input="handleCustomerSearchInput"
                  />
                </div>

                <BaseAlert v-if="customerLookupError" variant="error">
                  <span class="text-xs">{{ customerLookupError }}</span>
                  <template #actions>
                    <BaseButton
                      variant="secondary"
                      size="sm"
                      @click="fetchCustomerLookup()"
                    >
                      {{ t('dashboard.retry') }}
                    </BaseButton>
                  </template>
                </BaseAlert>

                <div v-else-if="isSearchingCustomers" class="text-xs text-ink-secondary py-2">
                  {{ t('orders.create.loadingCustomers') }}
                </div>

                <div
                  v-else-if="customerResults.length === 0"
                  class="rounded-lg border border-line bg-surface-subtle/60 px-4 py-5 text-center text-xs text-ink-secondary"
                >
                  {{ t('orders.empty.customers') }}
                </div>

                <ul v-else class="divide-y divide-line rounded-lg border border-line bg-surface-card max-h-56 overflow-y-auto">
                  <li
                    v-for="customer in customerResults"
                    :key="customer.id"
                    class="flex items-center justify-between gap-3 px-3.5 py-2.5 hover:bg-surface-subtle/60 transition-colors"
                  >
                    <div class="min-w-0">
                      <div class="text-sm font-medium text-ink-primary truncate">
                        {{ customer.name }}
                      </div>
                      <div class="flex flex-wrap items-center gap-2 text-xs text-ink-secondary">
                        <span dir="ltr">{{ customer.phone }}</span>
                        <span v-if="customer.email" dir="ltr" class="truncate">{{ customer.email }}</span>
                      </div>
                    </div>
                    <button
                      type="button"
                      class="shrink-0 rounded-lg border border-line-strong bg-surface-card px-3 py-1.5 text-xs font-medium text-ink-primary hover:bg-primary-600 hover:border-primary-600 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
                      :disabled="isSubmitting"
                      @click="selectCustomer(customer)"
                    >
                      {{ t('orders.create.selectCustomer') }}
                    </button>
                  </li>
                </ul>
              </div>

              <p
                v-if="fieldErrors.customer_id"
                id="order-customer-error"
                role="alert"
                class="text-xs text-red-600"
              >
                {{ fieldErrors.customer_id }}
              </p>
            </div>

            <!-- Mode B: New Customer -->
            <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label for="new-customer-name" class="block text-xs font-medium text-ink-primary mb-1.5">
                  {{ t('orders.create.customerName') }}
                </label>
                <input
                  id="new-customer-name"
                  v-model="newCustomer.name"
                  type="text"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors['new_customer.name'])"
                  :aria-describedby="fieldErrors['new_customer.name'] ? 'new-customer-name-error' : undefined"
                  :placeholder="t('orders.create.customerNamePlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                  :class="fieldErrors['new_customer.name'] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearErrorKey('new_customer.name')"
                />
                <p
                  v-if="fieldErrors['new_customer.name']"
                  id="new-customer-name-error"
                  class="mt-1 text-xs text-red-600"
                >
                  {{ fieldErrors['new_customer.name'] }}
                </p>
              </div>

              <div>
                <label for="new-customer-phone" class="block text-xs font-medium text-ink-primary mb-1.5">
                  {{ t('orders.create.customerPhone') }}
                </label>
                <input
                  id="new-customer-phone"
                  v-model="newCustomer.phone"
                  type="text"
                  dir="ltr"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors['new_customer.phone'])"
                  :aria-describedby="fieldErrors['new_customer.phone'] ? 'new-customer-phone-error' : undefined"
                  :placeholder="t('orders.create.customerPhonePlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                  :class="fieldErrors['new_customer.phone'] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearErrorKey('new_customer.phone')"
                />
                <p
                  v-if="fieldErrors['new_customer.phone']"
                  id="new-customer-phone-error"
                  class="mt-1 text-xs text-red-600"
                >
                  {{ fieldErrors['new_customer.phone'] }}
                </p>
              </div>

              <div class="sm:col-span-2">
                <label for="new-customer-email" class="block text-xs font-medium text-ink-primary mb-1.5">
                  {{ t('orders.create.customerEmail') }}
                </label>
                <input
                  id="new-customer-email"
                  v-model="newCustomer.email"
                  type="email"
                  dir="ltr"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors['new_customer.email'])"
                  :aria-describedby="fieldErrors['new_customer.email'] ? 'new-customer-email-error' : undefined"
                  :placeholder="t('orders.create.customerEmailPlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                  :class="fieldErrors['new_customer.email'] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearErrorKey('new_customer.email')"
                />
                <p
                  v-if="fieldErrors['new_customer.email']"
                  id="new-customer-email-error"
                  class="mt-1 text-xs text-red-600"
                >
                  {{ fieldErrors['new_customer.email'] }}
                </p>
              </div>

              <div class="sm:col-span-2">
                <label for="new-customer-address" class="block text-xs font-medium text-ink-primary mb-1.5">
                  {{ t('orders.create.customerAddress') }}
                </label>
                <textarea
                  id="new-customer-address"
                  v-model="newCustomer.address"
                  rows="2"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors['new_customer.address'])"
                  :aria-describedby="fieldErrors['new_customer.address'] ? 'new-customer-address-error' : undefined"
                  :placeholder="t('orders.create.customerAddressPlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                  :class="fieldErrors['new_customer.address'] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearErrorKey('new_customer.address')"
                ></textarea>
                <p
                  v-if="fieldErrors['new_customer.address']"
                  id="new-customer-address-error"
                  class="mt-1 text-xs text-red-600"
                >
                  {{ fieldErrors['new_customer.address'] }}
                </p>
              </div>

              <div class="sm:col-span-2">
                <label for="new-customer-notes" class="block text-xs font-medium text-ink-primary mb-1.5">
                  {{ t('orders.create.customerNotes') }}
                </label>
                <input
                  id="new-customer-notes"
                  v-model="newCustomer.notes"
                  type="text"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors['new_customer.notes'])"
                  :aria-describedby="fieldErrors['new_customer.notes'] ? 'new-customer-notes-error' : undefined"
                  :placeholder="t('orders.create.customerNotesPlaceholder')"
                  class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                  :class="fieldErrors['new_customer.notes'] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                  @input="clearErrorKey('new_customer.notes')"
                />
                <p
                  v-if="fieldErrors['new_customer.notes']"
                  id="new-customer-notes-error"
                  class="mt-1 text-xs text-red-600"
                >
                  {{ fieldErrors['new_customer.notes'] }}
                </p>
              </div>
            </div>
          </BaseCard>

          <!-- Product Search & Selection -->
          <BaseCard padding="md" class="space-y-4">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.create.productsSection') }}
            </h2>

            <div>
              <label for="product-lookup-search" class="sr-only">
                {{ t('orders.create.productSearchLabel') }}
              </label>
              <input
                id="product-lookup-search"
                v-model="productSearch"
                type="search"
                :disabled="isSubmitting"
                :placeholder="t('orders.create.productSearchPlaceholder')"
                class="w-full rounded-lg border border-line-strong bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:border-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                @input="handleProductSearchInput"
              />
            </div>

            <BaseAlert v-if="productLookupError" variant="error">
              <span class="text-xs">{{ productLookupError }}</span>
              <template #actions>
                <BaseButton
                  variant="secondary"
                  size="sm"
                  @click="fetchProductLookup()"
                >
                  {{ t('dashboard.retry') }}
                </BaseButton>
              </template>
            </BaseAlert>

            <div v-else-if="isSearchingProducts" class="text-xs text-ink-secondary py-2">
              {{ t('orders.create.loadingProducts') }}
            </div>

            <div
              v-else-if="productResults.length === 0"
              class="rounded-lg border border-line bg-surface-subtle/60 px-4 py-5 text-center text-xs text-ink-secondary"
            >
              {{ t('orders.empty.products') }}
            </div>

            <ul v-else class="divide-y divide-line rounded-lg border border-line bg-surface-card max-h-60 overflow-y-auto">
              <li
                v-for="product in productResults"
                :key="product.id"
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between px-3.5 py-2.5 hover:bg-surface-subtle/60 transition-colors"
              >
                <div class="min-w-0">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-medium text-ink-primary">{{ product.name }}</span>
                    <span
                      v-if="product.sku"
                      dir="ltr"
                      class="rounded bg-surface-subtle px-1.5 py-0.5 text-xs text-ink-secondary"
                    >
                      {{ product.sku }}
                    </span>
                  </div>
                  <div class="text-xs font-medium text-primary-600 mt-0.5">
                    {{ formatToman(product.price, t('orders.currency')) }}
                  </div>
                </div>

                <button
                  type="button"
                  :disabled="isSubmitting || addedProductIds.has(product.id)"
                  class="self-start sm:self-auto shrink-0 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                  :class="
                    addedProductIds.has(product.id)
                      ? 'border-line bg-surface-subtle text-ink-muted cursor-not-allowed'
                      : 'border-line-strong bg-surface-card text-ink-primary hover:bg-primary-600 hover:border-primary-600 hover:text-white'
                  "
                  @click="addProductToOrder(product)"
                >
                  {{ addedProductIds.has(product.id) ? t('orders.create.addedProduct') : t('orders.create.addProduct') }}
                </button>
              </li>
            </ul>
          </BaseCard>

          <!-- Order Items -->
          <BaseCard padding="md" class="space-y-4">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.create.itemsSection') }}
            </h2>

            <p
              v-if="fieldErrors.items"
              id="order-items-error"
              role="alert"
              class="text-xs text-red-600"
            >
              {{ fieldErrors.items }}
            </p>

            <div
              v-if="orderItems.length === 0"
              class="rounded-lg border border-dashed border-line-strong bg-surface-subtle/50 px-4 py-8 text-center text-xs text-ink-secondary"
            >
              {{ t('orders.create.emptyItems') }}
            </div>

            <div v-else class="space-y-3">
              <div
                v-for="(item, index) in orderItems"
                :key="item.product_id"
                class="rounded-lg border border-line bg-surface-subtle/40 p-4 space-y-3"
              >
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="text-sm font-semibold text-ink-primary">{{ item.product_name }}</span>
                      <span
                        v-if="item.product_sku"
                        dir="ltr"
                        class="rounded bg-surface-subtle px-1.5 py-0.5 text-xs text-ink-secondary"
                      >
                        {{ item.product_sku }}
                      </span>
                    </div>
                    <div class="text-xs text-ink-secondary mt-0.5">
                      {{
                        t('orders.create.defaultPrice', {
                          price: formatToman(item.default_price, t('orders.currency')),
                        })
                      }}
                    </div>
                  </div>

                  <button
                    type="button"
                    class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 transition-colors"
                    :disabled="isSubmitting"
                    @click="removeOrderItem(index)"
                  >
                    {{ t('orders.create.removeItem') }}
                  </button>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 items-start">
                  <!-- Quantity -->
                  <div>
                    <label :for="`item-qty-${item.product_id}`" class="block text-xs font-medium text-ink-secondary mb-1">
                      {{ t('orders.fields.quantity') }}
                    </label>
                    <div class="flex items-center gap-1.5">
                      <button
                        type="button"
                        class="rounded-lg border border-line-strong bg-surface-card px-2.5 py-2 text-sm text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-40 transition-colors"
                        :aria-label="t('orders.create.decreaseQty')"
                        :disabled="isSubmitting"
                        @click="stepQuantity(index, -1)"
                      >
                        −
                      </button>
                      <input
                        :id="`item-qty-${item.product_id}`"
                        v-model="item.quantity_input"
                        type="text"
                        inputmode="numeric"
                        dir="ltr"
                        :disabled="isSubmitting"
                        :aria-invalid="Boolean(fieldErrors[`items.${index}.quantity`])"
                        :aria-describedby="
                          fieldErrors[`items.${index}.quantity`]
                            ? `item-qty-error-${item.product_id}`
                            : undefined
                        "
                        class="w-full rounded-lg border bg-surface-card px-3 py-2 text-center text-sm text-ink-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
                        :class="fieldErrors[`items.${index}.quantity`] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                        @input="clearErrorKey(`items.${index}.quantity`)"
                      />
                      <button
                        type="button"
                        class="rounded-lg border border-line-strong bg-surface-card px-2.5 py-2 text-sm text-ink-primary hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-40 transition-colors"
                        :aria-label="t('orders.create.increaseQty')"
                        :disabled="isSubmitting"
                        @click="stepQuantity(index, 1)"
                      >
                        +
                      </button>
                    </div>
                    <p
                      v-if="fieldErrors[`items.${index}.quantity`]"
                      :id="`item-qty-error-${item.product_id}`"
                      class="mt-1 text-xs text-red-600"
                    >
                      {{ fieldErrors[`items.${index}.quantity`] }}
                    </p>
                  </div>

                  <!-- Unit price override -->
                  <div>
                    <label :for="`item-price-${item.product_id}`" class="block text-xs font-medium text-ink-secondary mb-1">
                      {{ t('orders.fields.unitPrice') }} ({{ t('orders.currency') }})
                    </label>
                    <input
                      :id="`item-price-${item.product_id}`"
                      v-model="item.unit_price_input"
                      type="text"
                      inputmode="numeric"
                      dir="ltr"
                      :disabled="isSubmitting"
                      :aria-invalid="Boolean(fieldErrors[`items.${index}.unit_price`])"
                      :aria-describedby="
                        fieldErrors[`items.${index}.unit_price`]
                          ? `item-price-error-${item.product_id}`
                          : undefined
                      "
                      :placeholder="
                        t('orders.create.overridePricePlaceholder', {
                          price: formatInteger(item.default_price),
                        })
                      "
                      class="w-full rounded-lg border bg-surface-card px-3 py-2 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                      :class="fieldErrors[`items.${index}.unit_price`] ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
                      @input="clearErrorKey(`items.${index}.unit_price`)"
                    />
                    <button
                      v-if="isPriceOverridden(item)"
                      type="button"
                      class="mt-1 text-xs font-medium text-primary-600 hover:text-primary-700 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                      :disabled="isSubmitting"
                      @click="revertItemPrice(index)"
                    >
                      {{ t('orders.create.revertPrice') }}
                    </button>
                    <p
                      v-if="fieldErrors[`items.${index}.unit_price`]"
                      :id="`item-price-error-${item.product_id}`"
                      class="mt-1 text-xs text-red-600"
                    >
                      {{ fieldErrors[`items.${index}.unit_price`] }}
                    </p>
                  </div>

                  <!-- Line total -->
                  <div class="sm:text-end">
                    <div class="text-xs font-medium text-ink-secondary mb-1">
                      {{ t('orders.fields.lineTotal') }}
                    </div>
                    <div class="text-sm font-semibold text-ink-primary py-2">
                      {{ formatToman(getLineTotal(item), t('orders.currency')) }}
                    </div>
                  </div>
                </div>

                <p
                  v-if="fieldErrors[`items.${index}.product_id`]"
                  role="alert"
                  class="text-xs text-red-600"
                >
                  {{ fieldErrors[`items.${index}.product_id`] }}
                </p>
              </div>
            </div>
          </BaseCard>

          <!-- Order Notes -->
          <BaseCard padding="md" class="space-y-3">
            <label for="order-notes" class="block text-base font-semibold text-ink-primary">
              {{ t('orders.create.notesSection') }}
            </label>
            <textarea
              id="order-notes"
              v-model="orderNotes"
              rows="3"
              :disabled="isSubmitting"
              :aria-invalid="Boolean(fieldErrors.notes)"
              :aria-describedby="fieldErrors.notes ? 'order-notes-error' : undefined"
              :placeholder="t('orders.create.notesPlaceholder')"
              class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 transition-colors"
              :class="fieldErrors.notes ? 'border-red-500' : 'border-line-strong focus:border-primary-600'"
              @input="clearErrorKey('notes')"
            ></textarea>
            <p v-if="fieldErrors.notes" id="order-notes-error" class="text-xs text-red-600">
              {{ fieldErrors.notes }}
            </p>
          </BaseCard>
        </div>

        <!-- Financial Summary & Submit -->
        <div class="space-y-6">
          <BaseCard padding="md" class="space-y-5 lg:sticky lg:top-6">
            <h2 class="text-base font-semibold text-ink-primary">
              {{ t('orders.create.summarySection') }}
            </h2>

            <dl class="space-y-3 text-sm">
              <div class="flex items-center justify-between text-ink-secondary">
                <dt>{{ t('orders.create.itemsCount') }}</dt>
                <dd class="font-semibold text-ink-primary">{{ formatInteger(orderItems.length) }}</dd>
              </div>

              <div class="flex items-center justify-between text-ink-secondary">
                <dt>{{ t('orders.fields.subtotal') }}</dt>
                <dd class="font-semibold text-ink-primary">
                  {{ formatToman(subtotal, t('orders.currency')) }}
                </dd>
              </div>
            </dl>

            <div>
              <label for="order-discount" class="block text-xs font-medium text-ink-primary mb-1.5">
                {{ t('orders.fields.discount') }} ({{ t('orders.currency') }})
              </label>
              <input
                id="order-discount"
                v-model="discountInput"
                type="text"
                inputmode="numeric"
                dir="ltr"
                :disabled="isSubmitting"
                :aria-invalid="Boolean(fieldErrors.discount || discountExceedsSubtotal)"
                :aria-describedby="
                  fieldErrors.discount
                    ? 'order-discount-error'
                    : discountExceedsSubtotal
                      ? 'order-discount-exceeds-error'
                      : undefined
                "
                :placeholder="t('orders.create.discountPlaceholder')"
                class="w-full rounded-lg border bg-surface-card px-3.5 py-2.5 text-sm text-ink-primary placeholder:text-ink-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:bg-surface-subtle disabled:opacity-60 text-start transition-colors"
                :class="
                  fieldErrors.discount || discountExceedsSubtotal
                    ? 'border-red-500'
                    : 'border-line-strong focus:border-primary-600'
                "
                @input="clearErrorKey('discount')"
              />
              <p class="mt-1 text-xs text-ink-muted">
                {{ t('orders.create.discountHint') }}
              </p>
              <p v-if="fieldErrors.discount" id="order-discount-error" class="mt-1 text-xs text-red-600">
                {{ fieldErrors.discount }}
              </p>
              <p
                v-else-if="discountExceedsSubtotal"
                id="order-discount-exceeds-error"
                class="mt-1 text-xs text-red-600"
              >
                {{ t('orders.validation.discountExceedsSubtotal') }}
              </p>
            </div>

            <div class="border-t border-line pt-4 flex items-center justify-between">
              <span class="text-sm font-semibold text-ink-primary">
                {{ t('orders.fields.total') }}
              </span>
              <span class="text-lg font-bold text-primary-600">
                {{ formatToman(finalTotal, t('orders.currency')) }}
              </span>
            </div>

            <div class="space-y-2.5 pt-2">
              <BaseButton type="submit" :disabled="isSubmitting" class="w-full">
                {{ isSubmitting ? t('orders.create.submitting') : t('orders.create.submitButton') }}
              </BaseButton>

              <RouterLink
                :to="{ name: 'orders' }"
                :aria-disabled="isSubmitting ? 'true' : undefined"
                :class="isSubmitting ? 'pointer-events-none opacity-50' : ''"
                class="block w-full rounded-lg border border-line-strong bg-surface-card px-4 py-2 text-center text-sm font-medium text-ink-primary shadow-sm hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 transition-colors"
              >
                {{ t('orders.create.cancel') }}
              </RouterLink>
            </div>
          </BaseCard>
        </div>
      </form>
    </div>
  </DashboardLayout>
</template>
