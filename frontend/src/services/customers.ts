import { api } from './api'
import type { OrderCustomer } from '../types/order'
import type { PaginatedResponse, PaginationQuery } from '../types/pagination'

export interface CustomerLookupQuery extends PaginationQuery {
  search?: string
}

export type CustomerLookupResponse = PaginatedResponse<OrderCustomer>

export async function searchCustomers(
  query?: CustomerLookupQuery,
): Promise<CustomerLookupResponse> {
  const { data } = await api.get<CustomerLookupResponse>('/customers', {
    params: query,
  })
  return data
}
