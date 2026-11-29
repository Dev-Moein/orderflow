import { AxiosError, AxiosHeaders } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../src/services/auth'
import { AUTH_TOKEN_KEY } from '../src/services/api'
import { useAuthStore } from '../src/stores/auth'
import type { User } from '../src/types/auth'

vi.mock('../src/services/auth', () => ({
  login: vi.fn(),
  register: vi.fn(),
  fetchUser: vi.fn(),
  logout: vi.fn(),
}))

function makeUser(id: number, name = `User ${id}`): User {
  return {
    id,
    name,
    email: `user${id}@example.com`,
    shop: {
      id: id * 10,
      name: `Shop ${id}`,
    },
  }
}

function deferred<T>() {
  let resolve!: (value: T) => void
  let reject!: (reason?: unknown) => void
  const promise = new Promise<T>((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

describe('useAuthStore', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('invalidates pending login and register operations when clearAuth is called', async () => {
    const loginDeferred = deferred<{ token: string; user: User }>()
    const registerDeferred = deferred<{ token: string; user: User }>()
    vi.mocked(authApi.login).mockReturnValueOnce(loginDeferred.promise)
    vi.mocked(authApi.register).mockReturnValueOnce(registerDeferred.promise)

    const store = useAuthStore()

    const pendingLogin = store.login({ email: 'a@example.com', password: 'password123' })
    store.clearAuth()

    loginDeferred.resolve({ token: 'stale-login-token', user: makeUser(1) })
    await pendingLogin

    expect(store.token).toBeNull()
    expect(store.user).toBeNull()
    expect(store.isAuthenticated).toBe(false)
    expect(localStorage.getItem(AUTH_TOKEN_KEY)).toBeNull()

    const pendingRegister = store.register({
      name: 'User',
      email: 'b@example.com',
      password: 'password123',
      password_confirmation: 'password123',
    })
    store.clearAuth()

    registerDeferred.resolve({ token: 'stale-register-token', user: makeUser(2) })
    await pendingRegister

    expect(store.token).toBeNull()
    expect(store.user).toBeNull()
    expect(store.isAuthenticated).toBe(false)
    expect(localStorage.getItem(AUTH_TOKEN_KEY)).toBeNull()
  })

  it('prevents an older fetchUser response from overwriting a newer session', async () => {
    localStorage.setItem(AUTH_TOKEN_KEY, 'token-old')
    const store = useAuthStore()

    const oldFetch = deferred<{ user: User }>()
    vi.mocked(authApi.fetchUser).mockReturnValueOnce(oldFetch.promise)

    const pendingOldFetch = store.fetchUser()

    const newUser = makeUser(2, 'New Owner')
    vi.mocked(authApi.login).mockResolvedValueOnce({ token: 'token-new', user: newUser })
    await store.login({ email: 'new@example.com', password: 'password123' })

    oldFetch.resolve({ user: makeUser(1, 'Old Owner') })
    await pendingOldFetch

    expect(store.token).toBe('token-new')
    expect(store.user).toEqual(newUser)
    expect(store.isAuthenticated).toBe(true)
  })

  it('synchronizes logout and account switching across tabs via syncFromStorage', async () => {
    const store = useAuthStore()
    const owner1 = makeUser(1, 'Owner 1')
    vi.mocked(authApi.login).mockResolvedValueOnce({ token: 'token-1', user: owner1 })
    await store.login({ email: 'owner1@example.com', password: 'password123' })

    // Logout in another tab
    store.syncFromStorage(null)
    expect(store.token).toBeNull()
    expect(store.user).toBeNull()
    expect(store.initialized).toBe(true)

    // Account switch in another tab
    const owner2 = makeUser(2, 'Owner 2')
    const fetchDeferred = deferred<{ user: User }>()
    vi.mocked(authApi.fetchUser).mockReturnValueOnce(fetchDeferred.promise)

    store.syncFromStorage('token-2')
    expect(store.token).toBe('token-2')
    expect(store.user).toBeNull()

    fetchDeferred.resolve({ user: owner2 })
    await vi.waitFor(() => {
      expect(store.user).toEqual(owner2)
    })
    expect(store.isAuthenticated).toBe(true)
  })

  it('marks store initialized after clearAuth on 401 so initialization does not restart', async () => {
    localStorage.setItem(AUTH_TOKEN_KEY, 'expired-token')
    const store = useAuthStore()

    const unauthorizedError = new AxiosError(
      'Unauthorized',
      'ERR_BAD_REQUEST',
      undefined,
      undefined,
      {
        status: 401,
        statusText: 'Unauthorized',
        headers: new AxiosHeaders(),
        config: { headers: new AxiosHeaders() },
        data: { message: 'Unauthenticated.' },
      },
    )
    vi.mocked(authApi.fetchUser).mockRejectedValueOnce(unauthorizedError)

    await store.fetchUser()

    expect(store.token).toBeNull()
    expect(store.user).toBeNull()
    expect(store.initialized).toBe(true)
    expect(store.isVerifying).toBe(false)
  })
})
