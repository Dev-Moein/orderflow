import { api } from './api'
import type {
  CustomerArchiveResponse,
  CustomerListQuery,
  CustomerListResponse,
  CustomerPayload,
  CustomerResponse,
} from '../types/customer'
import type { PaginationQuery } from '../types/pagination'

export interface CustomerLookupQuery extends PaginationQuery {
  search?: string
}

export type CustomerLookupResponse = CustomerListResponse

export async function searchCustomers(
  query?: CustomerLookupQuery,
  options?: { signal?: AbortSignal },
): Promise<CustomerLookupResponse> {
  const { data } = await api.get<CustomerLookupResponse>('/customers', {
    params: query,
    signal: options?.signal,
  })
  return data
}

export async function listCustomers(
  query?: CustomerListQuery,
  options?: { signal?: AbortSignal },
): Promise<CustomerListResponse> {
  const { data } = await api.get<CustomerListResponse>('/customers', {
    params: query,
    signal: options?.signal,
  })
  return data
}

export async function getCustomer(
  id: number,
  options?: { signal?: AbortSignal },
): Promise<CustomerResponse> {
  const { data } = await api.get<CustomerResponse>(`/customers/${id}`, {
    signal: options?.signal,
  })
  return data
}

export async function createCustomer(
  payload: CustomerPayload,
): Promise<CustomerResponse> {
  const { data } = await api.post<CustomerResponse>('/customers', payload)
  return data
}

export async function updateCustomer(
  id: number,
  payload: CustomerPayload,
): Promise<CustomerResponse> {
  const { data } = await api.put<CustomerResponse>(`/customers/${id}`, payload)
  return data
}

export async function archiveCustomer(
  id: number,
): Promise<CustomerArchiveResponse> {
  const { data } = await api.delete<CustomerArchiveResponse>(`/customers/${id}`)
  return data
}

export async function restoreCustomer(id: number): Promise<CustomerResponse> {
  const { data } = await api.post<CustomerResponse>(`/customers/${id}/restore`)
  return data
}
