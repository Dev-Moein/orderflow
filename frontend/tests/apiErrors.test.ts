import { AxiosError, AxiosHeaders } from 'axios'
import { describe, expect, it } from 'vitest'
import { extractApiErrors } from '../src/utils/authForm'

const t = (key: string): string => `tr:${key}`

function makeAxiosError(status: number, data: unknown): AxiosError {
  return new AxiosError(
    'Request failed',
    'ERR_BAD_REQUEST',
    undefined,
    undefined,
    {
      status,
      statusText: 'Error',
      headers: new AxiosHeaders(),
      config: { headers: new AxiosHeaders() },
      data,
    },
  )
}

describe('extractApiErrors', () => {
  it('extracts valid 422 field errors without duplicating into general when all fields are known', () => {
    const error = makeAxiosError(422, {
      message: 'The given data was invalid.',
      errors: {
        email: ['The email field is required.'],
        password: ['Password is too short.'],
      },
    })

    const parsed = extractApiErrors(error, t, ['email', 'password'])

    expect(parsed.general).toBeNull()
    expect(parsed.fields).toEqual({
      email: 'The email field is required.',
      password: 'Password is too short.',
    })
  })

  it('surfaces unmapped 422 field errors through general', () => {
    const error = makeAxiosError(422, {
      message: 'Validation failed.',
      errors: {
        device_name: ['Invalid device name.'],
        email: ['Invalid email.'],
      },
    })

    const parsed = extractApiErrors(error, t, ['email', 'password'])

    expect(parsed.general).toBe('Invalid device name.')
    expect(parsed.fields.email).toBe('Invalid email.')
  })

  it('handles malformed or unexpected response shapes without crashing', () => {
    const stringBody422 = makeAxiosError(422, '<html>Bad Gateway</html>')
    expect(extractApiErrors(stringBody422, t)).toEqual({
      general: 'tr:errors.generic',
      fields: {},
    })

    const nullErrors422 = makeAxiosError(422, { message: '', errors: null })
    expect(extractApiErrors(nullErrors422, t)).toEqual({
      general: 'tr:errors.generic',
      fields: {},
    })

    const networkError = new AxiosError('Network Error', 'ERR_NETWORK')
    expect(extractApiErrors(networkError, t)).toEqual({
      general: 'tr:errors.network',
      fields: {},
    })

    expect(extractApiErrors(new TypeError('unexpected'), t)).toEqual({
      general: 'tr:errors.generic',
      fields: {},
    })
  })

  it('handles 401, 403, and 429 responses consistently', () => {
    const err401WithMessage = makeAxiosError(401, { message: 'Invalid token.' })
    expect(extractApiErrors(err401WithMessage, t)).toEqual({
      general: 'Invalid token.',
      fields: {},
    })

    const err403Empty = makeAxiosError(403, {})
    expect(extractApiErrors(err403Empty, t)).toEqual({
      general: 'tr:errors.unauthorized',
      fields: {},
    })

    const err429 = makeAxiosError(429, { message: 'Too many requests.' })
    expect(extractApiErrors(err429, t)).toEqual({
      general: 'tr:errors.rateLimit',
      fields: {},
    })
  })
})
