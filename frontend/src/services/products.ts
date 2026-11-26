import { api } from './api'
import type { PaginatedResponse, PaginationQuery } from '../types/pagination'

export interface ProductLookupItem {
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

export interface ProductLookupQuery extends PaginationQuery {
  search?: string
}

export type ProductLookupResponse = PaginatedResponse<ProductLookupItem>

export async function searchActiveProducts(
  query?: ProductLookupQuery,
): Promise<ProductLookupResponse> {
  const { data } = await api.get<ProductLookupResponse>('/products', {
    params: {
      ...query,
      is_active: 1,
    },
  })
  return data
}
