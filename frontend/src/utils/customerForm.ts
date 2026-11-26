import type { CustomerPayload } from '../types/customer'
import { isValidEmail } from './authForm'

export const MAX_CUSTOMER_NAME_LENGTH = 255
export const MAX_CUSTOMER_PHONE_LENGTH = 30
export const MAX_CUSTOMER_EMAIL_LENGTH = 255
export const MAX_CUSTOMER_ADDRESS_LENGTH = 1000
export const MAX_CUSTOMER_NOTES_LENGTH = 2000

export interface CustomerFormState {
  name: string
  phone: string
  email: string
  address: string
  notes: string
}

export function validateCustomerForm(
  form: CustomerFormState,
  t: (key: string) => string,
): Record<string, string> {
  const errors: Record<string, string> = {}

  const trimmedName = form.name.trim()
  const trimmedPhone = form.phone.trim()
  const trimmedEmail = form.email.trim()
  const trimmedAddress = form.address.trim()
  const trimmedNotes = form.notes.trim()

  if (!trimmedName) {
    errors.name = t('validation.required')
  } else if (trimmedName.length > MAX_CUSTOMER_NAME_LENGTH) {
    errors.name = t('customers.validation.nameMax')
  }

  if (!trimmedPhone) {
    errors.phone = t('validation.required')
  } else if (trimmedPhone.length > MAX_CUSTOMER_PHONE_LENGTH) {
    errors.phone = t('customers.validation.phoneMax')
  }

  if (trimmedEmail) {
    if (trimmedEmail.length > MAX_CUSTOMER_EMAIL_LENGTH) {
      errors.email = t('customers.validation.emailMax')
    } else if (!isValidEmail(trimmedEmail)) {
      errors.email = t('validation.email')
    }
  }

  if (trimmedAddress.length > MAX_CUSTOMER_ADDRESS_LENGTH) {
    errors.address = t('customers.validation.addressMax')
  }

  if (trimmedNotes.length > MAX_CUSTOMER_NOTES_LENGTH) {
    errors.notes = t('customers.validation.notesMax')
  }

  return errors
}

export function buildCustomerPayload(form: CustomerFormState): CustomerPayload {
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
