export interface Shop {
  id: number
  name: string
  description: string | null
  logo_url: string | null
  created_at: string
}

export interface ShopResponse {
  shop: Shop
}

export interface UpdateShopPayload {
  name: string
  description?: string | null
}

export interface User {
  id: number
  name: string
  email: string
  created_at: string
  shop?: Shop
}

export interface AuthResponse {
  token: string
  user: User
}

export interface UserResponse {
  user: User
}

export interface LogoutResponse {
  message: string
}

export interface LoginPayload {
  email: string
  password: string
  device_name?: string
}

export interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  shop_name?: string
  device_name?: string
}

export interface ApiValidationError {
  message: string
  errors?: Record<string, string[]>
}
