import { api } from './api'
import type { PaginationQuery } from '../types/pagination'
import type {
  Product,
  ProductArchiveResponse,
  ProductListQuery,
  ProductListResponse,
  ProductPayload,
  ProductResponse,
} from '../types/product'

export type ProductLookupItem = Product

export interface ProductLookupQuery extends PaginationQuery {
  search?: string
}

export type ProductLookupResponse = ProductListResponse

export async function searchActiveProducts(
  query?: ProductLookupQuery,
  options?: { signal?: AbortSignal },
): Promise<ProductLookupResponse> {
  const { data } = await api.get<ProductLookupResponse>('/products', {
    params: {
      ...query,
      is_active: 1,
    },
    signal: options?.signal,
  })
  return data
}

export async function listProducts(
  query?: ProductListQuery,
  options?: { signal?: AbortSignal },
): Promise<ProductListResponse> {
  const { data } = await api.get<ProductListResponse>('/products', {
    params: query,
    signal: options?.signal,
  })
  return data
}

export async function getProduct(
  id: number,
  options?: { signal?: AbortSignal },
): Promise<ProductResponse> {
  const { data } = await api.get<ProductResponse>(`/products/${id}`, {
    signal: options?.signal,
  })
  return data
}

export async function createProduct(
  payload: ProductPayload,
): Promise<ProductResponse> {
  const { data } = await api.post<ProductResponse>('/products', payload)
  return data
}

export async function updateProduct(
  id: number,
  payload: ProductPayload,
): Promise<ProductResponse> {
  const { data } = await api.put<ProductResponse>(`/products/${id}`, payload)
  return data
}

export async function archiveProduct(
  id: number,
): Promise<ProductArchiveResponse> {
  const { data } = await api.delete<ProductArchiveResponse>(`/products/${id}`)
  return data
}

export async function restoreProduct(id: number): Promise<ProductResponse> {
  const { data } = await api.post<ProductResponse>(`/products/${id}/restore`)
  return data
}
