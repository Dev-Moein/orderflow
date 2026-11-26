import type { PaginatedResponse, PaginationQuery } from './pagination'

export interface Product {
  id: number
  name: string
  sku: string | null
  price: number
  description: string | null
  is_active: boolean
  deleted_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface ProductListQuery extends PaginationQuery {
  search?: string
  archived?: 0 | 1
  is_active?: 0 | 1
}

export interface ProductPayload {
  name: string
  sku?: string | null
  price: number
  description?: string | null
  is_active?: boolean
}

export type ProductListResponse = PaginatedResponse<Product>

export interface ProductResponse {
  product: Product
}

export interface ProductArchiveResponse {
  message: string
}
