import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import * as authApi from '../services/auth'
import { clearStoredToken, getStoredToken, setStoredToken } from '../services/api'
import type { LoginPayload, RegisterPayload, User } from '../types/auth'

export const useAuthStore = defineStore('auth', () => {
  const token = ref<string | null>(getStoredToken())
  const user = ref<User | null>(null)
  const initialized = ref(false)

  let sessionVersion = 0
  let authOperationVersion = 0
  let fetchUserVersion = 0
  let fetchUserPromise: Promise<User | null> | null = null

  const isAuthenticated = computed(() => Boolean(token.value && user.value))

  function clearAuth(): void {
    sessionVersion++
    authOperationVersion++
    token.value = null
    user.value = null
    fetchUserPromise = null
    clearStoredToken()
  }

  function setAuth(newToken: string, newUser: User): void {
    sessionVersion++
    token.value = newToken
    user.value = newUser
    initialized.value = true
    fetchUserPromise = null
    setStoredToken(newToken)
  }

  async function login(payload: LoginPayload): Promise<User> {
    const opVersion = ++authOperationVersion

    try {
      const data = await authApi.login(payload)

      if (opVersion === authOperationVersion) {
        setAuth(data.token, data.user)
        return data.user
      }

      return user.value ?? data.user
    } catch (error) {
      if (opVersion === authOperationVersion) {
        clearAuth()
      }

      throw error
    }
  }

  async function register(payload: RegisterPayload): Promise<User> {
    const opVersion = ++authOperationVersion

    try {
      const data = await authApi.register(payload)

      if (opVersion === authOperationVersion) {
        setAuth(data.token, data.user)
        return data.user
      }

      return user.value ?? data.user
    } catch (error) {
      if (opVersion === authOperationVersion) {
        clearAuth()
      }

      throw error
    }
  }

  async function fetchUser(): Promise<User | null> {
    if (!token.value) {
      user.value = null
      initialized.value = true
      return null
    }

    const currentVersion = sessionVersion
    const currentToken = token.value

    if (fetchUserPromise && fetchUserVersion === currentVersion) {
      return fetchUserPromise
    }

    fetchUserVersion = currentVersion

    fetchUserPromise = (async () => {
      try {
        const data = await authApi.fetchUser()

        if (sessionVersion === currentVersion && token.value === currentToken) {
          user.value = data.user
          return data.user
        }

        return user.value
      } catch {
        if (sessionVersion === currentVersion && token.value === currentToken) {
          clearAuth()
          return null
        }

        return user.value
      } finally {
        if (sessionVersion === currentVersion) {
          initialized.value = true
        }
        if (fetchUserVersion === currentVersion) {
          fetchUserPromise = null
        }
      }
    })()

    return fetchUserPromise
  }

  async function logout(): Promise<void> {
    authOperationVersion++
    const currentVersion = sessionVersion
    const currentToken = token.value

    try {
      if (currentToken) {
        await authApi.logout()
      }
    } catch {
      // Always complete local logout even if the server request fails
    } finally {
      if (sessionVersion === currentVersion && token.value === currentToken) {
        clearAuth()
        initialized.value = true
      }
    }
  }

  return {
    token,
    user,
    initialized,
    isAuthenticated,
    login,
    register,
    fetchUser,
    logout,
    clearAuth,
  }
})
