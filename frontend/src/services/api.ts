import axios from 'axios'

export const AUTH_TOKEN_KEY = 'orderflow_auth_token'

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
    const token = getStoredToken()

    if (token) {
      config.headers.set('Authorization', `Bearer ${token}`)
    }
  }

  return config
})
