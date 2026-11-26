import axios, { type AxiosError } from 'axios'

export const AUTH_TOKEN_KEY = 'orderflow_auth_token'

type TokenProvider = () => string | null
type UnauthorizedHandler = (failedToken: string | null) => void

let tokenProvider: TokenProvider | null = null
let unauthorizedHandler: UnauthorizedHandler | null = null
let isHandlingUnauthorized = false

const requestTokens = new WeakMap<object, string | null>()

function extractBearerToken(headerValue: unknown): string | null {
  if (typeof headerValue !== 'string') {
    return null
  }

  const match = headerValue.match(/^Bearer\s+(.+)$/i)
  return match ? match[1] : null
}

export function configureApiAuth(options: {
  getToken: TokenProvider
  onUnauthorized: UnauthorizedHandler
}): void {
  tokenProvider = options.getToken
  unauthorizedHandler = options.onUnauthorized
}

export function getStoredToken(): string | null {
  try {
    return localStorage.getItem(AUTH_TOKEN_KEY)
  } catch {
    return null
  }
}

export function setStoredToken(token: string): void {
  try {
    localStorage.setItem(AUTH_TOKEN_KEY, token)
  } catch {
    // Ignore storage failures when persistent storage is unavailable
  }
}

export function clearStoredToken(): void {
  try {
    localStorage.removeItem(AUTH_TOKEN_KEY)
  } catch {
    // Ignore storage failures when persistent storage is unavailable
  }
}

export const api = axios.create({
  baseURL: '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

api.interceptors.request.use((config) => {
  if (!config.headers.has('Authorization')) {
    const token = tokenProvider ? tokenProvider() : getStoredToken()

    if (token) {
      config.headers.set('Authorization', `Bearer ${token}`)
    }
  }

  requestTokens.set(config, extractBearerToken(config.headers.get('Authorization')))

  return config
})

const AUTH_PUBLIC_ENDPOINTS = ['/auth/login', '/auth/register']

api.interceptors.response.use(
  (response) => response,
  (error: AxiosError) => {
    const status = error.response?.status
    const requestUrl = (error.config?.url ?? '').split('?')[0]
    const isPublicAuthRequest = AUTH_PUBLIC_ENDPOINTS.some((path) =>
      requestUrl.endsWith(path),
    )

    if (status === 401 && !isPublicAuthRequest && unauthorizedHandler && !isHandlingUnauthorized) {
      const failedToken = error.config
        ? (requestTokens.get(error.config) ?? extractBearerToken(error.config.headers?.get?.('Authorization')))
        : null

      const activeToken = tokenProvider ? tokenProvider() : getStoredToken()
      const isActiveSessionToken = Boolean(activeToken && failedToken === activeToken)

      if (isActiveSessionToken) {
        isHandlingUnauthorized = true
        try {
          unauthorizedHandler(failedToken)
        } finally {
          queueMicrotask(() => {
            isHandlingUnauthorized = false
          })
        }
      }
    }

    return Promise.reject(error)
  },
)
