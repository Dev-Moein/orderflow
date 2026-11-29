const integerFormatter = new Intl.NumberFormat('fa-IR', {
  maximumFractionDigits: 0,
})

const dateFormatter = new Intl.DateTimeFormat('fa-IR', {
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
})

const dateTimeFormatter = new Intl.DateTimeFormat('fa-IR', {
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
})

export function formatInteger(
  value: number | null | undefined,
  fallback = '—',
): string {
  if (value === null || value === undefined || !Number.isFinite(value)) {
    return fallback
  }

  return integerFormatter.format(Math.trunc(value))
}

export function formatToman(
  amount: number | null | undefined,
  currencyLabel?: string,
  fallback = '—',
): string {
  if (amount === null || amount === undefined || !Number.isFinite(amount)) {
    return fallback
  }

  const formatted = integerFormatter.format(Math.trunc(amount))

  return currencyLabel ? `${formatted} ${currencyLabel}` : formatted
}

export function formatDate(
  value: string | null | undefined,
  fallback = '—',
): string {
  if (!value) {
    return fallback
  }

  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) {
    return fallback
  }

  return dateFormatter.format(parsed)
}

export function formatDateTime(
  value: string | null | undefined,
  fallback = '—',
): string {
  if (!value) {
    return fallback
  }

  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) {
    return fallback
  }

  return dateTimeFormatter.format(parsed)
}

const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']

export function normalizeDigits(input: string): string {
  return input
    .replace(/[۰-۹]/g, (char) => String(char.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (char) => String(char.charCodeAt(0) - 0x0660))
}

function toPersianDigits(input: string): string {
  return input.replace(/\d/g, (digit) => PERSIAN_DIGITS[Number(digit)] ?? digit)
}

export function formatJalaliDateString(
  value: string | null | undefined,
  options?: { short?: boolean },
  fallback = '—',
): string {
  if (!value) {
    return fallback
  }

  const match = value.trim().match(/^(\d{4})-(\d{2})-(\d{2})$/)
  if (!match) {
    return fallback
  }

  const [, year, month, day] = match
  if (options?.short) {
    return toPersianDigits(`${month}/${day}`)
  }

  return toPersianDigits(`${year}/${month}/${day}`)
}
