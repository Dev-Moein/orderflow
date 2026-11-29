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
  knownFields?: readonly string[],
): ParsedApiErrors {
  if (!axios.isAxiosError(error)) {
    return { general: t('errors.generic'), fields: {} }
  }

  if (!error.response) {
    return { general: t('errors.network'), fields: {} }
  }

  const status = error.response.status
  const rawData: unknown = error.response.data
  const data =
    typeof rawData === 'object' && rawData !== null
      ? (rawData as Partial<ApiValidationError>)
      : undefined
  const dataMessage = typeof data?.message === 'string' && data.message.trim() !== '' ? data.message : null

  if (status === 429) {
    return { general: t('errors.rateLimit'), fields: {} }
  }

  if (status === 401 || status === 403) {
    return { general: dataMessage ?? t('errors.unauthorized'), fields: {} }
  }

  if (status === 422) {
    const fields: Record<string, string> = {}
    const unmappedMessages: string[] = []

    if (data?.errors && typeof data.errors === 'object') {
      for (const [key, messages] of Object.entries(data.errors)) {
        if (Array.isArray(messages) && messages.length > 0 && typeof messages[0] === 'string') {
          fields[key] = messages[0]
          if (knownFields && !knownFields.includes(key)) {
            unmappedMessages.push(messages[0])
          }
        }
      }
    }

    let general: string | null = null
    if (unmappedMessages.length > 0) {
      general = unmappedMessages[0]
    } else if (Object.keys(fields).length === 0) {
      general = dataMessage ?? t('errors.generic')
    }

    return { general, fields }
  }

  return { general: t('errors.generic'), fields: {} }
}
