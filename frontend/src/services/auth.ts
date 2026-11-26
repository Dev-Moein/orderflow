import { api } from './api'
import type {
  AuthResponse,
  LoginPayload,
  LogoutResponse,
  RegisterPayload,
  UserResponse,
} from '../types/auth'

export async function register(payload: RegisterPayload): Promise<AuthResponse> {
  const { data } = await api.post<AuthResponse>('/auth/register', payload)
  return data
}

export async function login(payload: LoginPayload): Promise<AuthResponse> {
  const { data } = await api.post<AuthResponse>('/auth/login', payload)
  return data
}

export async function logout(): Promise<LogoutResponse> {
  const { data } = await api.post<LogoutResponse>('/auth/logout')
  return data
}

export async function fetchUser(): Promise<UserResponse> {
  const { data } = await api.get<UserResponse>('/auth/user')
  return data
}
