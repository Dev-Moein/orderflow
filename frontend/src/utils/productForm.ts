import type { ProductPayload } from '../types/product'
import { normalizeDigits } from './formatters'

export const MAX_PRODUCT_NAME_LENGTH = 255
export const MAX_PRODUCT_SKU_LENGTH = 100
export const MIN_PRODUCT_PRICE = 1
export const MAX_PRODUCT_PRICE = 10000000000
export const MAX_PRODUCT_DESCRIPTION_LENGTH = 2000

export interface ProductFormState {
  name: string
  sku: string
  price: string
  description: string
  is_active: boolean
}

export function parseStrictPositiveInt(raw: string): number | null {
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

export function validateProductForm(
  form: ProductFormState,
  t: (key: string) => string,
): Record<string, string> {
  const errors: Record<string, string> = {}

  const trimmedName = form.name.trim()
  const trimmedSku = form.sku.trim()
  const trimmedDescription = form.description.trim()
  const parsedPrice = parseStrictPositiveInt(form.price)

  if (!trimmedName) {
    errors.name = t('validation.required')
  } else if (trimmedName.length > MAX_PRODUCT_NAME_LENGTH) {
    errors.name = t('products.validation.nameMax')
  }

  if (trimmedSku.length > MAX_PRODUCT_SKU_LENGTH) {
    errors.sku = t('products.validation.skuMax')
  }

  if (parsedPrice === null) {
    errors.price = t('validation.required')
  } else if (Number.isNaN(parsedPrice)) {
    errors.price = t('products.validation.priceInteger')
  } else if (parsedPrice < MIN_PRODUCT_PRICE) {
    errors.price = t('products.validation.priceMin')
  } else if (parsedPrice > MAX_PRODUCT_PRICE) {
    errors.price = t('products.validation.priceMax')
  }

  if (trimmedDescription.length > MAX_PRODUCT_DESCRIPTION_LENGTH) {
    errors.description = t('products.validation.descriptionMax')
  }

  return errors
}

export function buildProductPayload(form: ProductFormState): ProductPayload {
  const trimmedSku = form.sku.trim()
  const trimmedDescription = form.description.trim()
  const parsedPrice = Number(normalizeDigits(form.price.trim()))

  return {
    name: form.name.trim(),
    sku: trimmedSku !== '' ? trimmedSku : null,
    price: parsedPrice,
    description: trimmedDescription !== '' ? trimmedDescription : null,
    is_active: form.is_active,
  }
}
