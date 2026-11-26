import axios from 'axios'
import type { ApiValidationError } from '../types/auth'

const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export function isValidEmail(email: string): boolean {
  return EMAIL_REGEX.test(email.trim())
}

export function getSafeRedirectPath(value: unknown): string | undefined {
  if (typeof value !== 'string') {
    return undefined
  }

  const trimmed = value.trim()

  if (!trimmed.startsWith('/') || trimmed.startsWith('//') || trimmed.includes('\\')) {
    return undefined
  }

  const basePath = trimmed.split(/[?#]/)[0]

  if (basePath === '/' || basePath === '/login' || basePath === '/register') {
    return undefined
  }

  return trimmed
}

export interface ParsedApiErrors {
  general: string | null
  fields: Record<string, string>
}

export function extractApiErrors(
  error: unknown,
  t: (key: string) => string,
): ParsedApiErrors {
  if (!axios.isAxiosError(error)) {
    return { general: t('errors.generic'), fields: {} }
  }

  if (!error.response) {
    return { general: t('errors.network'), fields: {} }
  }

  const status = error.response.status

  if (status === 429) {
    return { general: t('errors.rateLimit'), fields: {} }
  }

  if (status === 422) {
    const data = error.response.data as ApiValidationError | undefined
    const fields: Record<string, string> = {}

    if (data?.errors) {
      for (const [key, messages] of Object.entries(data.errors)) {
        if (Array.isArray(messages) && messages.length > 0) {
          fields[key] = messages[0]
        }
      }
    }

    const general =
      Object.keys(fields).length === 0 && data?.message ? data.message : null

    return { general, fields }
  }

  return { general: t('errors.generic'), fields: {} }
}
